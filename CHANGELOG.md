# Changelog

## 2026-12-28

- Add `SessionOptions::$contributorMode`, `$approvalJudge` and `$trustWorkspace` for `--contributor-mode`, `--approval-judge` and `--trust-workspace`. All are left to Muse Code unless set.
- `Mcp` now writes `contributor_mode_enabled: false` when it creates a settings file, because a file without the setting can turn Contributor mode on for headless runs. Existing files keep their setting. Removing a server no longer creates a settings file.
- Add `ProcessTimedOut::$stderr` with the CLI's diagnostics from a run that timed out.
- `Muse::isAuthenticated()` recognises a cloud provider's token command in the settings file.
- Document run timeouts for Muse Code 1.5.5, which retries rate-limited calls instead of ending the turn, its additional approvals, `required` MCP servers, session retention, safety identifiers and cloud providers.

## 2026-12-27

- Pass prompts above 100 KB (16 KB on Windows) to Muse Code with `--prompt-file` instead of as an argument, so long prompts no longer hit the operating system's argument limit.

## 2026-12-18

- Add `Result::$usageSource` naming where token usage came from (stream summary, session log, terminal counters or none), and `Result::$stderr` with the CLI's diagnostics for completed runs. Muse Code 1.4.24 and later omit `run.usage` when they cannot count the whole run and explain why on stderr.
- Add `Muse::modelIds()`, which lists provider model IDs with `muse exec --list-models` (Muse Code 1.4.24 and later) without a terminal.
- Document version caveats: `run.usage` before 1.4.24 can undercount runs that compacted, exec output before 1.4.23 could lose a later run's result, and usage describes the final run of an exec process. Also document the default reasoning effort, `MUSE_SHELL_DROP_META_API_KEY` for API-key clients, and the custom session-log folder limitation.

## 2026-12-12

- Return an unavailable `Quota` instead of throwing when `muse usage --json` reports no allowance (`no_allowance`) or no usage data from the server (`server_sent_no_usage`). The reason and hint are on `unavailableReason` and `unavailableHint`.

## 2026-11-19

- Use the matching `run.usage` stream summary for token totals and model selection, with retained logs and terminal counters as fallbacks.
- Add explicit question suppression, workspace switching, structured output and no-session-log options. Forward explicit on-request approvals and support the canonical unrestricted network spelling.
- Read subscription allowance with `muse usage --json` when advertised. Preserve absolute reset timestamps and support the legacy terminal display on older CLIs.
- Validate the CLI's tool-output cap and resolve the working directory when session options are omitted.
- Clarify saved settings on resume, authentication hints and the limits of built-in write and shell controls.

## 2026-09-15

- Report per-run token usage and the effective model: results now carry the run id from the terminal record, and usage is read from the session log's `model_completed` records for that run, since the `exec --json` stream never reports token counts. `Usage` keeps uncached input beside the cache counters (Meta reports the total input with the cache inside it) and gains the cache-write counter.

## 2026-09-11

- Recognize Muse Code's `Usage limit reached` notice as an exhausted weekly quota window, including its reset time, instead of waiting for a full subscription panel to time out.

## 2026-09-08

- Add `Muse::mcp()` to list, add, remove, enable, and disable native stdio and HTTP MCP server configurations with atomic settings writes.

- Read subscription quota and plan name from `/upgrade`, and available models with descriptions from `/model`, using PTY/Expect.

## 2026-09-07

- Add `Muse::quota()` using PTY/Expect to read current and weekly subscription usage with reset labels, bounded retries, and child-process cleanup.

## 1.0.0 - 2026-09-07

- Initial release: headless sessions over `muse exec --json`, resume by `--session-id`, MSP event parsing, version and authentication probes.
