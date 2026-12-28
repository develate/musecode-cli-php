<?php

declare(strict_types=1);

namespace Develate\MusecodeCli;

use Develate\MusecodeCli\Exception\InvalidOptions;
use Develate\MusecodeCli\Exception\MuseNotFound;
use Develate\MusecodeCli\Exception\ProcessFailed;
use Develate\MusecodeCli\Exception\ProcessTimedOut;
use Develate\MusecodeCli\Mcp\Mcp;
use Develate\MusecodeCli\Models\ModelInfo;
use Develate\MusecodeCli\Models\PtyModelReader;
use Develate\MusecodeCli\Process\MuseExecutable;
use Develate\MusecodeCli\Quota\PtyQuotaReader;
use Develate\MusecodeCli\Quota\Quota;
use Develate\MusecodeCli\Quota\QuotaReader;
use Develate\MusecodeCli\SessionLog\SessionLogReader;
use Develate\MusecodeCli\Transport\ExecTransport;
use Develate\MusecodeCli\Transport\RunMode;
use Develate\MusecodeCli\Transport\Transport;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException as SymfonyRuntimeException;
use Symfony\Component\Process\Process;

/**
 * The entry point: a `muse` binary plus the environment it runs under.
 *
 * CLI probes and runs share this client's environment. The SDK also uses it
 * to locate file-based configuration and session logs.
 */
final class Muse
{
    private readonly Transport $transport;

    private ?string $versionCache = null;

    private bool $versionResolved = false;

    private ?string $defaultCwd = null;

    /**
     * @param  array<string, string|false>  $env  merged onto the inherited environment;
     *                                            `false` removes an inherited variable
     */
    public function __construct(
        private readonly string $binary = 'muse',
        ?Transport $transport = null,
        private readonly array $env = [],
        private readonly ?float $timeout = null,
        ?string $version = null,
    ) {
        $this->transport = $transport ?? new ExecTransport($binary, $env);

        if ($version !== null) {
            $this->versionCache = $version;
            $this->versionResolved = true;
        }
    }

    /**
     * A conversation, one process per turn.
     */
    public function session(?SessionOptions $options = null): Session
    {
        return new Session(
            transport: $this->transport,
            museVersion: $this->version() ?? 'unknown',
            options: $this->resolveOptions($options),
            timeout: $this->timeout,
            usageReader: new SessionLogReader($this->env),
        );
    }

    /**
     * An existing conversation, named explicitly.
     *
     * The id is required. Resuming "whatever ran last" is a TUI affordance
     * that on a shared machine is not necessarily this caller's conversation,
     * so this SDK does not offer it.
     */
    public function resume(string $sessionId, ?SessionOptions $options = null): Session
    {
        if (trim($sessionId) === '') {
            throw new InvalidOptions('Resuming requires a session id.');
        }

        return new Session(
            transport: $this->transport,
            museVersion: $this->version() ?? 'unknown',
            options: $this->resolveOptions($options),
            timeout: $this->timeout,
            sessionId: $sessionId,
            nextMode: RunMode::Resume,
            usageReader: new SessionLogReader($this->env),
        );
    }

    /**
     * A copy of this client that runs in `$cwd`.
     */
    public function in(string $cwd): self
    {
        $clone = clone $this;
        $clone->defaultCwd = $cwd;

        return $clone;
    }

    /**
     * A one-shot turn in a fresh conversation.
     */
    public function query(string $prompt, ?SessionOptions $options = null, ?RunOptions $run = null): Result
    {
        return $this->session($options)->query($prompt, $run);
    }

    /**
     * The CLI's version, or null when it cannot be read.
     *
     * A binary that will not report its version is not thereby incompatible,
     * so this answers "unknown" rather than failing.
     */
    public function version(): ?string
    {
        if ($this->versionResolved) {
            return $this->versionCache;
        }

        $this->versionResolved = true;

        try {
            $output = $this->run(['--version'], 15.0);
        } catch (MuseNotFound) {
            return $this->versionCache = null;
        }

        // Only a recognisable version is reported. Echoing back whatever the
        // binary printed would turn "unknown" into a confident wrong answer.
        // Observed shape: `Muse Code 1.0.3 (1.0.3-R2198.1)`.
        return $this->versionCache = preg_match('/([0-9]+(?:\.[0-9]+){1,3}(?:[-+][^\s]+)?)/', $output, $matches) === 1
            ? $matches[1]
            : null;
    }

    public function isAvailable(): bool
    {
        return MuseExecutable::isAvailable($this->binary);
    }

    /** @return list<ModelInfo> */
    public function models(): array
    {
        return (new PtyModelReader)->read($this->binary, $this->env, $this->timeout ?? 30.0);
    }

