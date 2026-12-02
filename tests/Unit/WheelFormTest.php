<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\api\AnalysisResult;
use opportify\fraudprotection\api\EmailSignals;
use opportify\fraudprotection\api\IpSignals;
use opportify\fraudprotection\integrations\FormError;
use opportify\fraudprotection\integrations\WheelForm;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\tests\Support\FakeScreening;
use opportify\fraudprotection\tests\Support\LoadsYii;
use PHPUnit\Framework\TestCase;
use wheelform\events\MessageEvent;

final class WheelFormTest extends TestCase
{
    use LoadsYii;

    /**
     * @return list<array{type: string, handle: string, value: mixed}>
     */
    private static function fields(): array
    {
        return [
            ['type' => 'text', 'handle' => 'name', 'value' => 'Jane Doe'],
            ['type' => 'email', 'handle' => 'email', 'value' => 'jane@example.com'],
            ['type' => 'tel', 'handle' => 'phone', 'value' => '+14155551234'],
            ['type' => 'text', 'handle' => 'subject', 'value' => 'Quote'],
            ['type' => 'textarea', 'handle' => 'message', 'value' => 'Hello there'],
            ['type' => 'checkbox', 'handle' => 'company', 'value' => ['ignored: not a text field']],
            ['type' => 'hidden', 'handle' => 'website', 'value' => 'ignored: hidden field'],
        ];
    }

    public function test_maps_fields_by_type_and_handle(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Low, 300);

        $this->assertNull(WheelForm::screen(new Settings(), $screening, self::fields()));

        $this->assertSame('wheel-form', $screening->calls[0]['source']);
        $this->assertSame([
            'email' => 'jane@example.com',
            'userIp' => '203.0.113.7',
            'fullName' => 'Jane Doe',
            'phone1' => '+14155551234',
            'subject' => 'Quote',
            'message' => 'Hello there',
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

        $this->assertNull(WheelForm::screen(new Settings(), $screening, self::fields()));
    }

    public function test_blocks_with_the_blocked_message(): void
    {
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);

        $this->assertEquals(new FormError(FakeScreening::BLOCKED_MESSAGE), WheelForm::screen(new Settings(), $screening, self::fields()));
    }

    public function test_email_message_goes_on_the_email_field(): void
    {
        $result = new AnalysisResult(950, RiskLevel::Highest, [], new EmailSignals(type: 'disposable'));
        $screening = FakeScreening::withLevel(RiskLevel::Highest, blockingEnabled: true, result: $result);

        $this->assertEquals(
            new FormError(Settings::DEFAULT_MESSAGES['email_disposable'], 'email'),
            WheelForm::screen(new Settings(), $screening, self::fields()),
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
            WheelForm::screen(new Settings(), $screening, $fields),
        );
    }

    public function test_network_message_is_form_level(): void
    {
        $result = new AnalysisResult(950, RiskLevel::Highest, [], new EmailSignals(), new IpSignals('tor'));
        $screening = FakeScreening::withLevel(RiskLevel::Highest, blockingEnabled: true, result: $result);

        $this->assertEquals(
            new FormError(Settings::DEFAULT_MESSAGES['network_high_risk']),
            WheelForm::screen(new Settings(), $screening, self::fields()),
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
            WheelForm::screen($settings, $screening, self::fields()),
        );
    }

    public function test_api_error_lets_the_submission_through(): void
    {
        $screening = FakeScreening::unreachable();
        $screening->blockingEnabled = true;

        $this->assertNull(WheelForm::screen(new Settings(), $screening, self::fields()));
    }

    public function test_setting_off_skips_screening(): void
    {
        $settings = new Settings();
        $settings->screenWheelForm = false;
        $screening = FakeScreening::withLevel(RiskLevel::Highest, 950, blockingEnabled: true);

        $this->assertNull(WheelForm::screen($settings, $screening, self::fields()));
        $this->assertSame([], $screening->calls);
    }

    public function test_block_adds_a_form_error_and_keeps_other_errors(): void
    {
        $event = new MessageEvent(['form_id' => 1, 'message' => [], 'errors' => ['form' => ['Existing']]]);

        WheelForm::addError($event, 'Blocked');

        $this->assertSame(['form' => ['Existing', 'Blocked']], $event->errors);

        $event = new MessageEvent(['form_id' => 1, 'message' => [], 'errors' => []]);
        WheelForm::addError($event, 'Blocked');

        $this->assertSame(['form' => ['Blocked']], $event->errors);
    }

    public function test_email_error_is_added_under_the_field_name(): void
    {
        $event = new MessageEvent(['form_id' => 1, 'message' => [], 'errors' => []]);

        WheelForm::addError($event, 'Check your email', 'email');

        $this->assertSame(['email' => ['Check your email']], $event->errors);
    }

    public function test_is_available_only_when_the_plugin_is_enabled(): void
    {
        $this->assertFalse(WheelForm::isAvailable(static fn (string $handle): bool => false));
        $this->assertTrue(WheelForm::isAvailable(static fn (string $handle): bool => $handle === 'wheelform'));
    }
}
