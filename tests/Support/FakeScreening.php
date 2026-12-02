<?php

namespace opportify\fraudprotection\tests\Support;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\DecisionPolicy;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\ScreeningRequest;
use opportify\fraudprotection\screening\SubmissionType;
use opportify\fraudprotection\services\Screening;

/**
 * A Screening service that needs no Craft application: requests get fixed
 * visitor data, and the API is replaced by a canned result or error. The
 * real {@see DecisionPolicy} turns the result into a decision.
 */
final class FakeScreening extends Screening
{
    public const BLOCKED_MESSAGE = 'Blocked by test.';

    /** The API result to return, or null to simulate an unreachable API. */
    public ?AnalysisResult $result = null;

    public bool $blockingEnabled = false;

    public RiskLevel $threshold = RiskLevel::Highest;

    public bool $visitorRequest = true;

    /** @var list<array{request: ScreeningRequest, source: string, blocking: bool|null}> */
    public array $calls = [];

    public static function withLevel(RiskLevel $level, int $score = 900, bool $blockingEnabled = false): self
    {
        $screening = new self();
        $screening->result = new AnalysisResult($score, $level, ['email:disposable', 'ip:datacenter']);
        $screening->blockingEnabled = $blockingEnabled;

        return $screening;
    }

    public static function unreachable(): self
    {
        return new self();
    }

    public function createRequest(SubmissionType $type): ScreeningRequest
    {
        $request = new ScreeningRequest($type);
        if ($this->visitorRequest) {
            $request->userIp = '203.0.113.7';
            $request->requestContext = ['user_agent' => 'Mozilla/5.0 (test)'];
            $request->opportifyToken = 'tok_test';
            $request->opportifyFormUUID = 'form-uuid';
            $request->origin = 'shop.example.com';
        }

        return $request;
    }

    public function screen(ScreeningRequest $request, string $source = 'custom', ?bool $blockingEnabled = null): Decision
    {
        $this->calls[] = ['request' => $request, 'source' => $source, 'blocking' => $blockingEnabled];

        if ($this->result === null) {
            return Decision::error('connection');
        }

        return (new DecisionPolicy($blockingEnabled ?? $this->blockingEnabled, $this->threshold))->decide($this->result);
    }

    public function getBlockedMessage(): string
    {
        return self::BLOCKED_MESSAGE;
    }

    public function isVisitorRequest(): bool
    {
        return $this->visitorRequest;
    }

    /**
     * The payload of the only request sent.
     *
     * @return array<string, mixed>
     */
    public function onlyPayload(): array
    {
        if (count($this->calls) !== 1) {
            throw new \LogicException(sprintf('Expected one screening, got %d.', count($this->calls)));
        }

        return $this->calls[0]['request']->toPayload();
    }
}
