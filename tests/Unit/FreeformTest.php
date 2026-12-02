<?php

namespace opportify\fraudprotection\tests\Unit;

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

        $this->assertSame(FakeScreening::BLOCKED_MESSAGE, Freeform::screen(new Settings(), $screening, self::fields()));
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
