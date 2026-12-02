<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;
use opportify\fraudprotection\screening\Guidance;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\Situation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GuidanceTest extends TestCase
{
    /** Every email signal at once: the correction wins. */
    private static function allEmailSignals(): EmailSignals
    {
        return new EmailSignals('jane.doe@gmail.com', false, 'disposable', true, 'no', true);
    }

    /**
     * Each row removes the signal that won the row before, so every step of
     * the decision order is checked against all the steps after it.
     *
     * @return array<string, array{EmailSignals, bool, Situation|null}>
     */
    public static function emailOrder(): array
    {
        return [
            'correction first' => [self::allEmailSignals(), true, Situation::EmailCorrection],
            'then invalid format' => [new EmailSignals(null, false, 'disposable', true, 'no', true), true, Situation::EmailInvalid],
            'then disposable' => [new EmailSignals(null, true, 'disposable', true, 'no', true), true, Situation::EmailDisposable],
            'then no-reply' => [new EmailSignals(null, true, 'free', true, 'no', true), true, Situation::EmailNoReply],
            'then undeliverable' => [new EmailSignals(null, true, 'free', false, 'no', true), true, Situation::EmailUndeliverable],
            'then role' => [new EmailSignals(null, true, 'free', false, 'yes', true), true, Situation::EmailRole],
            'role ignored when not included' => [new EmailSignals(null, true, 'free', false, 'yes', true), false, null],
            'deliverability unknown is fine' => [new EmailSignals(null, true, 'private', false, 'unknown', false), true, null],
            'nothing to fix' => [new EmailSignals(null, true, 'private', false, 'yes', false), true, null],
            'all signals missing' => [new EmailSignals(), true, null],
        ];
    }

    #[DataProvider('emailOrder')]
    public function test_email_decision_order(EmailSignals $email, bool $includeRole, ?Situation $expected): void
    {
        $this->assertSame($expected, Guidance::email($email, $includeRole));
    }

    public function test_missing_email_source_gives_no_email_situation(): void
    {
        $this->assertNull(Guidance::email(null, true));
    }

    /**
     * @return array<string, array{IpSignals|null, Situation|null}>
     */
    public static function networkOrder(): array
    {
        return [
            'tor' => [new IpSignals('tor', true), Situation::NetworkHighRisk],
            'open proxy' => [new IpSignals('open-proxy', false), Situation::NetworkHighRisk],
            'blocklisted before vpn' => [new IpSignals('vpn', true), Situation::NetworkBlocklisted],
            'blocklisted residential' => [new IpSignals('residential', true), Situation::NetworkBlocklisted],
            'vpn' => [new IpSignals('vpn', false), Situation::NetworkUnverified],
            'cloud provider' => [new IpSignals('cloud-provider', null), Situation::NetworkUnverified],
            'residential' => [new IpSignals('residential', false), null],
            'all signals missing' => [new IpSignals(), null],
            'source missing' => [null, null],
        ];
    }

    #[DataProvider('networkOrder')]
    public function test_network_decision_order(?IpSignals $ip, ?Situation $expected): void
    {
        $this->assertSame($expected, Guidance::network($ip));
    }

    public function test_blocked_email_problem_wins_over_network(): void
    {
        $result = new AnalysisResult(990, RiskLevel::Highest, [], self::allEmailSignals(), new IpSignals('tor', true));

        $this->assertSame(Situation::EmailCorrection, Guidance::forBlocked($result, true));
    }

    public function test_blocked_includes_role_addresses(): void
    {
        $result = new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(null, true, 'free', false, 'yes', true));

        $this->assertSame(Situation::EmailRole, Guidance::forBlocked($result, true));
    }

    public function test_blocked_without_email_guidance_skips_email_situations(): void
    {
        $result = new AnalysisResult(990, RiskLevel::Highest, [], self::allEmailSignals(), new IpSignals('vpn', false));

        $this->assertSame(Situation::NetworkUnverified, Guidance::forBlocked($result, false));
        $this->assertSame(Situation::Generic, Guidance::forBlocked(new AnalysisResult(990, RiskLevel::Highest, [], self::allEmailSignals()), false));
    }

    /**
     * @return array<string, array{RiskLevel, Situation}>
     */
    public static function networkLevels(): array
    {
        return [
            'highest' => [RiskLevel::Highest, Situation::NetworkHighRisk],
            'high' => [RiskLevel::High, Situation::NetworkHighRisk],
            'medium' => [RiskLevel::Medium, Situation::Generic],
            'low' => [RiskLevel::Low, Situation::Generic],
            'lowest' => [RiskLevel::Lowest, Situation::Generic],
        ];
    }

    #[DataProvider('networkLevels')]
    public function test_network_messages_only_at_high_or_highest(RiskLevel $level, Situation $expected): void
    {
        $result = new AnalysisResult(600, $level, [], null, new IpSignals('tor', false));

        $this->assertSame($expected, Guidance::forBlocked($result, true));
    }

    public function test_blocked_with_no_sources_is_generic(): void
    {
        $this->assertSame(Situation::Generic, Guidance::forBlocked(new AnalysisResult(990, RiskLevel::Highest), true));
    }

    public function test_email_situations_are_marked_as_email(): void
    {
        foreach (Situation::cases() as $situation) {
            $this->assertSame(str_starts_with($situation->name, 'Email'), $situation->isEmail(), $situation->name);
        }
    }
}
