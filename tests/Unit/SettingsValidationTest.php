<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\services\Security;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\TestCase;

final class SettingsValidationTest extends TestCase
{
    use UsesFakeApp {
        setUp as installApp;
    }

    protected function setUp(): void
    {
        $this->installApp();
        // Craft's environment variable parser asks the security service which values are sensitive.
        $this->app->security = $this->createMock(Security::class);
    }

    public function test_default_settings_are_valid(): void
    {
        $settings = new Settings();

        $this->assertTrue($settings->validate(), (string) json_encode($settings->getErrors()));
        $this->assertSame(RiskLevel::Highest, $settings->getRiskThreshold());
    }

    public function test_values_are_trimmed(): void
    {
        $settings = new Settings();
        $settings->apiKey = '  test-key-placeholder  ';
        $settings->riskThreshold = ' high ';

        $this->assertTrue($settings->validate());
        $this->assertSame('test-key-placeholder', $settings->apiKey);
        $this->assertSame(RiskLevel::High, $settings->getRiskThreshold());
    }

    public function test_rejects_an_unknown_risk_level_an_out_of_range_timeout_and_an_empty_message(): void
    {
        $settings = new Settings();
        $settings->riskThreshold = 'extreme';
        $settings->timeout = 30;
        $settings->blockedMessage = ' ';

        $this->assertFalse($settings->validate());
        $this->assertEqualsCanonicalizing(['riskThreshold', 'blockedMessage', 'timeout'], array_keys($settings->getErrors()));
        $this->assertSame('Generic message cannot be blank.', $settings->getFirstError('blockedMessage'));
    }

    public function test_an_unknown_risk_level_falls_back_to_highest(): void
    {
        $settings = new Settings();
        $settings->riskThreshold = 'extreme';

        $this->assertSame(RiskLevel::Highest, $settings->getRiskThreshold());
    }

    public function test_browser_signals_need_a_public_key(): void
    {
        $settings = new Settings();
        $settings->browserSignalsEnabled = true;

        $this->assertFalse($settings->validate());
        $this->assertSame('Enter your public key to turn on browser signals.', $settings->getFirstError('browserSignalsPublicKey'));
    }

    public function test_browser_signals_need_a_well_formed_public_key(): void
    {
        $settings = new Settings();
        $settings->browserSignalsEnabled = true;
        $settings->browserSignalsPublicKey = 'sk_live_abc123';

        $this->assertFalse($settings->validate());
        $this->assertSame('The public key must start with `pk_`.', $settings->getFirstError('browserSignalsPublicKey'));

        $settings->browserSignalsPublicKey = 'pk_live_abc123';
        $this->assertTrue($settings->validate());
    }

    public function test_labels(): void
    {
        $settings = new Settings();

        $this->assertSame('API Key', $settings->getAttributeLabel('apiKey'));
        $this->assertSame('Risk level', $settings->getAttributeLabel('riskThreshold'));
        $this->assertSame('Public key', $settings->getAttributeLabel('browserSignalsPublicKey'));
    }
}
