<?php

declare(strict_types=1);

namespace Develate\MusecodeCli\Tests\Transport;

use Develate\MusecodeCli\Process\MuseProcess;
use Develate\MusecodeCli\Process\ProcessFactory;
use Develate\MusecodeCli\SessionOptions;
use Develate\MusecodeCli\Transport\ExecTransport;
use Develate\MusecodeCli\Transport\RunMode;
use Develate\MusecodeCli\Transport\RunRequest;
use PHPUnit\Framework\TestCase;

final class ExecTransportTest extends TestCase
{
    public function testAShortPromptStaysAnArgument(): void
    {
        $factory = $this->recordingFactory();

        iterator_to_array((new ExecTransport('muse', [], $factory))->stream($this->request('say hi')), false);

        $this->assertSame(['--', 'say hi'], array_slice($factory->command, -2));
    }

    public function testALongPromptTravelsInAPrivateFileThatIsRemovedAfterwards(): void
    {
        $factory = $this->recordingFactory();
        $prompt = str_repeat('Previous conversation. ', 10_000);

        iterator_to_array((new ExecTransport('muse', [], $factory))->stream($this->request($prompt)), false);

        [$flag, $path] = array_slice($factory->command, -2);
        $this->assertSame('--prompt-file', $flag);
        $this->assertNotContains($prompt, $factory->command);
        $this->assertSame($prompt, $factory->contents);
        $this->assertFileDoesNotExist($path);
    }

    private function request(string $prompt): RunRequest
    {
        return new RunRequest(RunMode::Start, null, $prompt, new SessionOptions(cwd: sys_get_temp_dir()));
    }

    private function recordingFactory(): ProcessFactory
    {
        return new class extends ProcessFactory
        {
            /** @var list<string> */
            public array $command = [];

            public ?string $contents = null;

            public function create(array $command, ?string $cwd = null, ?float $timeout = null, array $env = [], ?string $input = null): MuseProcess
            {
                $this->command = $command;
                $file = array_search('--prompt-file', $command, true);
                $this->contents = $file === false ? null : (string) file_get_contents($command[$file + 1]);

                return parent::create([PHP_BINARY, '-r', ''], $cwd, $timeout, $env, $input);
            }
        };
    }
}
