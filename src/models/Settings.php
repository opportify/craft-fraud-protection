<?php

namespace opportify\fraudprotection\models;

use Craft;
use craft\base\Model;
use craft\behaviors\EnvAttributeParserBehavior;
use craft\helpers\App;
use opportify\fraudprotection\screening\RiskLevel;

/**
 * Plugin settings.
 *
 * Every setting can also be set in `config/opportify-fraud-protection.php`,
 * which overrides the control panel value.
 */
class Settings extends Model
{
    /**
     * Opportify API key. Use an environment variable reference such as
     * `$OPPORTIFY_API_KEY` so the key stays out of project config.
     *
     * Nullable because Craft's environment variable parsing (during
     * validation) sets it to null when the referenced variable is not set.
     * Null and an empty string both mean “not configured”.
     */
    public ?string $apiKey = null;

    /** Screen new front-end user registrations. */
    public bool $screenRegistrations = true;

    /** Screen Contact Form submissions (when the Contact Form plugin is installed). */
    public bool $screenContactForm = true;

    /** Screen Freeform submissions (when the Freeform plugin is installed). */
    public bool $screenFreeform = true;

    /** Screen Wheel Form submissions (when the Wheel Form plugin is installed). */
    public bool $screenWheelForm = true;

    /** Screen Craft Commerce checkouts (when the Commerce plugin is installed). */
    public bool $screenCommerceCheckouts = true;

    /**
     * Stop Commerce payments at or above {@see $riskThreshold}. Independent of
     * {@see $blockingEnabled}, so checkouts stay in monitor mode until this is
     * turned on.
     */
    public bool $blockCommerceCheckouts = false;

    /**
     * Stop submissions at or above {@see $riskThreshold}. When false the
     * plugin only scores and logs (monitor mode).
     */
    public bool $blockingEnabled = false;

    /**
     * Lowest risk level that is flagged, or blocked when blocking is on.
     * One of `lowest`, `low`, `medium`, `high`, `highest`.
     */
    public string $riskThreshold = 'highest';

    /** Error shown to a visitor whose registration, form submission or payment is blocked. */
    public string $blockedMessage = 'We could not process your request. Please contact us if you think this is a mistake.';

    /** Seconds to wait for the API before letting the submission through. */
    public float $timeout = 3.0;

    /** Write one line per screening (outcome, level, score, factor codes; no personal data) to `storage/logs/opportify-fraud-protection-*.log`. */
    public bool $logResults = true;

    /**
     * Load the Opportify browser script on front-end pages (off by default).
     * `true`, `false` or an environment variable reference such as
     * `$OPPORTIFY_BROWSER_SIGNALS`.
     */
    public bool|string|null $browserSignalsEnabled = false;

    /**
     * Opportify public key (`pk_live_...` or `pk_test_...`) for the browser
     * script. Accepts an environment variable reference or an alias.
     * Null (an unset environment variable) means “not configured”.
     */
    public ?string $browserSignalsPublicKey = null;

    /**
     * The API key with environment variables resolved.
     */
    public function getApiKey(): string
    {
        return trim((string) App::parseEnv($this->apiKey));
    }

    /**
     * Whether the API key is a literal value rather than an environment
     * variable reference.
     */
    public function isApiKeyLiteral(): bool
    {
        $key = trim((string) $this->apiKey);

        return $key !== '' && ! str_starts_with($key, '$');
    }

    /**
     * Whether the browser script is turned on, with environment variables resolved.
     */
    public function isBrowserSignalsEnabled(): bool
    {
        return App::parseBooleanEnv($this->browserSignalsEnabled) ?? false;
    }

    /**
     * The public key with environment variables and aliases resolved.
     */
    public function getBrowserSignalsPublicKey(): string
    {
        return trim((string) App::parseEnv($this->browserSignalsPublicKey));
    }

    /**
     * Whether a value has the format of an Opportify public key.
     */
    public static function isValidPublicKey(string $key): bool
    {
        return preg_match('/^pk_(live|test)_[A-Za-z0-9_-]+$/', $key) === 1;
    }

    /**
     * Validates the resolved public key when the browser script is on.
     */
    public function validateBrowserSignalsPublicKey(string $attribute): void
    {
        if (! $this->isBrowserSignalsEnabled()) {
            return;
        }

        $key = $this->getBrowserSignalsPublicKey();
        if ($key === '') {
            $this->addError($attribute, Craft::t('opportify-fraud-protection', 'Enter your public key to turn on browser signals.'));
        } elseif (! self::isValidPublicKey($key)) {
            $this->addError($attribute, Craft::t('opportify-fraud-protection', 'The public key must start with `pk_live_` or `pk_test_`.'));
        }
    }

    public function getRiskThreshold(): RiskLevel
    {
        return RiskLevel::fromApi($this->riskThreshold) ?? RiskLevel::Highest;
    }

    public function attributeLabels(): array
    {
        return [
            'apiKey' => Craft::t('opportify-fraud-protection', 'API Key'),
            'riskThreshold' => Craft::t('opportify-fraud-protection', 'Risk level'),
            'blockedMessage' => Craft::t('opportify-fraud-protection', 'Blocked message'),
            'timeout' => Craft::t('opportify-fraud-protection', 'Timeout'),
            'browserSignalsEnabled' => Craft::t('opportify-fraud-protection', 'Enable browser signals'),
            'browserSignalsPublicKey' => Craft::t('opportify-fraud-protection', 'Public key'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defineBehaviors(): array
    {
        return array_merge(parent::defineBehaviors(), [
            'parser' => [
                'class' => EnvAttributeParserBehavior::class,
                'attributes' => ['apiKey', 'browserSignalsPublicKey'],
            ],
        ]);
    }

    /**
     * @return array<int, mixed>
     */
    protected function defineRules(): array
    {
        return array_merge(parent::defineRules(), [
            [['apiKey', 'blockedMessage', 'riskThreshold', 'browserSignalsPublicKey'], 'trim'],
            [['blockedMessage'], 'required'],
            [['riskThreshold'], 'in', 'range' => array_keys(RiskLevel::options())],
            [['timeout'], 'number', 'min' => 1, 'max' => 10],
            [['screenRegistrations', 'screenContactForm', 'screenFreeform', 'screenWheelForm', 'screenCommerceCheckouts', 'blockCommerceCheckouts', 'blockingEnabled', 'logResults'], 'boolean'],
            [['browserSignalsPublicKey'], 'validateBrowserSignalsPublicKey', 'skipOnEmpty' => false],
        ]);
    }
}
