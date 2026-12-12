<?php

declare(strict_types=1);

namespace Develate\MusecodeCli\Tests\Support;

final class Fixtures
{
    /** @return list<string> */
    public static function echoSession(): array
    {
        $lines = file(__DIR__.'/echo-session.jsonl', FILE_IGNORE_NEW_LINES);

        return array_values(array_filter(
            is_array($lines) ? $lines : [],
            static fn (string $line): bool => trim($line) !== '',
        ));
    }

    public static function terminal(
        string $terminal,
        string $text,
        ?string $reason = null,
        ?string $commandId = null,
        ?string $sessionId = null,
    ): string {
        return (string) json_encode([
            'schema_version' => 1,
            'stream' => ['kind' => 'session', 'id' => $sessionId ?? 'session-one'],
            'sequence' => 13,
            'payload_type' => 'run.terminal.'.$terminal,
            'payload' => array_filter([
                'kind' => 'run_terminal',
                'command_id' => $commandId,
                'terminal' => $terminal,
                'text' => $text,
                'reason' => $reason,
            ], static fn (mixed $value): bool => $value !== null),
        ]);
    }

    public static function delta(string $text): string
    {
        return (string) json_encode([
            'schema_version' => 1,
            'stream' => ['kind' => 'session', 'id' => 'session-one'],
            'sequence' => 11,
            'payload_type' => 'run.output.delta',
            'payload' => ['kind' => 'run_output_delta', 'text' => $text],
        ]);
    }

    public static function usage(string $runId, string $sessionId = 'session-one', array $overrides = []): string
    {
        return (string) json_encode([
            'schema_version' => 1,
            'stream' => ['kind' => 'exec.usage', 'id' => $sessionId],
            'sequence' => 1,
            'payload_type' => 'run.usage',
            'payload_schema_version' => 1,
            'payload' => array_replace([
                'kind' => 'run_usage',
                'command_id' => $runId,
                'run_stream' => ['kind' => 'run', 'id' => $runId],
                'models' => [[
                    'model' => 'muse-spark-1.3',
                    'input_tokens' => 100,
                    'cached_tokens' => 60,
                    'output_tokens' => 15,
                    'reasoning_tokens' => 5,
                    'calls' => 1,
                ]],
                'calls' => 1,
                'completed_calls' => 1,
                'failed_calls' => 0,
                'cancelled_calls' => 0,
                'children_included' => false,
                'allowance' => null,
            ], $overrides),
        ]);
    }
}
