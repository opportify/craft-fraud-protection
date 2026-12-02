<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;
use opportify\fraudprotection\integrations\FormError;
use opportify\fraudprotection\integrations\Freeform;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\LoadsYii;
use PHPUnit\Framework\TestCase;

final class FreeformTest extends TestCase
{
    use LoadsYii;

    /**
     * @return list<array{type: string, handle: string, value: mixed}>
     */
    private static function fields(): array
    {
        return [
            ['type' => 'text', 'handle' => 'firstName', 'value' => 'Jane'],
            ['type' => 'text', 'handle' => 'lastName', 'value' => 'Doe'],
            ['type' => 'email', 'handle' => 'email', 'value' => 'jane@example.com'],
            ['type' => 'phone', 'handle' => 'phone', 'value' => '+14155551234'],
            ['type' => 'website', 'handle' => 'homepage', 'value' => 'https://example.com'],
            ['type' => 'text', 'handle' => 'companyName', 'value' => 'Acme'],
            ['type' => 'text', 'handle' => 'city', 'value' => 'Springfield'],
            ['type' => 'textarea', 'handle' => 'message', 'value' => 'Hello there'],
            ['type' => 'hidden', 'handle' => 'subject', 'value' => 'ignored: hidden field'],
            ['type' => 'dropdown', 'handle' => 'country', 'value' => 'ignored: not a text field'],
        ];
    }

    public function test_maps_fields_by_type_and_handle(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);

        $this->assertNull(Freeform::screen(new Settings(), $screening, self::fields()));

        $this->assertSame('freeform', $screening->calls[0]['source']);
        $this->assertSame([
            'email' => 'jane@example.com',
            'userIp' => '203.0.113.7',
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'phone1' => '+14155551234',
            'companyName' => 'Acme',
            'website' => 'https://example.com',
            'message' => 'Hello there',
            'city' => 'Springfield',
            'formData' => ['user_agent' => 'Mozilla/5.0 (test)'],
            'opportifyToken' => 'tok_test',
            'opportifyFormUUID' => 'form-uuid',
            'origin' => 'shop.example.com',
            'submissionType' => 'contactForm',
        ], $screening->onlyPayload());
    }

    public function test_monitor_mode_lets_a_risky_submission_through(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: false);

        $this->assertNull(Freeform::screen(new Settings(), $screening, self::fields()));
        $this->assertCount(1, $screening->calls);
    }

    public function test_blocks_with_the_blocked_message(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);

        $this->assertEquals(new FormError(FakeScreening::BLOCKED_MESSAGE), Freeform::screen(new Settings(), $screening, self::fields()));
    }

    public function test_email_message_goes_on_the_email_field(): void
    {
        $result = new AnalysisResult(950, RiskLevel::Highest, [], new EmailSignals(type: 'disposable'));
        $screening = FakeScreening::withLevel(RiskLevel::Highest, blockingEnabled: true, result: $result);

        $this->assertEquals(
            new FormError(Settings::DEFAULT_MESSAGES['email_disposable'], 'email'),
            Freeform::screen(new Settings(), $screening, self::fields()),
        );
    }

    public function test_email_message_is_form_level_when_no_email_field_has_a_value(): void
    {
        $result = new AnalysisResult(950, RiskLevel::Highest, [], new EmailSignals(correction: 'jane@gmail.com'));
        $screening = FakeScreening::withLevel(RiskLevel::Highest, blockingEnabled: true, result: $result);
        $screening->visitorRequest = true;
        $fields = array_values(array_filter(self::fields(), static fn (array $field): bool => $field['type'] !== 'email'));

        $this->assertEquals(
            new FormError('Did you mean jane@gmail.com? Please confirm your email address.'),
            Freeform::screen(new Settings(), $screening, $fields),
        );
    }

    public function test_network_message_is_form_level(): void
    {
        $result = new AnalysisResult(950, RiskLevel::Highest, [], new EmailSignals(), new IpSignals('tor'));
        $screening = FakeScreening::withLevel(RiskLevel::Highest, blockingEnabled: true, result: $result);

        $this->assertEquals(
            new FormError(Settings::DEFAULT_MESSAGES['network_high_risk']),
            Freeform::screen(new Settings(), $screening, self::fields()),
        );
    }

    public function test_help_fix_email_stops_a_low_risk_submission_on_the_email_field(): void
    {
        $settings = new Settings();
        $result = new AnalysisResult(300, RiskLevel::Low, [], new EmailSignals(deliverable: 'no'));
        $screening = FakeScreening::withLevel(RiskLevel::Low, blockingEnabled: false, result: $result);
        $screening->settings->helpFixEmail = true;

        $this->assertEquals(
            new FormError(Settings::DEFAULT_MESSAGES['email_undeliverable'], 'email'),
            Freeform::screen($settings, $screening, self::fields()),
        );
    }

    public function test_a_low_risk_submission_is_not_blocked(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Medium, 600, blockingEnabled: true);

        $this->assertNull(Freeform::screen(new Settings(), $screening, self::fields()));
    }

    public function test_api_error_lets_the_submission_through(): void
    {
        $screening = FakeScreening::unreachable();
        $screening->blockingEnabled = true;

        $this->assertNull(Freeform::screen(new Settings(), $screening, self::fields()));
        $this->assertCount(1, $screening->calls);
    }

    public function test_setting_off_skips_screening(): void
    {
        $settings = new Settings();
        $settings->screenFreeform = false;
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);

        $this->assertNull(Freeform::screen($settings, $screening, self::fields()));
        $this->assertSame([], $screening->calls);
    }

    public function test_setting_is_on_by_default(): void
    {
        $this->assertTrue((new Settings())->screenFreeform);
    }

    public function test_is_available_only_when_the_plugin_is_enabled(): void
    {
        $this->assertFalse(Freeform::isAvailable(static fn (string $handle): bool => false));
        $this->assertFalse(Freeform::isAvailable(static fn (string $handle): bool => $handle !== 'freeform'));
        $this->assertTrue(Freeform::isAvailable(static fn (string $handle): bool => $handle === 'freeform'));
    }
}
