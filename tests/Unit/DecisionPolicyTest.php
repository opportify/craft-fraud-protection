<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\DecisionPolicy;
use opportify\fraudprotection\screening\Outcome;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\Situation;
use opportify\fraudprotection\screening\SubmissionType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DecisionPolicyTest extends TestCase
{
    public function test_monitor_mode_flags_but_never_blocks(): void
    {
        $policy = new DecisionPolicy(false, RiskLevel::High);

        $decision = $policy->decide(new AnalysisResult(980, RiskLevel::Highest));

        $this->assertSame(Outcome::Flagged, $decision->outcome);
        $this->assertFalse($decision->isBlocked());
    }

    public function test_blocking_mode_blocks_at_or_above_threshold(): void
    {
        $policy = new DecisionPolicy(true, RiskLevel::High);

        $this->assertTrue($policy->decide(new AnalysisResult(850, RiskLevel::High))->isBlocked());
        $this->assertTrue($policy->decide(new AnalysisResult(990, RiskLevel::Highest))->isBlocked());
    }

    public function test_results_below_threshold_are_allowed(): void
    {
        $policy = new DecisionPolicy(true, RiskLevel::High);

        $decision = $policy->decide(new AnalysisResult(500, RiskLevel::Medium));

        $this->assertSame(Outcome::Allowed, $decision->outcome);
        $this->assertFalse($decision->isBlocked());
    }

    public function test_skipped_and_error_decisions_never_block(): void
    {
        $this->assertFalse(Decision::skipped('no_api_key')->isBlocked());
        $this->assertFalse(Decision::error('http_500')->isBlocked());
    }

    public function test_summary_contains_no_personal_data(): void
    {
        $decision = new Decision(Outcome::Blocked, new AnalysisResult(910, RiskLevel::Highest, ['email:disposable', 'ip:vpn']));

        $this->assertSame(
            'Fraud Protection: submissionType=registration outcome=blocked level=highest score=910 factors=email:disposable,ip:vpn',
            $decision->summary(SubmissionType::Registration),
        );
        $this->assertSame(
            'Fraud Protection: submissionType=contactForm outcome=error reason=http_429',
            Decision::error('http_429')->summary(SubmissionType::ContactForm),
        );
    }

    public function test_blocked_decision_carries_the_most_specific_situation(): void
    {
        $policy = new DecisionPolicy(true, RiskLevel::High, emailGuidance: true);
        $result = new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(type: 'disposable'), new IpSignals('tor'));

        $decision = $policy->decide($result);

        $this->assertSame(Outcome::Blocked, $decision->outcome);
        $this->assertSame(Situation::EmailDisposable, $decision->situation);
        $this->assertNull($decision->reason);
    }

    public function test_blocked_without_email_guidance_uses_network_or_generic(): void
    {
        $policy = new DecisionPolicy(true, RiskLevel::High, emailGuidance: false);

        $this->assertSame(
            Situation::NetworkHighRisk,
            $policy->decide(new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(type: 'disposable'), new IpSignals('tor')))->situation,
        );
        $this->assertSame(Situation::Generic, $policy->decide(new AnalysisResult(990, RiskLevel::Highest))->situation);
    }

    public function test_help_fix_off_keeps_todays_behaviour(): void
    {
        $policy = new DecisionPolicy(true, RiskLevel::Highest, emailGuidance: true, helpFixEmail: false);

        $decision = $policy->decide(new AnalysisResult(300, RiskLevel::Low, [], new EmailSignals(correction: 'jane@gmail.com')));

        $this->assertSame(Outcome::Allowed, $decision->outcome);
        $this->assertNull($decision->situation);
    }

    /**
     * @return array<string, array{EmailSignals, Situation}>
     */
    public static function fixableEmails(): array
    {
        return [
            'correction' => [new EmailSignals(correction: 'jane@gmail.com'), Situation::EmailCorrection],
            'invalid' => [new EmailSignals(formatValid: false), Situation::EmailInvalid],
            'disposable' => [new EmailSignals(type: 'disposable'), Situation::EmailDisposable],
            'no-reply' => [new EmailSignals(noReply: true), Situation::EmailNoReply],
            'undeliverable' => [new EmailSignals(deliverable: 'no'), Situation::EmailUndeliverable],
        ];
    }

    #[DataProvider('fixableEmails')]
    public function test_help_fix_stops_fixable_emails_below_the_risk_level(EmailSignals $email, Situation $expected): void
    {
        $policy = new DecisionPolicy(false, RiskLevel::Highest, emailGuidance: true, helpFixEmail: true);

        $decision = $policy->decide(new AnalysisResult(250, RiskLevel::Lowest, [], $email));

        $this->assertSame(Outcome::Blocked, $decision->outcome);
        $this->assertSame($expected, $decision->situation);
        $this->assertSame(Decision::REASON_EMAIL_GUIDANCE, $decision->reason);
    }

    public function test_help_fix_role_addresses_need_their_own_setting(): void
    {
        $result = new AnalysisResult(300, RiskLevel::Low, [], new EmailSignals(roleAddress: true));

        $this->assertSame(Outcome::Allowed, (new DecisionPolicy(true, RiskLevel::High, true, true, false))->decide($result)->outcome);

        $decision = (new DecisionPolicy(true, RiskLevel::High, true, true, true))->decide($result);
        $this->assertSame(Outcome::Blocked, $decision->outcome);
        $this->assertSame(Situation::EmailRole, $decision->situation);
    }

    public function test_help_fix_ignores_network_problems_and_clean_addresses(): void
    {
        $policy = new DecisionPolicy(false, RiskLevel::High, emailGuidance: true, helpFixEmail: true, helpFixRole: true);

        $this->assertSame(Outcome::Allowed, $policy->decide(new AnalysisResult(500, RiskLevel::Medium, [], new EmailSignals(deliverable: 'unknown'), new IpSignals('tor', true)))->outcome);
        $this->assertSame(Outcome::Allowed, $policy->decide(new AnalysisResult(500, RiskLevel::Medium))->outcome);
    }

    public function test_help_fix_applies_in_monitor_mode_and_keeps_flagging_otherwise(): void
    {
        $policy = new DecisionPolicy(false, RiskLevel::High, emailGuidance: true, helpFixEmail: true);

        $this->assertSame(Situation::EmailInvalid, $policy->decide(new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(formatValid: false)))->situation);
        $this->assertSame(Outcome::Flagged, $policy->decide(new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(formatValid: true)))->outcome);
    }

    public function test_help_fix_never_applies_without_email_guidance_or_when_the_caller_cannot_stop(): void
    {
        $result = new AnalysisResult(300, RiskLevel::Low, [], new EmailSignals(type: 'disposable'));

        $this->assertSame(Outcome::Allowed, (new DecisionPolicy(false, RiskLevel::High, emailGuidance: false, helpFixEmail: true))->decide($result)->outcome);
        $this->assertSame(Outcome::Allowed, (new DecisionPolicy(false, RiskLevel::High, emailGuidance: true, helpFixEmail: true, canStop: false))->decide($result)->outcome);
    }

    public function test_summary_names_the_message_without_personal_data(): void
    {
        $decision = new Decision(
            Outcome::Blocked,
            new AnalysisResult(300, RiskLevel::Low, [], new EmailSignals(correction: 'jane@gmail.com')),
            Decision::REASON_EMAIL_GUIDANCE,
            Situation::EmailCorrection,
        );

        $this->assertSame(
            'Fraud Protection: submissionType=registration outcome=blocked level=low score=300 message=email_correction reason=email_guidance',
            $decision->summary(SubmissionType::Registration),
        );
    }
}
