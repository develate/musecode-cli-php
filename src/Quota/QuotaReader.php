<?php

declare(strict_types=1);

namespace Develate\MusecodeCli\Quota;

use Develate\MusecodeCli\Exception\MuseException;
use Develate\MusecodeCli\Exception\ProcessFailed;
use Develate\MusecodeCli\Exception\ProcessTimedOut;
use Develate\MusecodeCli\Process\MuseExecutable;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class QuotaReader
{
    public function __construct(private readonly PtyQuotaReader $legacy) {}

    /** @param array<string, string|false> $env */
    public function read(string $binary, array $env = [], float $timeout = 30): Quota
    {
        MuseExecutable::assertAvailable($binary);
        if ($timeout <= 0 || !is_finite($timeout)) {
            throw new \InvalidArgumentException('Quota timeout must be finite and positive.');
        }

        $startedAt = hrtime(true);
        $probeEnv = array_replace($env, ['MUSE_NO_AUTO_UPDATE' => '1', 'MUSE_LOGIN' => '0']);
        $help = $this->command([$binary, '--help'], $probeEnv, $timeout);

        $remaining = $timeout - (hrtime(true) - $startedAt) / 1_000_000_000;
        if ($remaining <= 0) {
            throw new ProcessTimedOut('Muse Code quota read timed out.');
        }

        // Older Muse releases can interpret an unknown command as a prompt.
        if (preg_match('/^\h+usage\h{2,}\S/m', $help) !== 1) {
            return $this->legacy->read($binary, $probeEnv, $remaining);
        }

        $output = $this->command([$binary, 'usage', '--json'], $probeEnv, $remaining);
        $response = json_decode($output, true);
        if (!is_array($response) || ($response['schemaVersion'] ?? null) !== 1 || !array_key_exists('allowance', $response)) {
            throw new MuseException('Muse Code returned an unreadable subscription allowance.');
        }

        $allowance = $response['allowance'];
        if ($allowance === null) {
            $reason = $response['reason'] ?? null;
            if ($reason === 'api_key') {
                throw new MuseException('Muse Code subscription allowance is unavailable with an API key.');
            }

            // A successful answer that has nothing to report, not a failed read.
            if (in_array($reason, [Quota::UNAVAILABLE_NO_ALLOWANCE, Quota::UNAVAILABLE_SERVER_SENT_NO_USAGE], true)) {
                return new Quota(
                    currentUsedPercent: null,
                    weeklyUsedPercent: null,
                    currentReset: null,
                    weeklyReset: null,
                    source: Quota::SOURCE_CLI,
                    unavailableReason: $reason,
                    unavailableHint: is_string($response['hint'] ?? null) && $response['hint'] !== '' ? $response['hint'] : null,
                );
            }

            throw new MuseException('Muse Code did not report a subscription allowance.');
        }
        if (!is_array($allowance)) {
            throw new MuseException('Muse Code returned an unreadable subscription allowance.');
        }

        [$currentUsed, $currentReset] = $this->window($allowance['window'] ?? null);
        [$weeklyUsed, $weeklyReset] = $this->window($allowance['weekly'] ?? null);
        if ($currentUsed === null && $weeklyUsed === null) {
            throw new MuseException('Muse Code did not report a subscription allowance.');
        }

        $timezone = new \DateTimeZone(date_default_timezone_get());
        try {
            $timezone = new \DateTimeZone(($env['TZ'] ?? getenv('TZ')) ?: $timezone->getName());
        } catch (\Exception) {
            // Absolute resets are still available when a shell TZ is not a PHP timezone.
        }

        return new Quota(
            currentUsedPercent: $currentUsed,
            weeklyUsedPercent: $weeklyUsed,
            currentReset: $currentReset?->setTimezone($timezone)->format('g:i A'),
            weeklyReset: $weeklyReset?->setTimezone($timezone)->format('M j g:i A'),
            planName: is_string($allowance['tier'] ?? null) ? $allowance['tier'] : null,
            currentResetsAt: $currentReset,
            weeklyResetsAt: $weeklyReset,
            source: Quota::SOURCE_CLI,
        );
    }

    /**
     * @param list<string> $argv
     * @param array<string, string|false> $env
     */
    private function command(array $argv, array $env, float $timeout): string
    {
        $process = new Process($argv, null, $env, null, $timeout);
        try {
            $exitCode = $process->run();
        } catch (ProcessTimedOutException $exception) {
            throw new ProcessTimedOut('Muse Code quota read timed out.', 0, $exception);
        }

        if ($exitCode !== 0) {
            throw new ProcessFailed($exitCode, $process->getErrorOutput());
        }

        return $process->getOutput();
    }

    /** @return array{?float, ?\DateTimeImmutable} */
    private function window(mixed $window): array
    {
        if ($window === null) {
            return [null, null];
        }

        $used = $window['usedPercent'] ?? null;
        $reset = $window['resetsAtMs'] ?? null;
        if ((!is_int($used) && !is_float($used))
            || !is_finite($used)
            || ($reset !== null && (!is_int($reset) || $reset <= 0))
        ) {
            throw new MuseException('Muse Code returned an unreadable subscription window.');
        }

        return [
            min(100.0, max(0.0, $used)),
            $reset === null ? null : new \DateTimeImmutable('@'.intdiv($reset, 1000)),
        ];
    }
}
