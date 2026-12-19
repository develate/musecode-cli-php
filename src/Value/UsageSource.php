<?php

declare(strict_types=1);

namespace Develate\MusecodeCli\Value;

/**
 * Where a result's token usage came from.
 *
 * Muse Code 1.4.24 and later leave the `run.usage` line out when they cannot
 * count the whole run; earlier releases counted only the calls after a
 * compaction inside the run. A fallback source can therefore describe less
 * than the full run.
 */
enum UsageSource: string
{
    /** The run's matching `run.usage` summary on the exec stream. */
    case Stream = 'stream';

    /** The run's `model_completed` records in the retained session log. */
    case SessionLog = 'session_log';

    /** Counters on the terminal record. */
    case Terminal = 'terminal';

    /** No source reported usage; every counter is zero. */
    case None = 'none';
}
