<?php

declare(strict_types=1);

namespace Develate\MusecodeCli\Tests;

use Develate\MusecodeCli\Exception\InvalidOptions;
use Develate\MusecodeCli\Exception\MuseException;
use Develate\MusecodeCli\Exception\ProcessFailed;
use Develate\MusecodeCli\Muse;
use Develate\MusecodeCli\Quota\Quota;
use Develate\MusecodeCli\SessionOptions;
use Develate\MusecodeCli\Tests\Support\FakeTransport;
use Develate\MusecodeCli\Transport\RunMode;
use PHPUnit\Framework\TestCase;

final class MuseTest extends TestCase
{
    public function testVersionParsesTheObservedShape(): void
    {
        $muse = new Muse(
            binary: self::stub('fwrite(STDOUT, "Muse Code 1.0.3 (1.0.3-R2198.1)");'),
        );

        $this->assertSame('1.0.3', $muse->version());
        $this->assertTrue($muse->isAvailable());
        $this->assertTrue($muse->isCompatible());
    }

    public function testUnparsableVersionIsUnknown(): void
    {
        $muse = new Muse(binary: self::stub('fwrite(STDOUT, "muse: something unexpected");'));

        $this->assertNull($muse->version());
    }

    public function testMissingBinaryIsUnavailable(): void
    {
        $muse = new Muse('/definitely/not/here-muse-binary');

        $this->assertFalse($muse->isAvailable());
        $this->assertFalse($muse->isCompatible());
        $this->assertNull($muse->version());
    }

    public function testResumeRequiresASessionId(): void
    {
        $this->expectException(InvalidOptions::class);

        (new Muse('muse'))->resume('  ');
    }

    public function testQueryStreamsAgainstTheFakeBinary(): void
    {
        $muse = new Muse(self::fakeMuse());

        $result = $muse->in(sys_get_temp_dir())->query(
            'say hi',
            new SessionOptions(cwd: sys_get_temp_dir(), provider: 'echo'),
        );

        $this->assertTrue($result->isSuccess());
        $this->assertSame('echo: say hi', $result->text);
        $this->assertNotSame('', $result->sessionId);
    }

    public function testIsAuthenticatedReadsApiKeyAndAuthFile(): void
    {
        $home = sys_get_temp_dir().'/musecode-auth-'.uniqid();
        mkdir($home.'/.config/muse', 0777, true);

        try {
            $signedOut = new Muse('muse', env: ['HOME' => $home, 'META_API_KEY' => false]);
            $this->assertFalse($signedOut->isAuthenticated());

            $byKey = new Muse('muse', env: ['HOME' => $home, 'META_API_KEY' => 'key-one']);
            $this->assertTrue($byKey->isAuthenticated());

            file_put_contents($home.'/.config/muse/auth.json', '{"token":"abc"}');
            $this->assertTrue($signedOut->isAuthenticated());
            $this->assertSame($home.'/.config/muse/auth.json', $signedOut->authFilePath());
        } finally {
            @unlink($home.'/.config/muse/auth.json');
            @rmdir($home.'/.config/muse');
            @rmdir($home.'/.config');
            @rmdir($home);
        }
    }

    public function testIsAuthenticatedRecognisesACloudProviderTokenCommand(): void
    {
        $home = sys_get_temp_dir().'/musecode-cloud-'.uniqid();
        mkdir($home.'/muse', 0777, true);
        $settings = $home.'/muse/settings.json';
        $muse = new Muse('muse', env: ['XDG_CONFIG_HOME' => $home, 'META_API_KEY' => false]);

        try {
            foreach (['{broken', '{"schema_version":1}', '{"endpoint_transport":{"auth":"command","bearer_command":[]}}'] as $json) {
                file_put_contents($settings, $json);
                $this->assertFalse($muse->isAuthenticated(), $json);
            }

            file_put_contents($settings, '{"schema_version":1,"endpoint_transport":{"auth":"command","bearer_command":["gcloud","auth","print-access-token"]}}');
            $this->assertTrue($muse->isAuthenticated());
        } finally {
            @unlink($settings);
            @rmdir($home.'/muse');
            @rmdir($home);
        }
    }

    public function testSessionBecomesResumableAfterTheFirstRun(): void
    {
        $transport = new FakeTransport;
        $muse = new Muse('muse', $transport);

        $session = $muse->in(sys_get_temp_dir())->session();
        $session->query('first');

        $this->assertSame('session-one', $session->id());
        $this->assertSame(sys_get_temp_dir(), $transport->requests[0]->cwd());

        $session->stream('second')->result();
        $modes = array_map(
            static fn ($request): RunMode => $request->mode,
            $transport->requests,
        );

        $this->assertSame([RunMode::Start, RunMode::Resume], $modes);
    }

    public function testQuotaReadsSubscriptionWindowsFromTheCli(): void
    {
        $binary = self::quotaStub('{"schemaVersion":1,"allowance":{"tier":"Muse Code Everyday Usage","window":{"usedPercent":9,"resetsAtMs":1793961242000},"weekly":{"usedPercent":3,"resetsAtMs":1794182400000}}}');

        $quota = (new Muse($binary, env: ['TZ' => 'Europe/Vienna']))->quota();

        $this->assertSame(Quota::SOURCE_CLI, $quota->source);
        $this->assertSame('Muse Code Everyday Usage', $quota->planName);
        $this->assertSame(9.0, $quota->currentUsedPercent);
        $this->assertSame(3.0, $quota->weeklyUsedPercent);
        $this->assertSame('11:34 AM', $quota->currentReset);
        $this->assertSame('2026-11-06T10:34:02+00:00', $quota->currentResetsAt?->format(DATE_ATOM));
        $this->assertSame('2026-11-09T00:00:00+00:00', $quota->weeklyResetsAt?->format(DATE_ATOM));
    }

