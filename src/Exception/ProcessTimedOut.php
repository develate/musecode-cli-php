<?php

declare(strict_types=1);

namespace Develate\MusecodeCli\Exception;

final class ProcessTimedOut extends MuseException
{
    /** @param string $stderr what the CLI had reported on stderr when a run timed out */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        public readonly string $stderr = '',
    ) {
        parent::__construct($message, $code, $previous);
    }
}
