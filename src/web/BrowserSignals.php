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
 * @see https://www.opportify.ai/docs/fraud-protection/js-script/overview
 */
final class BrowserSignals
{
    /** Pinned script version. */
    public const SCRIPT_URL = 'https://cdn.opportify.ai/f/v1.3.8.min.js';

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

        Craft::$app->getView()->registerJsFile(self::SCRIPT_URL, $options, 'opportify-fraud-protection');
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

        return [
            'position' => View::POS_HEAD,
            'data-opportify-key' => $key,
            'data-opty-intercept' => 'disabled',
            'async' => true,
        ];
    }
}
