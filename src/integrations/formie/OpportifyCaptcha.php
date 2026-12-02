<?php

namespace opportify\fraudprotection\integrations\formie;

use Craft;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\Decision;
use opportify\fraudprotection\screening\SubmissionType;
use opportify\fraudprotection\services\Screening;
use verbb\formie\base\Captcha;
use verbb\formie\base\Field;
use verbb\formie\elements\Submission;
use verbb\formie\Formie;
use WeakMap;
use yii\base\Event;

/**
 * Formie captcha integration that screens submissions with Fraud Protection.
 *
 * It renders nothing in the browser: it reads the submitted email, name,
 * phone, address and message fields and scores them on the server. API
 * errors let the submission through.
 *
 * The check runs when Formie validates the final submission. When the
 * message for a blocked submission is about the email address (for example a
 * suggested correction or a disposable address), it is added as an error on
 * the Email field, so the visitor can fix the address and submit again. Any
 * other blocked submission is treated as spam, and Formie's spam settings
 * decide what the visitor sees.
 *
 * The API key and blocking settings live in the plugin's own settings, so this
 * integration has none of its own. Enable it under Formie → Settings →
 * Captchas, then per form under the form's Spam settings.
 *
 * @see https://verbb.io/craft-plugins/formie/docs/developers/custom-integration/captcha-integration
 */
class OpportifyCaptcha extends Captcha
{
    public ?string $handle = 'opportifyFraudProtection';

    /** @var WeakMap<Submission, Decision>|null Decisions per submission, so validation and the captcha call the API once. */
    private static ?WeakMap $decisions = null;

    /**
     * Listens for Formie submission validation, to show email messages on
     * the Email field.
     */
    public static function registerValidation(): void
    {
        Event::on(Submission::class, Submission::EVENT_AFTER_VALIDATE, [self::class, 'handleAfterValidate']);
    }

    public static function handleAfterValidate(Event $event): void
    {
        $submission = $event->sender;
        if (! $submission instanceof Submission || $submission->hasErrors() || $submission->isSpam
            || $submission->validateCurrentPageOnly === true) {
            return;
        }

        $screening = Plugin::getInstance()->getScreening();
        if (! $screening->isVisitorRequest() || ! self::isEnabledFor($submission)) {
            return;
        }

        $decision = self::decide($screening, $submission);
        if (! $decision->isBlocked() || ! $screening->isEmailMessage($decision)) {
            return;
        }

        $field = self::emailField($submission);
        $submission->addError($field !== null ? self::errorAttribute($field) : 'form', $screening->getMessage($decision));
    }

    public static function displayName(): string
    {
        return 'Opportify Fraud Protection';
    }

    public function getName(): string
    {
        return static::displayName();
    }

    public function getDescription(): string
    {
        return Craft::t('opportify-fraud-protection', 'Checks submissions for fraud with [Opportify Fraud Protection](https://www.opportify.ai) and gives each one a risk score. Configure the API key and blocking in the plugin settings.');
    }

    public function getIconUrl(): string
    {
        return (string) Craft::$app->getAssetManager()->getPublishedUrl('@opportify/fraudprotection/icon.svg', true);
    }

    /**
     * Formie 4 builds icon paths from the handle; an empty path makes it use
     * {@see getIconUrl()}.
     */
    public function getCpIconPath(): string
    {
        return '';
    }

    public function getSettingsHtml(): ?string
    {
        $url = UrlHelper::cpUrl('settings/plugins/'.Plugin::HANDLE);

        return Html::tag('p', Craft::t(
            'opportify-fraud-protection',
            'The API key, risk level and blocking mode are set in the <a href="{url}">Opportify Fraud Protection plugin settings</a>.',
            ['url' => Html::encode($url)],
        ));
    }

    public function hasValidSettings(): bool
    {
        return Plugin::getInstance()->getSettings()->getApiKey() !== '';
    }

    public function validateSubmission(Submission $submission): bool
    {
        $decision = self::decide(Plugin::getInstance()->getScreening(), $submission);

        if ($decision->isBlocked()) {
            $this->spamReason = sprintf(
                'Opportify Fraud Protection: risk level %s (score %d).',
                $decision->result->level->value ?? 'unknown',
                $decision->result->score ?? 0,
            );

            return false;
        }

        return true;
    }

    /**
     * Screens a submission, once per submission.
     */
    private static function decide(Screening $screening, Submission $submission): Decision
    {
        self::$decisions ??= new WeakMap();
        if (! isset(self::$decisions[$submission])) {
            $request = $screening->createRequest(SubmissionType::ContactForm);
            SubmissionMapper::fill($request, $submission);
            self::$decisions[$submission] = $screening->screen($request, 'formie');
        }

        return self::$decisions[$submission];
    }

    /**
     * Whether this captcha is turned on for the submission's form.
     */
    private static function isEnabledFor(Submission $submission): bool
    {
        $form = $submission->getForm();
        if ($form === null || Formie::$plugin === null) {
            return false;
        }

        foreach (Formie::$plugin->getIntegrations()->getAllEnabledCaptchasForForm($form) as $captcha) {
            if ($captcha instanceof self) {
                return true;
            }
        }

        return false;
    }

    /**
     * The Email field whose value is screened, see {@see SubmissionMapper}.
     */
    private static function emailField(Submission $submission): ?Field
    {
        foreach ($submission->getFields() as $field) {
            $handle = (string) ($field->handle ?? '');
            if ($handle !== '' && (new \ReflectionClass($field))->getShortName() === 'Email'
                && trim((string) $submission->getFieldValue($handle)) !== '') {
                return $field instanceof Field ? $field : null;
            }
        }

        return null;
    }

    /**
     * The error attribute Formie shows on a top-level field (Craft's
     * `field:handle` syntax).
     */
    private static function errorAttribute(Field $field): string
    {
        return 'field:'.$field->handle;
    }
}
