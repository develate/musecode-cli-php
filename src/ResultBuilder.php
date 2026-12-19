<?php

declare(strict_types=1);

namespace Develate\MusecodeCli;

use Develate\MusecodeCli\Event\Event;
use Develate\MusecodeCli\Event\MspEvent;
use Develate\MusecodeCli\Event\RunTerminal;
use Develate\MusecodeCli\Event\TextDelta;
use Develate\MusecodeCli\SessionLog\SessionLogReader;
use Develate\MusecodeCli\Value\ResultStatus;
use Develate\MusecodeCli\Value\RunMetadata;
use Develate\MusecodeCli\Value\Usage;
use Develate\MusecodeCli\Value\UsageSource;

final class ResultBuilder
{
    private string $sessionId;

    private ?string $runId = null;

    private ?RunTerminal $terminal = null;

    /** @var list<Event> */
    private array $events = [];

    public function __construct(string $sessionId = '')
    {
        $this->sessionId = $sessionId;
    }

    public function add(StreamItem $item): void
    {
        if (!$item instanceof Event) {
            return;
        }

        $this->events[] = $item;

        if ($item->payloadType() !== 'run.usage' && $item->sessionId !== null && $item->sessionId !== '') {
            $this->sessionId = $item->sessionId;
        }

        if ($item instanceof RunTerminal) {
            $this->terminal = $item;

            if ($item->runId !== null && $item->runId !== '') {
                $this->runId = $item->runId;
            }
        }
    }

    public function hasTerminal(): bool
    {
        return $this->terminal !== null;
    }

    public function build(
        RunMetadata $metadata,
        int $exitCode,
        ?SessionLogReader $usageReader = null,
        string $stderr = '',
    ): Result {
        $terminal = $this->terminal;
        $sessionId = $terminal?->sessionId ?: $this->sessionId;
        [$usage, $model, $usageSource] = $this->streamUsage($sessionId) ?? $this->fallbackUsage($sessionId, $usageReader);

        return new Result(
            sessionId: $sessionId,
            text: $this->finalText(),
            usage: $usage,
            status: ResultStatus::fromTerminal($terminal?->terminal, $exitCode !== 0),
            terminal: $terminal?->terminal,
            reason: $terminal?->reason,
            events: $this->events,
            metadata: $metadata,
            exitCode: $exitCode,
            raw: $terminal?->raw() ?? [],
            runId: $this->runId,
            model: $model,
            usageSource: $usageSource,
            stderr: $stderr,
        );
    }

    /** @return array{Usage, ?string, UsageSource}|null */
    private function streamUsage(string $sessionId): ?array
    {
        if ($sessionId === '' || $this->runId === null) {
            return null;
        }

        for ($index = count($this->events) - 1; $index >= 0; $index--) {
            $event = $this->events[$index];
            if (!$event instanceof MspEvent || $event->type !== 'run.usage' || $event->sessionId !== $sessionId) {
                continue;
            }

            $payload = $event->payload;
            $runStream = $payload['run_stream'] ?? null;
            $raw = $event->raw();
            if (($raw['payload_schema_version'] ?? null) !== 1
                || ($raw['stream']['kind'] ?? null) !== 'exec.usage'
                || ($payload['command_id'] ?? null) !== $this->runId
                || !is_array($runStream) || ($runStream['id'] ?? null) !== $this->runId
                || ($payload['children_included'] ?? null) !== false
            ) {
                continue;
            }

            $summary = $this->summarizeModels($payload['models'] ?? null);

            return $summary === null ? null : [...$summary, UsageSource::Stream];
        }

        return null;
    }

    /** @return array{Usage, ?string}|null */
    private function summarizeModels(mixed $models): ?array
    {
        if (!is_array($models) || !array_is_list($models) || $models === []) {
            return null;
        }

        $usage = new Usage;
        $model = null;
        $mostInput = -1;

        foreach ($models as $row) {
            if (!is_array($row)) {
                return null;
            }

            foreach (['input_tokens', 'cached_tokens', 'output_tokens', 'reasoning_tokens'] as $field) {
                if (!is_int($row[$field] ?? null) || $row[$field] < 0) {
                    return null;
                }
            }

            // The exec summary counts Meta cache reads within its input total.
            $usage = $usage->plus(Usage::fromArray($row));
            $name = $row['model'] ?? null;
            if (is_string($name) && $name !== '' && $row['input_tokens'] > $mostInput) {
                $model = $name;
                $mostInput = $row['input_tokens'];
            }
        }

        return [$usage, $model];
    }

    /** @return array{Usage, ?string, UsageSource} */
    private function fallbackUsage(string $sessionId, ?SessionLogReader $usageReader): array
    {
        $logged = null;
        if ($usageReader !== null && $sessionId !== '' && $this->runId !== null) {
            try {
                $logged = $usageReader->readRun($sessionId, $this->runId);
            } catch (\Throwable) {
                // Usage is best-effort when session data cannot be read.
            }
        }

        if ($logged !== null && !$logged->usage->isEmpty()) {
            return [$logged->usage, $logged->model, UsageSource::SessionLog];
        }

        $usage = $this->terminal?->usage ?? new Usage;

        return [$usage, $logged?->model, $usage->isEmpty() ? UsageSource::None : UsageSource::Terminal];
    }

    private function finalText(): string
    {
        $terminal = $this->terminal;

        if ($terminal !== null && trim($terminal->text) !== '') {
            return $terminal->text;
        }

        $text = '';
        foreach ($this->events as $event) {
            if ($event instanceof TextDelta) {
                $text .= $event->text;
            }
        }

        return $text;
    }
}
