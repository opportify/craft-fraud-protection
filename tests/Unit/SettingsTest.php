<?php

namespace opportify\fraudprotection\tests\Unit;

use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\web\BrowserSignals;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // craft\base\Model needs the Yii base class; no Craft application is started.
        if (! class_exists('Yii', false)) {
            require_once dirname(__DIR__, 2).'/vendor/yiisoft/yii2/Yii.php';
        }
    }

    protected function tearDown(): void
    {
        putenv('OPPORTIFY_TEST_PUBLIC_KEY');
        putenv('OPPORTIFY_TEST_BROWSER_SIGNALS');
    }

    public function test_browser_signals_are_off_by_default(): void
    {
        $settings = new Settings();

        $this->assertFalse($settings->isBrowserSignalsEnabled());
        $this->assertSame('', $settings->getBrowserSignalsPublicKey());
        $this->assertNull(BrowserSignals::scriptOptions($settings));
    }

    public function test_enabled_setting_accepts_booleans_menu_values_and_env_vars(): void
    {
        $settings = new Settings();

        $settings->browserSignalsEnabled = true;
        $this->assertTrue($settings->isBrowserSignalsEnabled());

        $settings->browserSignalsEnabled = '0';
        $this->assertFalse($settings->isBrowserSignalsEnabled());

        putenv('OPPORTIFY_TEST_BROWSER_SIGNALS=true');
        $settings->browserSignalsEnabled = '$OPPORTIFY_TEST_BROWSER_SIGNALS';
        $this->assertTrue($settings->isBrowserSignalsEnabled());

        $settings->browserSignalsEnabled = '$OPPORTIFY_TEST_UNDEFINED';
        $this->assertFalse($settings->isBrowserSignalsEnabled());
    }

    public function test_public_key_resolves_env_vars(): void
    {
        putenv('OPPORTIFY_TEST_PUBLIC_KEY=pk_test_abc123');
        $settings = new Settings();
        $settings->browserSignalsPublicKey = '$OPPORTIFY_TEST_PUBLIC_KEY';

        $this->assertSame('pk_test_abc123', $settings->getBrowserSignalsPublicKey());
    }

    public function test_public_key_format(): void
    {
        $this->assertTrue(Settings::isValidPublicKey('pk_live_abc123'));
        $this->assertTrue(Settings::isValidPublicKey('pk_test_A-b_9'));
        $this->assertFalse(Settings::isValidPublicKey(''));
        $this->assertFalse(Settings::isValidPublicKey('pk_live_'));
        $this->assertFalse(Settings::isValidPublicKey('sk_live_abc123'));
        $this->assertFalse(Settings::isValidPublicKey('pk_live_abc" onload="x'));
    }

    public function test_script_tag_options_when_enabled(): void
    {
        $settings = new Settings();
        $settings->browserSignalsEnabled = true;
        $settings->browserSignalsPublicKey = 'pk_live_abc123';

        $options = BrowserSignals::scriptOptions($settings);

        $this->assertNotNull($options);
        $this->assertSame('pk_live_abc123', $options['data-opportify-key']);
        $this->assertSame('disabled', $options['data-opty-intercept']);
        $this->assertTrue($options['async']);
        $this->assertSame('https://cdn.opportify.ai/f/v1.3.8.min.js', BrowserSignals::SCRIPT_URL);
    }

    public function test_script_is_not_loaded_with_an_invalid_key(): void
    {
        $settings = new Settings();
        $settings->browserSignalsEnabled = true;
        $settings->browserSignalsPublicKey = 'not-a-key';

        $this->assertNull(BrowserSignals::scriptOptions($settings));
    }
}
