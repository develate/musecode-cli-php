<?php

declare(strict_types=1);

namespace Develate\MusecodeCli\Quota;

final readonly class Quota
{
    public const SOURCE_CLI = 'cli';
    public const SOURCE_PTY = 'pty';

    /** The account has no subscription allowance, e.g. pay-as-you-go billing. */
    public const UNAVAILABLE_NO_ALLOWANCE = 'no_allowance';

    /** The server answered without usage data, e.g. before the first use in a new window. */
    public const UNAVAILABLE_SERVER_SENT_NO_USAGE = 'server_sent_no_usage';

    public function __construct(
        public ?float $currentUsedPercent,
        public ?float $weeklyUsedPercent,
        public ?string $currentReset,
        public ?string $weeklyReset,
        public ?string $planName = null,
        public ?\DateTimeImmutable $currentResetsAt = null,
        public ?\DateTimeImmutable $weeklyResetsAt = null,
        public string $source = self::SOURCE_PTY,
        public ?string $unavailableReason = null,
        public ?string $unavailableHint = null,
    ) {}

    /** The CLI answered, but had no allowance to report: not a failed read. */
    public function isUnavailable(): bool
    {
        return $this->unavailableReason !== null;
    }
}
