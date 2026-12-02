<?php

namespace opportify\fraudprotection\models;

use Craft;
use craft\base\Model;
use craft\behaviors\EnvAttributeParserBehavior;
use craft\helpers\App;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\screening\Situation;

/**
 * Plugin settings.
 *
 * Every setting can also be set in `config/opportify-fraud-protection.php`,
 * which overrides the control panel value.
 */
class Settings extends Model
{
    /** Default message per situation. {@see Situation::Generic} uses {@see $blockedMessage}. */
    public const DEFAULT_MESSAGES = [
        'email_correction' => 'Did you mean {suggestion}? Please confirm your email address.',
        'email_invalid' => 'The email address provided does not look valid. Please review it.',
        'email_disposable' => 'Temporary or disposable email addresses are not accepted. Please use a permanent email address.',
        'email_noreply' => 'This address cannot receive replies. Please use an email address you can check.',
        'email_undeliverable' => 'We could not confirm this email address with the provider. Could you double-check it?',
        'email_role' => 'This looks like a shared inbox. For your account, please use a personal email address.',
        'network_high_risk' => 'The connection you are using was flagged as high risk. Please switch to your regular internet connection to continue.',
        'network_blocklisted' => 'Your connection was flagged for suspicious activity. Please try a different network or contact support.',
        'network_unverified' => 'We could not verify your connection. Please try again from a standard home or office network.',
        'generic' => 'We couldn\'t verify some of the details you entered. Please check them and try again.',
    ];

    /** Setting that holds the message of each situation. */
    public const MESSAGE_ATTRIBUTES = [
        'email_correction' => 'emailCorrectionMessage',
        'email_invalid' => 'emailInvalidMessage',
        'email_disposable' => 'emailDisposableMessage',
        'email_noreply' => 'emailNoReplyMessage',
        'email_undeliverable' => 'emailUndeliverableMessage',
        'email_role' => 'emailRoleMessage',
        'network_high_risk' => 'networkHighRiskMessage',
        'network_blocklisted' => 'networkBlocklistedMessage',
        'network_unverified' => 'networkUnverifiedMessage',
        'generic' => 'blockedMessage',
    ];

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

    /**
     * Generic message shown to a visitor whose registration, form submission
     * or payment is blocked, when no more specific message applies. Sites
     * that saved their own text keep it.
     */
    public string $blockedMessage = self::DEFAULT_MESSAGES['generic'];

    /** Shown on the email field when the API suggests a correction. `{suggestion}` is replaced with the suggested address. */
    public string $emailCorrectionMessage = self::DEFAULT_MESSAGES['email_correction'];

    /** Shown on the email field when the address format is not valid. */
    public string $emailInvalidMessage = self::DEFAULT_MESSAGES['email_invalid'];

    /** Shown on the email field for a disposable address. */
    public string $emailDisposableMessage = self::DEFAULT_MESSAGES['email_disposable'];

    /** Shown on the email field for a no-reply address. */
    public string $emailNoReplyMessage = self::DEFAULT_MESSAGES['email_noreply'];

    /** Shown on the email field when the provider reports the address as undeliverable. */
    public string $emailUndeliverableMessage = self::DEFAULT_MESSAGES['email_undeliverable'];

    /** Shown on the email field for a shared role inbox, such as `info@`. */
    public string $emailRoleMessage = self::DEFAULT_MESSAGES['email_role'];

    /** Form-level message for Tor and open proxy connections (high and highest risk only). */
    public string $networkHighRiskMessage = self::DEFAULT_MESSAGES['network_high_risk'];

    /** Form-level message for a blocklisted IP address (high and highest risk only). */
    public string $networkBlocklistedMessage = self::DEFAULT_MESSAGES['network_blocklisted'];

    /** Form-level message for VPN and cloud provider connections (high and highest risk only). */
    public string $networkUnverifiedMessage = self::DEFAULT_MESSAGES['network_unverified'];

    /**
     * Help visitors fix email problems: stop a submission whose email address
     * has a suggested correction, an invalid format, or is disposable,
     * no-reply or undeliverable, and show the email message, even below the
     * risk level. Off by default.
     */
    public bool $helpFixEmail = false;

    /** With {@see $helpFixEmail}, also ask visitors to replace a role address such as `info@`. Off by default. */
    public bool $helpFixRoleAddress = false;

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
     * Opportify public key (starts with `pk_`) for the browser
     * script. Accepts an environment variable reference or an alias.
     * Null (an unset environment variable) means “not configured”.
     */
    public ?string $browserSignalsPublicKey = null;

    /**
     * In-flight email validation: the browser script checks email fields as
     * the visitor types. Works only while browser signals are on. Each check
     * uses Email Insights credits. `true`, `false` or an environment variable
     * reference such as `$OPPORTIFY_EMAIL_VALIDATION`.
     */
    public bool|string|null $emailValidationEnabled = false;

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
     * Whether in-flight email validation is on, with environment variables
     * resolved. Always false while browser signals are off, because the
     * browser script runs the validation.
     */
    public function isEmailValidationEnabled(): bool
    {
        return $this->isBrowserSignalsEnabled() && (App::parseBooleanEnv($this->emailValidationEnabled) ?? false);
    }

    /**
     * The message saved for a situation, before translation. An empty setting
     * falls back to the default text.
     */
    public function getMessage(Situation $situation): string
    {
        $value = trim((string) $this->{self::MESSAGE_ATTRIBUTES[$situation->value]});

        return $value !== '' ? $value : self::DEFAULT_MESSAGES[$situation->value];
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
        return preg_match('/^pk_[A-Za-z0-9_-]+$/', $key) === 1;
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
            $this->addError($attribute, Craft::t('opportify-fraud-protection', 'The public key must start with `pk_`.'));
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
            'blockedMessage' => Craft::t('opportify-fraud-protection', 'Generic message'),
            'emailCorrectionMessage' => Craft::t('opportify-fraud-protection', 'Suggested correction'),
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
            [['apiKey', 'riskThreshold', 'browserSignalsPublicKey', ...array_values(self::MESSAGE_ATTRIBUTES)], 'trim'],
            [['blockedMessage'], 'required'],
            [array_values(self::MESSAGE_ATTRIBUTES), 'string', 'max' => 500],
            [['riskThreshold'], 'in', 'range' => array_keys(RiskLevel::options())],
            [['timeout'], 'number', 'min' => 1, 'max' => 10],
            [['screenRegistrations', 'screenContactForm', 'screenFreeform', 'screenWheelForm', 'screenCommerceCheckouts', 'blockCommerceCheckouts', 'blockingEnabled', 'helpFixEmail', 'helpFixRoleAddress', 'logResults'], 'boolean'],
            [['browserSignalsPublicKey'], 'validateBrowserSignalsPublicKey', 'skipOnEmpty' => false],
        ]);
    }
}
