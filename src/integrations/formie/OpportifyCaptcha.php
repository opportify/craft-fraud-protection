<?php

namespace opportify\fraudprotection\integrations\formie;

use Craft;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\SubmissionType;
use verbb\formie\base\Captcha;
use verbb\formie\elements\Submission;

/**
 * Formie captcha integration that screens submissions with Fraud Protection.
 *
 * It renders nothing in the browser: it reads the submitted email, name,
 * phone, address and message fields and scores them on the server. When
 * blocking is on and the result meets the configured level, Formie treats the
 * submission as spam. API errors let the submission through.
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
        $screening = Plugin::getInstance()->getScreening();

        $request = $screening->createRequest(SubmissionType::ContactForm);
        SubmissionMapper::fill($request, $submission);

        $decision = $screening->screen($request, 'formie');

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
}
