<?php

namespace opportify\fraudprotection\tests\Support;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\ScreeningRequest;
use opportify\fraudprotection\screening\SubmissionType;
use opportify\fraudprotection\services\Screening;

/**
 * A Screening service that needs no Craft application: requests get fixed
 * visitor data, and the API is replaced by a canned result or error. The
 * real decision policy ({@see Screening::policy()}) and messages are used,
 * with {@see FakeScreening::$settings}.
 */
final class FakeScreening extends Screening
{
    public const BLOCKED_MESSAGE = 'Blocked by test.';

    /** The API result to return, or null to simulate an unreachable API. */
    public ?AnalysisResult $result = null;

    public bool $blockingEnabled = false;

    public RiskLevel $threshold = RiskLevel::Highest;

    public bool $visitorRequest = true;

    /** Settings for the decision policy and messages. Blocking and the risk level come from the properties above. */
    public Settings $settings;

    /** @var list<array{request: ScreeningRequest, source: string, blocking: bool|null, canStop: bool}> */
    public array $calls = [];

    public function __construct()
    {
        parent::__construct();
        $this->settings = new Settings();
        $this->settings->blockedMessage = self::BLOCKED_MESSAGE;
    }

    public static function withLevel(RiskLevel $level, int $score = 900, bool $blockingEnabled = false, ?AnalysisResult $result = null): self
    {
        $screening = new self();
        $screening->result = $result ?? new AnalysisResult($score, $level, ['email:disposable', 'ip:datacenter']);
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

    public function screen(ScreeningRequest $request, string $source = 'custom', ?bool $blockingEnabled = null, bool $canStop = true): Decision
    {
        $this->calls[] = ['request' => $request, 'source' => $source, 'blocking' => $blockingEnabled, 'canStop' => $canStop];

        if ($this->result === null) {
            return Decision::error('connection');
        }

        $this->settings->riskThreshold = $this->threshold->value;

        return self::policy($this->settings, $blockingEnabled ?? $this->blockingEnabled, $this->visitorRequest, $canStop)
            ->decide($this->result);
    }

    protected function settings(): Settings
    {
        return $this->settings;
    }

    /** @var list<string> Messages that were translated, in order. */
    public array $translated = [];

    protected function translate(string $message): string
    {
        $this->translated[] = $message;

        return $message;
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