    public function testQuotaExplainsWhyApiKeyAuthenticationHasNoAllowance(): void
    {
        $binary = self::quotaStub('{"schemaVersion":1,"allowance":null,"reason":"api_key","hint":null}');

        $this->expectException(MuseException::class);
        $this->expectExceptionMessage('subscription allowance is unavailable with an API key');

        (new Muse($binary))->quota();
    }

    public function testQuotaReportsAnUnavailableAllowanceWhenTheServerSendsNoUsage(): void
    {
        $binary = self::quotaStub('{"allowance":null,"hint":"the server sent no usage data for this subscription; this can happen before your first use in a new window","reason":"server_sent_no_usage","schemaVersion":1}');

        $quota = (new Muse($binary))->quota();

        $this->assertSame(Quota::SOURCE_CLI, $quota->source);
        $this->assertTrue($quota->isUnavailable());
        $this->assertSame(Quota::UNAVAILABLE_SERVER_SENT_NO_USAGE, $quota->unavailableReason);
        $this->assertStringContainsString('before your first use in a new window', (string) $quota->unavailableHint);
        $this->assertNull($quota->currentUsedPercent);
        $this->assertNull($quota->weeklyUsedPercent);
    }

    public function testQuotaReportsAnUnavailableAllowanceWithoutASubscription(): void
    {
        $binary = self::quotaStub('{"schemaVersion":1,"allowance":null,"reason":"no_allowance","hint":null}');

        $quota = (new Muse($binary))->quota();

        $this->assertSame(Quota::UNAVAILABLE_NO_ALLOWANCE, $quota->unavailableReason);
        $this->assertNull($quota->unavailableHint);
    }

    public function testQuotaRejectsAnUnknownMissingAllowanceReason(): void
    {
        $binary = self::quotaStub('{"schemaVersion":1,"allowance":null,"reason":"something_new"}');

        $this->expectException(MuseException::class);
        $this->expectExceptionMessage('did not report a subscription allowance');

        (new Muse($binary))->quota();
    }

    public function testModelIdsListsTheProviderCatalogWithoutATerminal(): void
    {
        // Output shape observed from Muse Code 1.4.28: one ID per line on
        // stdout, diagnostics on stderr.
        $binary = self::stub(<<<'PHP'
            fwrite(STDERR, "muse: local session messaging disabled: session logging is required\n");
            if (array_slice($argv, 1) === ['exec', '--list-models', '--provider', 'meta']
                && getenv('MUSE_LOGIN') === '0' && getenv('MUSE_NO_AUTO_UPDATE') === '1') {
                echo "muse-wonder-1.0\nmuse-spark-1.3\n\nmuse-spark-1.3\n";
            } else {
                exit(2);
            }
            PHP);

        $this->assertSame(['muse-wonder-1.0', 'muse-spark-1.3'], (new Muse($binary))->modelIds('meta'));
    }

    public function testModelIdsReportsAProviderWithoutACatalog(): void
    {
        $binary = self::stub(<<<'PHP'
            fwrite(STDERR, "provider echo has no model catalog\n");
            exit(1);
            PHP);

        try {
            (new Muse($binary))->modelIds('echo');
            $this->fail('Expected a ProcessFailed exception.');
        } catch (ProcessFailed $exception) {
            $this->assertSame(1, $exception->exitCode);
            $this->assertStringContainsString('no model catalog', $exception->stderr);
        }
    }

    private static function quotaStub(string $response): string
    {
        return self::stub(sprintf(<<<'PHP'
            if ($argv[1] === '--help') {
                echo "Commands:\n  usage  Show your subscription allowance\n";
            } elseif ($argv === ['Standard input code', 'usage', '--json'] && getenv('MUSE_LOGIN') === '0'
                && getenv('MUSE_NO_AUTO_UPDATE') === '1') {
                echo %s;
            } else {
                exit(1);
            }
            PHP, var_export($response, true)));
    }

    private static function stub(string $php): string
    {
        $path = sys_get_temp_dir().'/muse-stub-'.substr(sha1($php), 0, 12).'.sh';
        file_put_contents($path, sprintf("#!/bin/sh\nexec %s -r %s -- \"\$@\"\n", escapeshellarg(PHP_BINARY), escapeshellarg($php)));
        chmod($path, 0700);

        return $path;
    }

    private static function fakeMuse(): string
    {
        $path = sys_get_temp_dir().'/muse-fake-'.substr(sha1(__DIR__), 0, 12).'.sh';
        file_put_contents($path, sprintf(
            "#!/bin/sh\nexec %s %s \"$@\"\n",
            escapeshellarg(PHP_BINARY),
            escapeshellarg(__DIR__.'/Support/fake-muse.php'),
        ));
        chmod($path, 0700);

        return $path;
    }
}
