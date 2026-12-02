<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\helpers\App;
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
        putenv('OPPORTIFY_TEST_API_KEY');
        putenv('OPPORTIFY_TEST_EMAIL_VALIDATION');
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
        $this->assertTrue(Settings::isValidPublicKey('pk_0a1B2c3D4e5F6a7B8c9D'));
        $this->assertFalse(Settings::isValidPublicKey('pk_'));
        $this->assertFalse(Settings::isValidPublicKey('pk 0a1b2c'));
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
        $this->assertArrayNotHasKey('data-opty-email-validation', $options);
    }

    public function test_script_is_not_loaded_with_an_invalid_key(): void
    {
        $settings = new Settings();
        $settings->browserSignalsEnabled = true;
        $settings->browserSignalsPublicKey = 'not-a-key';

        $this->assertNull(BrowserSignals::scriptOptions($settings));
    }

    public function test_unset_env_vars_parse_to_null_and_mean_not_configured(): void
    {
        $settings = new Settings();

        // What Craft's EnvAttributeParserBehavior does during validation when the
        // referenced variables are not set: it assigns the parsed value, null.
        $apiKey = App::parseEnv('$OPPORTIFY_TEST_UNSET_API_KEY');
        $publicKey = App::parseEnv('$OPPORTIFY_TEST_UNSET_PUBLIC_KEY');
        $this->assertNull($apiKey);
        $this->assertNull($publicKey);

        $settings->apiKey = $apiKey;
        $settings->browserSignalsPublicKey = $publicKey;
        $settings->browserSignalsEnabled = App::parseEnv('$OPPORTIFY_TEST_UNSET_SIGNALS');

        $this->assertSame('', $settings->getApiKey());
        $this->assertFalse($settings->isApiKeyLiteral());
        $this->assertSame('', $settings->getBrowserSignalsPublicKey());
        $this->assertFalse($settings->isBrowserSignalsEnabled());
        $this->assertNull(BrowserSignals::scriptOptions($settings));

        $settings->validateBrowserSignalsPublicKey('browserSignalsPublicKey');
        $this->assertFalse($settings->hasErrors());
    }

    public function test_null_values_from_project_config_are_accepted(): void
    {
        $settings = new Settings();
        $settings->setAttributes(['apiKey' => null, 'browserSignalsPublicKey' => null, 'browserSignalsEnabled' => null], false);

        $this->assertSame('', $settings->getApiKey());
        $this->assertSame('', $settings->getBrowserSignalsPublicKey());
        $this->assertFalse($settings->isBrowserSignalsEnabled());
    }

    public function test_env_var_api_key_is_resolved_and_not_literal(): void
    {
        putenv('OPPORTIFY_TEST_API_KEY=  key-from-env  ');
        $settings = new Settings();
        $settings->apiKey = '$OPPORTIFY_TEST_API_KEY';

        $this->assertSame('key-from-env', $settings->getApiKey());
        $this->assertFalse($settings->isApiKeyLiteral());

        $settings->apiKey = 'literal-key';
        $this->assertTrue($settings->isApiKeyLiteral());
    }

    public function test_guidance_and_email_validation_are_off_by_default(): void
    {
        $settings = new Settings();

        $this->assertFalse($settings->helpFixEmail);
        $this->assertFalse($settings->helpFixRoleAddress);
        $this->assertFalse($settings->isEmailValidationEnabled());
    }

    public function test_email_validation_needs_browser_signals(): void
    {
        $settings = new Settings();
        $settings->emailValidationEnabled = true;
        $settings->browserSignalsPublicKey = 'pk_live_abc123';

        $this->assertFalse($settings->isEmailValidationEnabled());
        $this->assertNull(BrowserSignals::scriptOptions($settings));

        $settings->browserSignalsEnabled = true;
        $this->assertTrue($settings->isEmailValidationEnabled());
    }

    public function test_email_validation_accepts_menu_values_and_env_vars(): void
    {
        $settings = new Settings();
        $settings->browserSignalsEnabled = true;

        $settings->emailValidationEnabled = '1';
        $this->assertTrue($settings->isEmailValidationEnabled());

        $settings->emailValidationEnabled = '0';
        $this->assertFalse($settings->isEmailValidationEnabled());

        putenv('OPPORTIFY_TEST_EMAIL_VALIDATION=true');
        $settings->emailValidationEnabled = '$OPPORTIFY_TEST_EMAIL_VALIDATION';
        $this->assertTrue($settings->isEmailValidationEnabled());

        $settings->emailValidationEnabled = '$OPPORTIFY_TEST_UNDEFINED';
        $this->assertFalse($settings->isEmailValidationEnabled());

        $settings->emailValidationEnabled = null;
        $this->assertFalse($settings->isEmailValidationEnabled());
    }

    public function test_script_tag_gets_the_email_validation_attribute_when_on(): void
    {
        $settings = new Settings();
        $settings->browserSignalsEnabled = true;
        $settings->browserSignalsPublicKey = 'pk_live_abc123';
        $settings->emailValidationEnabled = true;

        $options = BrowserSignals::scriptOptions($settings);

        $this->assertNotNull($options);
        $this->assertTrue($options['data-opty-email-validation']);
        $this->assertSame('disabled', $options['data-opty-intercept']);
    }

    public function test_pinned_script_supports_email_validation(): void
    {
        $this->assertSame('https://cdn.opportify.ai/f/v1.6.0.min.js', BrowserSignals::SCRIPT_URL);
    }
}
