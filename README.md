# Muse Code CLI for PHP

A small, resilient PHP SDK for controlling the Muse Code CLI. The package follows the CLI's native model:

```text
Muse → Session → Run → Events → Result
```

It uses one `muse exec --json` process per turn. Follow-up turns resume the session by ID; no persistent child process is required.

## Requirements

- PHP 8.2 or newer
- Muse Code installed and authenticated; 1.4.24 or newer is recommended
  (see [Token usage](#token-usage) and [Run results](#run-results))
- `muse` available on `PATH`, or an absolute binary path

```bash
composer require develate/musecode-cli-php
```

## Query a session

A session is described by one `SessionOptions` object, a run by one `RunOptions` object. Explicit session options are sent on every start and resume. Muse can inherit CLI settings and can retain a previous model override when PHP omits the model on resume.

```php
use Develate\MusecodeCli\Muse;
use Develate\MusecodeCli\SessionOptions;
use Develate\MusecodeCli\Value\ApprovalMode;
use Develate\MusecodeCli\Value\Effort;

$muse = new Muse();

$session = $muse->session(new SessionOptions(
    cwd: '/var/www/app',
    model: 'muse-spark-1.3',
    effort: Effort::Low,
    approvalMode: ApprovalMode::OnRequest,
    workspace: '/var/www/app',
));

$run = $session->stream('What does this project do?');

foreach ($run as $item) {
    // TextDelta, RunTerminal and MspEvent items, as they arrive.
}

$result = $run->result();
echo $result->text;
```

## Resume a session

```php
$session = $muse->resume($sessionId, new SessionOptions(cwd: '/var/www/app'));
$result = $session->query('Continue where you left off.');
```

The ID selects the saved conversation. Resume in its original workspace or set
`allowWorkspaceSwitch: true` to explicitly permit a different workspace on
CLIs that support the flag. Use the same CLI version across workers that
resume each other's sessions. Newer saved state can require a newer reader.

## Token usage

Muse Code 1.4.11 and later can report per-model usage in `run.usage`. The SDK
uses the stream summary that matches the terminal's session and run IDs, and
keeps the original event in `$result->events`. The result totals the model rows
and names the model with the greatest reported input. If the summary is
unavailable, the SDK falls back to the run's retained `model_completed`
records and then to terminal counters. Missing counters default to zero.
`$result->usageSource` says which source was used (`Stream`, `SessionLog`,
`Terminal` or `None`).

Before Muse Code 1.4.24, `run.usage` counted only the model calls after a
context compaction inside the run, so stream usage from those versions can be
too low for runs that compacted. From 1.4.24 on, Muse leaves the summary out
when it cannot count the whole run and prints a notice on stderr, which is
available as `$result->stderr`. A fallback source can then describe less than
the full run.

The session-log fallback reads `<data-home>/muse/sessions`. A run whose
session logs are kept in a custom folder (Muse Code 1.4.28 and later) falls
back to terminal counters.

Input usage excludes cache tokens, which have their own counters. The total
describes the turn. When one exec process runs more than once, for example
after background work wakes the agent, the result describes the final run.
Account allowance and separately billed background work have their own
reporting.

## Run results

`$result->status` combines the terminal record with the process exit code.
`$result->stderr` holds the CLI's diagnostics for the run, which can include
notices worth logging. Use Muse Code 1.4.23 or newer when runs can continue
in the background: older versions could cut the JSONL output short at exit
and lose a later run's terminal record, so the SDK could report an earlier
run's result.

Newer releases wait out brief model outages inside the turn, and Muse Code
1.5.0 wakes the agent for a stalled background command within 5 minutes. Set
run timeouts with that in mind.

## Headless options

Omitted `effort` leaves reasoning effort to Muse, which defaults to `high`
(or Meta's top served tier).

On Muse Code 1.4.9 and later, set `disableRequestUserInput: true` to withhold
the built-in question tool. The SDK process has no interactive channel for
answering questions or approval prompts. Omitted `approvalMode` leaves
approval policy to Muse. Pass `ApprovalMode::OnRequest` explicitly to send
`--approval-mode on-request`.

`SandboxNetwork::Unrestricted` uses the current CLI spelling for full egress.
`SandboxNetwork::Enabled` sends the legacy alias. Disabling the sandbox
forces full egress and overrides the network setting.

For helper runs, disable Muse's built-in workspace writes and shell:

```php
$options = (new SessionOptions(cwd: '/var/www/app'))
    ->withApprovalMode(ApprovalMode::Never)
    ->with(disableWrite: true, disableShell: true, disableRequestUserInput: true);

$text = $muse->query('Summarise these changes in one line.', $options)->text;
```

Configured MCP servers run outside the shell sandbox and can have their own
side effects. Configure the tools available to a helper accordingly.

Set `RunOptions::outputSchemaPath` to the path of a JSON Schema file to request
a structured final answer from the Meta provider on Muse Code 1.4.0 and later.
Read and decode the answer from `$result->text`. The event stream remains
JSONL. Set `RunOptions::noSessionLog` for a turn that should skip writing its
session log. Usage can still come from the stream. A new turn with no saved
log may leave no session to resume.

## Authentication

Muse checks the environment API key before stored credentials and browser
session state. On macOS, stored credentials can involve the Keychain. The SDK
provides a local presence check:

```php
$muse->isAuthenticated(); // a nonempty META_API_KEY or an auth.json file
$muse->authFilePath();    // auth.json path under this client's configuration home
```

This hint can miss credentials outside the file and can report stale
credentials. Set `HOME` or `XDG_CONFIG_HOME` to choose the file-based
configuration directory. For CI, pass `META_API_KEY` in the client environment.
On Muse Code 1.4.21 and later, also pass `MUSE_SHELL_DROP_META_API_KEY=1` to
keep the key out of commands the agent runs, unless those commands need it:

```php
$muse = new Muse(env: [
    'META_API_KEY' => getenv('META_API_KEY'),
    'MUSE_SHELL_DROP_META_API_KEY' => '1',
]);
```

## Models

```php
$muse->modelIds(); // ['muse-spark-1.3', ...] from `muse exec --list-models`
$muse->models();   // names with descriptions from the interactive picker
```

`modelIds()` needs Muse Code 1.4.24 or later and no terminal. It throws
`ProcessFailed` on older CLIs and for providers without a model catalog.
`models()` drives the interactive `/model` picker and requires
`/usr/bin/expect`.

## Subscription quota

`Muse::quota()` uses `muse usage --json` when the CLI advertises the command
and returns absolute reset times in `currentResetsAt` and `weeklyResetsAt`.
Older CLIs use the interactive quota display and require `/usr/bin/expect`.
Muse subscriptions provide allowance data. API-key authentication uses API
billing and has no subscription allowance.

When the CLI answers without an allowance because the account has none
(`no_allowance`) or the server sent no usage data (`server_sent_no_usage`,
e.g. before the first use in a new window), `quota()` returns a `Quota` with no
windows and `isUnavailable()` true. `unavailableReason` and `unavailableHint`
carry the CLI's explanation.

## MCP servers

`mcp()` manages the native `mcp_servers` entries in Muse's `settings.json`.
It uses this client's `XDG_CONFIG_HOME`, falling back to `HOME/.config`, just
like authentication. Configuration is shared by every run using that home;
changes take effect when the next CLI process starts, including resumed turns.

```php
$mcp = $muse->mcp();
$mcp->add('local-tools', [
    'transport' => 'stdio',
    'command' => 'node',
    'args' => ['/opt/tools/server.js'],
    'env' => ['SERVICE_KEY' => 'your-key'],
]);
$mcp->add('remote-tools', [
    'transport' => 'streamable_http',
    'url' => 'https://example.com/mcp',
    'headers' => ['Authorization' => 'Bearer your-token'],
    'mode' => 'optional',
]);

$servers = $mcp->list(); // user settings keyed by server name
$mcp->disable('local-tools');
$mcp->enable('local-tools');
$mcp->remove('remote-tools');
$mcp->settingsFilePath();
```

Adding an existing name replaces its server definition. Removing a missing name
is harmless; enabling or disabling one throws `InvalidOptions`. Native server
fields are passed through, with basic validation for transports and common
fields. Muse performs the remaining configuration and connection validation.
Workspace trust and MCP authentication can affect whether an entry is
available to a turn. The configuration editor works only with its user
settings file.

Writes preserve unrelated settings, create new files with `schema_version: 1`,
and use an atomic replacement with owner-only permissions. Malformed settings
are rejected without overwriting them. SDK writers coordinate through a lock
file; external editors must avoid concurrent writes. For isolated server sets,
use a separate configuration home and authenticate that Muse client there.
