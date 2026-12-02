<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;
use opportify\fraudprotection\integrations\commerce\Checkout;
use opportify\fraudprotection\integrations\commerce\OrderResults;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\DecisionPolicy;
use opportify\fraudprotection\screening\Outcome;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\Situation;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\LoadsYii;
use PHPUnit\Framework\TestCase;

final class CommerceCheckoutTest extends TestCase
{
    use LoadsYii;

    /**
     * @return array<string, mixed>
     */
    private static function billing(): array
    {
        return [
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'fullName' => 'Jane Doe',
            'companyName' => null,
            'phone' => '+14155551234',
            'address1' => '1 Main St',
            'address2' => 'Suite 2',
            'city' => 'Springfield',
            'region' => 'IL',
            'country' => 'US',
            'postalCode' => '62701',
            'message' => 'ignored: not a billing property',
        ];
    }

    private static function blockingSettings(): Settings
    {
        $settings = new Settings();
        $settings->blockCommerceCheckouts = true;

        return $settings;
    }

    public function test_maps_email_billing_address_and_visitor_context(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);

        $decision = Checkout::screen(new Settings(), $screening, 'jane@example.com', self::billing(), true);

        $this->assertNotNull($decision);
        $this->assertSame(Outcome::Allowed, $decision->outcome);
        $this->assertSame('commerce', $screening->calls[0]['source']);
        $this->assertSame([
            'email' => 'jane@example.com',
            'userIp' => '203.0.113.7',
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'fullName' => 'Jane Doe',
            'phone1' => '+14155551234',
            'address1' => '1 Main St',
            'address2' => 'Suite 2',
            'city' => 'Springfield',
            'region' => 'IL',
            'country' => 'US',
            'postalCode' => '62701',
            'formData' => ['user_agent' => 'Mozilla/5.0 (test)'],
            'opportifyToken' => 'tok_test',
            'opportifyFormUUID' => 'form-uuid',
            'origin' => 'shop.example.com',
            'submissionType' => 'checkout',
        ], $screening->onlyPayload());
    }

    public function test_monitor_only_by_default_even_when_form_blocking_is_on(): void
    {
        $this->assertFalse((new Settings())->blockCommerceCheckouts);
        $this->assertTrue((new Settings())->screenCommerceCheckouts);

        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);

        $decision = Checkout::screen(new Settings(), $screening, 'jane@example.com', [], true);

        $this->assertSame(Outcome::Flagged, $decision?->outcome);
        $this->assertFalse($screening->calls[0]['blocking']);
    }

    public function test_blocks_at_the_risk_level_when_checkout_blocking_is_on(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950);

        $decision = Checkout::screen(self::blockingSettings(), $screening, 'jane@example.com', [], true);

        $this->assertSame(Outcome::Blocked, $decision?->outcome);
        $this->assertTrue($decision->isBlocked());
    }

    public function test_below_the_risk_level_is_allowed_when_blocking_is_on(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::High, 800);

        $decision = Checkout::screen(self::blockingSettings(), $screening, 'jane@example.com', [], true);

        $this->assertSame(Outcome::Allowed, $decision?->outcome);
    }

    public function test_checkout_without_payment_is_only_recorded(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950);

        $decision = Checkout::screen(self::blockingSettings(), $screening, 'jane@example.com', [], false);

        $this->assertSame(Outcome::Flagged, $decision?->outcome);
    }

    public function test_api_error_lets_the_checkout_through(): void
    {
        $screening = FakeScreening::unreachable();

        $decision = Checkout::screen(self::blockingSettings(), $screening, 'jane@example.com', [], true);

        $this->assertSame(Outcome::Error, $decision?->outcome);
        $this->assertFalse($decision->isBlocked());
    }

    public function test_setting_off_skips_screening(): void
    {
        $settings = self::blockingSettings();
        $settings->screenCommerceCheckouts = false;
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950);

        $this->assertNull(Checkout::screen($settings, $screening, 'jane@example.com', [], true));
        $this->assertSame([], $screening->calls);
    }

    public function test_control_panel_and_console_orders_are_not_screened(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950);
        $screening->visitorRequest = false;

        $this->assertNull(Checkout::screen(self::blockingSettings(), $screening, 'jane@example.com', self::billing(), true));
        $this->assertSame([], $screening->calls);
    }

    public function test_is_available_only_when_the_plugin_is_enabled(): void
    {
        $this->assertFalse(Checkout::isAvailable(static fn (string $handle): bool => false));
        $this->assertTrue(Checkout::isAvailable(static fn (string $handle): bool => $handle === 'commerce'));
    }

    public function test_order_result_row_has_no_personal_data(): void
    {
        $decision = (new DecisionPolicy(false, RiskLevel::High))
            ->decide(new AnalysisResult(880, RiskLevel::High, ['email:disposable', 'ip:datacenter']));

        $row = OrderResults::toRow($decision);

        $this->assertSame([
            'outcome' => 'flagged',
            'score' => 880,
            'level' => 'high',
            'factors' => '["email:disposable","ip:datacenter"]',
            'reason' => null,
        ], $row);

        $this->assertSame([
            'outcome' => 'flagged',
            'score' => 880,
            'level' => 'high',
            'factors' => ['email:disposable', 'ip:datacenter'],
            'reason' => null,
            'dateUpdated' => '2026-12-01 10:00:00',
        ], OrderResults::fromRow($row + ['dateUpdated' => '2026-12-01 10:00:00']));
    }

    public function test_order_result_row_for_an_api_error(): void
    {
        $this->assertSame([
            'outcome' => 'error',
            'score' => null,
            'level' => null,
            'factors' => null,
            'reason' => 'http_503',
        ], OrderResults::toRow(Decision::error('http_503')));
    }

    public function test_blocked_checkout_gets_the_most_specific_message(): void
    {
        $result = new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(type: 'disposable'), new IpSignals('vpn'));
        $screening = FakeScreening::withLevel(RiskLevel::Highest, result: $result);

        $decision = Checkout::screen(self::blockingSettings(), $screening, 'jane@example.com', self::billing(), true);

        $this->assertNotNull($decision);
        $this->assertSame(Situation::EmailDisposable, $decision->situation);
        $this->assertSame(Settings::DEFAULT_MESSAGES['email_disposable'], $screening->getMessage($decision));
    }

    public function test_network_message_when_the_email_is_fine(): void
    {
        $result = new AnalysisResult(990, RiskLevel::Highest, [], new EmailSignals(formatValid: true), new IpSignals('cloud-provider', true));
        $screening = FakeScreening::withLevel(RiskLevel::Highest, result: $result);

        $decision = Checkout::screen(self::blockingSettings(), $screening, 'jane@example.com', self::billing(), true);

        $this->assertNotNull($decision);
        $this->assertSame(Settings::DEFAULT_MESSAGES['network_blocklisted'], $screening->getMessage($decision));
    }

    public function test_help_fix_email_stops_the_payment_but_not_a_completion_without_payment(): void
    {
        $result = new AnalysisResult(300, RiskLevel::Low, [], new EmailSignals(correction: 'jane@gmail.com'));
        $screening = FakeScreening::withLevel(RiskLevel::Low, result: $result);
        $screening->settings->helpFixEmail = true;

        $payment = Checkout::screen(new Settings(), $screening, 'jane@gmial.com', self::billing(), true);
        $this->assertNotNull($payment);
        $this->assertTrue($payment->isBlocked());
        $this->assertSame('Did you mean jane@gmail.com? Please confirm your email address.', $screening->getMessage($payment));

        $completion = Checkout::screen(new Settings(), $screening, 'jane@gmial.com', self::billing(), false);
        $this->assertNotNull($completion);
        $this->assertSame(Outcome::Allowed, $completion->outcome);
        $this->assertFalse($screening->calls[1]['canStop']);
    }
}