    /**
     * Model IDs the provider offers, from `muse exec --list-models`.
     *
     * Needs Muse Code 1.4.24 or later and no terminal. It returns IDs only;
     * `models()` reads names with descriptions from the interactive picker.
     * A CLI without the flag, or a provider without a model catalog, fails
     * with `ProcessFailed`.
     *
     * @param  string|null  $provider  startup provider, or null for the CLI default
     * @return list<string>
     */
    public function modelIds(?string $provider = null): array
    {
        MuseExecutable::assertAvailable($this->binary);

        $command = [$this->binary, 'exec', '--list-models'];
        if ($provider !== null && $provider !== '') {
            $command[] = '--provider';
            $command[] = $provider;
        }

        $process = new Process(
            $command,
            null,
            array_replace($this->env, ['MUSE_NO_AUTO_UPDATE' => '1', 'MUSE_LOGIN' => '0']),
            null,
            $this->timeout ?? 30.0,
        );

        try {
            $exitCode = $process->run();
        } catch (ProcessTimedOutException $exception) {
            throw new ProcessTimedOut('Muse Code model list timed out.', 0, $exception);
        }

        if ($exitCode !== 0) {
            throw new ProcessFailed($exitCode, $process->getErrorOutput());
        }

        $ids = [];
        foreach (preg_split('/\R/', $process->getOutput()) ?: [] as $line) {
            $id = trim($line);
            if ($id !== '' && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** MCP configuration shared by runs using this client's configuration home. */
    public function mcp(): Mcp
    {
        return new Mcp(rtrim($this->configHome(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'muse'.DIRECTORY_SEPARATOR.'settings.json');
    }

    public function quota(): Quota
    {
        return (new QuotaReader(new PtyQuotaReader))->read($this->binary, $this->env, $this->timeout ?? 30.0);
    }

    /**
     * Whether this binary exists and answers a command this SDK relies on.
     *
     * Compatibility is decided by the interface being there, not by the version
     * string: an unreadable version is unknown, not incompatible.
     */
    public function isCompatible(): bool
    {
        if (! $this->isAvailable()) {
            return false;
        }

        try {
            $this->run(['exec', '--help'], 20.0);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * A local authentication hint based on the environment key, the auth file
     * or a cloud provider's token command in the settings file. The check reads
     * no credential store, runs no command and makes no network request.
     */
    public function isAuthenticated(): bool
    {
        if (($this->env['META_API_KEY'] ?? getenv('META_API_KEY')) !== false
            && trim((string) ($this->env['META_API_KEY'] ?? getenv('META_API_KEY'))) !== ''
        ) {
            return true;
        }

        return is_file($this->authFilePath()) || $this->usesTokenCommand();
    }

    /** Whether settings get the credential from a command, as for Google Cloud and Azure. */
    private function usesTokenCommand(): bool
    {
        $json = @file_get_contents($this->mcp()->settingsFilePath());
        $settings = is_string($json) ? json_decode($json, true) : null;
        $endpoint = is_array($settings) ? ($settings['endpoint_transport'] ?? null) : null;

        return is_array($endpoint)
            && ($endpoint['auth'] ?? null) === 'command'
            && is_array($endpoint['bearer_command'] ?? null)
            && $endpoint['bearer_command'] !== [];
    }

    /**
     * Path to the CLI's file-based authentication state.
     */
    public function authFilePath(): string
    {
        return rtrim($this->configHome(), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR.'muse'
            .DIRECTORY_SEPARATOR.'auth.json';
    }

    private function configHome(): string
    {
        $override = $this->env['XDG_CONFIG_HOME'] ?? getenv('XDG_CONFIG_HOME');

        if (is_string($override) && trim($override) !== '') {
            return trim($override);
        }

        return rtrim($this->home(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'.config';
    }

    private function home(): string
    {
        $override = $this->env['HOME'] ?? getenv('HOME');

        if (is_string($override) && trim($override) !== '') {
            return trim($override);
        }

        return '';
    }

    /** @param list<string> $arguments */
    private function run(array $arguments, float $timeout): string
    {
        MuseExecutable::assertAvailable($this->binary);

        try {
            $process = new Process([$this->binary, ...$arguments], null, $this->env, null, $timeout);
            $process->mustRun();
        } catch (SymfonyRuntimeException $exception) {
            throw new MuseNotFound(sprintf('Muse Code binary "%s" was not found.', $this->binary), 0, $exception);
        }

        return $process->getOutput();
    }

    private function resolveOptions(?SessionOptions $options): SessionOptions
    {
        if ($options !== null) {
            return $options;
        }

        $cwd = $this->defaultCwd ?? getcwd();

        return new SessionOptions(cwd: is_string($cwd) && $cwd !== '' ? $cwd : '.');
    }
}
