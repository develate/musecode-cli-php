<?php

declare(strict_types=1);

namespace Develate\MusecodeCli;

use Develate\MusecodeCli\Value\ApprovalMode;
use Develate\MusecodeCli\Value\Effort;
use Develate\MusecodeCli\Value\SandboxNetwork;

/**
 * Everything that describes a session rather than a single run.
 *
 * Explicit options are sent on every start and resume. Muse may use saved
 * settings for omitted options, including the model on resume.
 */
final readonly class SessionOptions
{
    public ApprovalMode $approvalMode;

    private ?ApprovalMode $approvalOverride;

    /**
     * @param  string|null  $provider  startup provider (`echo` or `meta`), or null for the CLI default
     * @param  list<string>  $images  absolute image paths attached to every run of this session
     * @param  bool|null  $contributorMode  whether Meta may use this session's content for training, or null for
     *                                      the CLI's saved setting
     * @param  bool|null  $approvalJudge  whether the CLI's automatic reviewer decides approvals, or null for the
     *                                    CLI default
     * @param  bool  $trustWorkspace  load the workspace's own skills, rules and hooks; hooks run outside the sandbox
     */
    public function __construct(
        public string $cwd,
        public ?string $model = null,
        public ?Effort $effort = null,
        ?ApprovalMode $approvalMode = null,
        public ?string $permissionProfile = null,
        public ?string $workspace = null,
        public ?SandboxNetwork $sandboxNetwork = null,
        public bool $disableWrite = false,
        public bool $disableShell = false,
        public bool $disableApproval = false,
        public bool $disableSandbox = false,
        public bool $disableWebTools = false,
        public bool $noForeignPersonalContext = false,
        public ?int $maxModelSteps = null,
        public ?int $maxToolOutputBytes = null,
        public ?string $baseUrl = null,
        public ?string $provider = null,
        public array $images = [],
        public ?string $sessionId = null,
        public bool $disableRequestUserInput = false,
        public bool $allowWorkspaceSwitch = false,
        public ?bool $contributorMode = null,
        public ?bool $approvalJudge = null,
        public bool $trustWorkspace = false,
    ) {
        if ($cwd === '') {
            throw new \InvalidArgumentException('cwd must not be empty.');
        }
        if ($maxModelSteps !== null && $maxModelSteps < 1) {
            throw new \InvalidArgumentException('maxModelSteps must be at least 1.');
        }
        if ($maxToolOutputBytes !== null && $maxToolOutputBytes !== 0 && $maxToolOutputBytes < 9) {
            throw new \InvalidArgumentException('maxToolOutputBytes must be 0 or at least 9.');
        }

        $this->approvalMode = $approvalMode ?? ApprovalMode::OnRequest;
        $this->approvalOverride = $approvalMode;
    }

    public function withCwd(string $cwd): self
    {
        return $this->with(cwd: $cwd);
    }

    public function withModel(?string $model): self
    {
        return new self(
            $this->cwd, $model, $this->effort, $this->approvalOverride, $this->permissionProfile,
            $this->workspace, $this->sandboxNetwork, $this->disableWrite, $this->disableShell,
            $this->disableApproval, $this->disableSandbox,
            $this->disableWebTools, $this->noForeignPersonalContext, $this->maxModelSteps,
            $this->maxToolOutputBytes, $this->baseUrl, $this->provider, $this->images, $this->sessionId,
            $this->disableRequestUserInput, $this->allowWorkspaceSwitch, $this->contributorMode,
            $this->approvalJudge, $this->trustWorkspace,
        );
    }

    public function withEffort(?Effort $effort): self
    {
        return $this->with(effort: $effort);
    }

    public function withApprovalMode(ApprovalMode $approvalMode): self
    {
        return $this->with(approvalMode: $approvalMode);
    }

    public function approvalOverride(): ?ApprovalMode
    {
        return $this->approvalOverride;
    }

    public function withSessionId(?string $sessionId): self
    {
        return $this->with(sessionId: $sessionId);
    }

    /**
     * @param  list<string>|null  $images
     */
    public function with(
        ?string $cwd = null,
        ?string $model = null,
        ?Effort $effort = null,
        ?ApprovalMode $approvalMode = null,
        ?string $permissionProfile = null,
        ?string $workspace = null,
        ?SandboxNetwork $sandboxNetwork = null,
        ?bool $disableWrite = null,
        ?bool $disableShell = null,
        ?bool $disableApproval = null,
        ?bool $disableSandbox = null,
        ?bool $disableWebTools = null,
        ?bool $noForeignPersonalContext = null,
        ?int $maxModelSteps = null,
        ?int $maxToolOutputBytes = null,
        ?string $baseUrl = null,
        ?string $provider = null,
        ?array $images = null,
        ?string $sessionId = null,
        ?bool $disableRequestUserInput = null,
        ?bool $allowWorkspaceSwitch = null,
        ?bool $contributorMode = null,
        ?bool $approvalJudge = null,
        ?bool $trustWorkspace = null,
    ): self {
        return new self(
            cwd: $cwd ?? $this->cwd,
            model: $model ?? $this->model,
            effort: $effort ?? $this->effort,
            approvalMode: $approvalMode ?? $this->approvalOverride,
            permissionProfile: $permissionProfile ?? $this->permissionProfile,
            workspace: $workspace ?? $this->workspace,
            sandboxNetwork: $sandboxNetwork ?? $this->sandboxNetwork,
            disableWrite: $disableWrite ?? $this->disableWrite,
            disableShell: $disableShell ?? $this->disableShell,
            disableApproval: $disableApproval ?? $this->disableApproval,
            disableSandbox: $disableSandbox ?? $this->disableSandbox,
            disableWebTools: $disableWebTools ?? $this->disableWebTools,
            noForeignPersonalContext: $noForeignPersonalContext ?? $this->noForeignPersonalContext,
            maxModelSteps: $maxModelSteps ?? $this->maxModelSteps,
            maxToolOutputBytes: $maxToolOutputBytes ?? $this->maxToolOutputBytes,
            baseUrl: $baseUrl ?? $this->baseUrl,
            provider: $provider ?? $this->provider,
            images: $images ?? $this->images,
            sessionId: $sessionId ?? $this->sessionId,
            disableRequestUserInput: $disableRequestUserInput ?? $this->disableRequestUserInput,
            allowWorkspaceSwitch: $allowWorkspaceSwitch ?? $this->allowWorkspaceSwitch,
            contributorMode: $contributorMode ?? $this->contributorMode,
            approvalJudge: $approvalJudge ?? $this->approvalJudge,
            trustWorkspace: $trustWorkspace ?? $this->trustWorkspace,
        );
    }
}
