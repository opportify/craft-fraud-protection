<?php

namespace opportify\fraudprotection\web;

use Craft;
use craft\events\TemplateEvent;
use craft\web\Request;
use craft\web\View;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\Plugin;
use yii\base\Event;

/**
 * Loads the Opportify Fraud Protection browser script on front-end pages when
 * browser signals are turned on.
 *
 * Submit interception is always disabled (`data-opty-intercept="disabled"`),
 * so the script never takes over a form's submission. It only collects
 * signals and adds the hidden `opportifyToken` and `opportifyFormUUID` inputs
 * that {@see \opportify\fraudprotection\services\Screening::createRequest()}
 * forwards to the API.
 *
 * With in-flight email validation on, the `data-opty-email-validation`
 * attribute is added too: the script then checks email fields as the visitor
 * types and shows a hint, such as a suggested correction. A form opts out
 * with `data-opty-email-validation="off"`.
 *
 * The script URL comes from the CDN manifest, see {@see ScriptUrl}.
 *
 * @see https://www.opportify.ai/docs/fraud-protection/js-script/overview
 */
final class BrowserSignals
{
    /**
     * Pinned script, used when the CDN manifest cannot be read.
     *
     * @deprecated in 1.1.0. Use {@see ScriptUrl::FALLBACK_URL}; the plugin loads the URL from {@see scriptUrl()}.
     */
    public const SCRIPT_URL = ScriptUrl::FALLBACK_URL;

    /**
     * Listens for front-end page renders. Console, control panel and preview
     * requests are left alone.
     */
    public static function register(): void
    {
        $request = Craft::$app->getRequest();
        if (! $request instanceof Request || $request->getIsConsoleRequest() || ! $request->getIsSiteRequest()
            || $request->getIsPreview()) {
            return;
        }

        Event::on(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE, [self::class, 'handleBeforeRenderPageTemplate']);
    }

    public static function handleBeforeRenderPageTemplate(TemplateEvent $event): void
    {
        if ($event->templateMode !== View::TEMPLATE_MODE_SITE) {
            return;
        }

        $options = self::scriptOptions(Plugin::getInstance()->getSettings());
        if ($options === null) {
            return;
        }

        Craft::$app->getView()->registerJsFile(self::scriptUrl(), $options, 'opportify-fraud-protection');
    }

    /**
     * The script URL from the CDN manifest (cached), or the pinned fallback.
     */
    public static function scriptUrl(): string
    {
        $cache = Craft::$app->getCache();
        if ($cache === null) {
            return ScriptUrl::FALLBACK_URL;
        }

        $resolver = new ScriptUrl($cache, static function (): string {
            $response = Craft::createGuzzleClient()->get(ScriptUrl::MANIFEST_URL, [
                'timeout' => ScriptUrl::TIMEOUT,
                'connect_timeout' => ScriptUrl::TIMEOUT,
                'headers' => ['Accept' => 'application/json'],
                'http_errors' => true,
            ]);

            return (string) $response->getBody();
        });

        return $resolver->resolve();
    }

    /**
     * The `<script>` tag options, or null when browser signals are off or the
     * public key is missing or invalid.
     *
     * @return array<string, mixed>|null
     */
    public static function scriptOptions(Settings $settings): ?array
    {
        if (! $settings->isBrowserSignalsEnabled()) {
            return null;
        }

        $key = $settings->getBrowserSignalsPublicKey();
        if (! Settings::isValidPublicKey($key)) {
            return null;
        }

        $options = [
            'position' => View::POS_HEAD,
            'data-opportify-key' => $key,
            'data-opty-intercept' => 'disabled',
            'async' => true,
        ];

        if ($settings->isEmailValidationEnabled()) {
            // A bare attribute turns validation on for every form with an email field.
            $options['data-opty-email-validation'] = true;
        }

        return $options;
    }
}
