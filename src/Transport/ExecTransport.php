<?php

declare(strict_types=1);

namespace Develate\MusecodeCli\Transport;

use Develate\MusecodeCli\Event\EventParser;
use Develate\MusecodeCli\Process\ProcessFactory;
use Develate\MusecodeCli\Process\ProcessResult;

/**
 * One `muse exec --json` process per run.
 *
 * Human chatter (`muse: ...` warnings) travels on stderr, so the JSONL on
 * stdout parses cleanly. Stderr is returned with the process result: it
 * becomes `Result::$stderr`, or the `ProcessFailed` message when the run dies
 * without a terminal record.
 *
 * A long prompt travels in a private temporary file (`--prompt-file`) instead
 * of an argument, which Linux caps at 128 KiB and Windows at 32,767 characters
 * for the whole command line.
 */
final readonly class ExecTransport implements Transport
{
    private const int MAX_ARGUMENT_BYTES = 100_000;

    private const int MAX_WINDOWS_ARGUMENT_BYTES = 16_000;

    /**
     * @param  array<string, string|false>  $env  process environment applied to every run
     */
    public function __construct(
        private string $binary = 'muse',
        private array $env = [],
        private ProcessFactory $processFactory = new ProcessFactory,
        private ArgumentBuilder $arguments = new ArgumentBuilder,
        private EventParser $parser = new EventParser,
    ) {}

    public function stream(RunRequest $request): \Generator
    {
        $promptFile = $this->fitsArgument($request->prompt) ? null : $this->writePromptFile($request->prompt);

        try {
            $process = $this->processFactory->create(
                $this->arguments->build($this->binary, $request, $promptFile),
                $request->cwd(),
                $request->timeout(),
                $this->env,
            );

            $lines = $process->lines($request->isCancelled);
            foreach ($lines as $line) {
                foreach ($this->parser->parseLine($line) as $item) {
                    yield $item;
                }
            }

            /** @var ProcessResult $result */
            $result = $lines->getReturn();

            return $result;
        } finally {
            if ($promptFile !== null) {
                @unlink($promptFile);
            }
        }
    }

    private function fitsArgument(string $prompt): bool
    {
        return strlen($prompt) <= (PHP_OS_FAMILY === 'Windows' ? self::MAX_WINDOWS_ARGUMENT_BYTES : self::MAX_ARGUMENT_BYTES);
    }

    /** `tempnam()` creates the file readable by the current user only. */
    private function writePromptFile(string $prompt): string
    {
        $path = tempnam(sys_get_temp_dir(), 'muse-prompt-');

        if ($path === false || file_put_contents($path, $prompt) !== strlen($prompt)) {
            if ($path !== false) {
                @unlink($path);
            }

            throw new \RuntimeException('The prompt could not be written to a temporary file for Muse Code.');
        }

        return $path;
    }

    /** @return list<string> */
    public function command(RunRequest $request): array
    {
        return $this->arguments->build($this->binary, $request);
    }
}
