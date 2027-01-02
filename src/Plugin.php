<?php

namespace opportify\fraudprotection;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\log\MonologTarget;
use opportify\fraudprotection\integrations\commerce\Checkout as CommerceCheckout;
use opportify\fraudprotection\integrations\ContactForm;
use opportify\fraudprotection\integrations\formie\OpportifyCaptcha;
use opportify\fraudprotection\integrations\Freeform;
use opportify\fraudprotection\integrations\UserRegistration;
use opportify\fraudprotection\integrations\WheelForm;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\services\Screening;
use opportify\fraudprotection\web\BrowserSignals;
use Psr\Log\LogLevel;
use yii\base\Event;

/**
 * Opportify Fraud Protection for Craft CMS.
 *
 * @method static Plugin getInstance()
 * @method Settings getSettings()
 *
 * @property-read Screening $screening
 */
class Plugin extends BasePlugin
{
    public const HANDLE = 'opportify-fraud-protection';

    public string $schemaVersion = '1.0.0';

    public bool $hasCpSettings = true;

    /**
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        return [
            'components' => [
                'screening' => Screening::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        $this->registerLogTarget();

        Craft::$app->onInit(function () {
            $this->registerIntegrations();
        });
    }

    public function getScreening(): Screening
    {
        /** @var Screening $screening */
        $screening = $this->get('screening');

        return $screening;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('opportify-fraud-protection/_settings', [
            'settings' => $this->getSettings(),
            'riskLevels' => RiskLevel::options(),
            'contactFormInstalled' => Craft::$app->getPlugins()->isPluginEnabled('contact-form'),
            'formieInstalled' => Craft::$app->getPlugins()->isPluginEnabled('formie'),
            'freeformInstalled' => Craft::$app->getPlugins()->isPluginEnabled(Freeform::PLUGIN_HANDLE),
            'wheelFormInstalled' => Craft::$app->getPlugins()->isPluginEnabled(WheelForm::PLUGIN_HANDLE),
            'commerceInstalled' => Craft::$app->getPlugins()->isPluginEnabled(CommerceCheckout::PLUGIN_HANDLE),
        ]);
    }

    private function registerIntegrations(): void
    {
        UserRegistration::register();
        BrowserSignals::register();

        $plugins = Craft::$app->getPlugins();
        $isPluginEnabled = static fn (string $handle): bool => $plugins->isPluginEnabled($handle);

        if ($plugins->isPluginEnabled('contact-form') && class_exists(\craft\contactform\Mailer::class)) {
            ContactForm::register();
        }

        if ($plugins->isPluginEnabled('formie') && class_exists(\verbb\formie\services\Integrations::class)) {
            Event::on(
                \verbb\formie\services\Integrations::class,
                \verbb\formie\services\Integrations::EVENT_REGISTER_INTEGRATIONS,
                static function (\verbb\formie\events\RegisterIntegrationsEvent $event): void {
                    $event->captchas[] = OpportifyCaptcha::class;
                },
            );
            OpportifyCaptcha::registerValidation();
        }

        // Each integration references its plugin's classes only when that plugin is enabled.
        if (Freeform::isAvailable($isPluginEnabled)) {
            Freeform::register();
        }

        if (WheelForm::isAvailable($isPluginEnabled)) {
            WheelForm::register();
        }

        if (CommerceCheckout::isAvailable($isPluginEnabled)) {
            CommerceCheckout::register();
        }
    }

    /**
     * Writes screening results to storage/logs/opportify-fraud-protection-*.log.
     * Log messages never contain personal data, and request context is not logged.
     */
    private function registerLogTarget(): void
    {
        $dispatcher = Craft::getLogger()->dispatcher;

        // Yii types the dispatcher as nullable: without one there is nowhere to log.
        if ($dispatcher === null) {
            return;
        }

        $dispatcher->targets[self::HANDLE] = new MonologTarget([
            'name' => self::HANDLE,
            'categories' => [Screening::LOG_CATEGORY],
            'level' => LogLevel::INFO,
            'logContext' => false,
            'allowLineBreaks' => false,
        ]);
    }
}
