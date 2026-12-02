<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\commerce\elements\Order;
use craft\commerce\services\Payments;
use craft\contactform\Mailer;
use craft\elements\User;
use craft\log\MonologTarget;
use craft\services\Plugins;
use craft\web\Request;
use craft\web\View;
use opportify\fraudprotection\integrations\formie\OpportifyCaptcha;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\screening\RiskLevel;
use opportify\fraudprotection\services\Screening;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use verbb\formie\events\RegisterIntegrationsEvent;
use verbb\formie\services\Integrations;
use wheelform\controllers\MessageController;
use yii\base\Event;
use yii\log\Dispatcher;

final class PluginTest extends TestCase
{
    use UsesFakeApp {
        setUp as installApp;
        tearDown as uninstallApp;
    }

    protected function setUp(): void
    {
        $this->installApp();
        // Log to stdout and stderr instead of storage/logs, which needs a Craft install.
        putenv('CRAFT_STREAM_LOG=1');
        new Dispatcher();

        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(false);
        $request->method('getIsSiteRequest')->willReturn(false);
        $request->method('getIsCpRequest')->willReturn(false);
        $this->app->request = $request;
    }

    protected function tearDown(): void
    {
        putenv('CRAFT_STREAM_LOG');
        $this->uninstallApp();
    }

    /**
     * Boots the plugin with these other plugins enabled.
     *
     * @param  list<string>  $enabledPlugins
     */
    private function boot(array $enabledPlugins): Plugin
    {
        $plugins = $this->createMock(Plugins::class);
        $plugins->method('isPluginEnabled')->willReturnCallback(static fn (string $handle): bool => in_array($handle, $enabledPlugins, true));
        $this->app->plugins = $plugins;

        return new Plugin(Plugin::HANDLE, null, Plugin::config());
    }

    public function test_boots_with_its_screening_service_and_settings(): void
    {
        $plugin = $this->boot([]);

        $this->assertSame($plugin, Plugin::getInstance());
        $this->assertInstanceOf(Screening::class, $plugin->getScreening());
        $this->assertSame($plugin->getScreening(), $plugin->getScreening());
        $this->assertInstanceOf(Settings::class, $plugin->getSettings());
    }

    public function test_writes_screening_results_to_its_own_log_without_context(): void
    {
        $this->boot([]);

        $dispatcher = \Craft::getLogger()->dispatcher;
        $this->assertInstanceOf(Dispatcher::class, $dispatcher);
        $target = $dispatcher->targets[Plugin::HANDLE] ?? null;
        $this->assertInstanceOf(MonologTarget::class, $target);
        $this->assertSame([Screening::LOG_CATEGORY], $target->categories);
        $this->assertFalse($target->logContext);
    }

    public function test_always_screens_registrations(): void
    {
        $this->boot([]);

        $this->assertTrue(Event::hasHandlers(User::class, User::EVENT_BEFORE_VALIDATE));
        $this->assertFalse(Event::hasHandlers(Mailer::class, Mailer::EVENT_BEFORE_SEND));
        $this->assertFalse(Event::hasHandlers(Integrations::class, Integrations::EVENT_REGISTER_INTEGRATIONS));
        $this->assertFalse(Event::hasHandlers(Form::class, Form::EVENT_AFTER_VALIDATE));
        $this->assertFalse(Event::hasHandlers(MessageController::class, MessageController::EVENT_AFTER_VALIDATE));
        $this->assertFalse(Event::hasHandlers(Payments::class, Payments::EVENT_BEFORE_PROCESS_PAYMENT));
    }

    public function test_hooks_into_each_enabled_plugin(): void
    {
        $this->app->view = $this->createMock(View::class);

        $this->boot(['contact-form', 'formie', 'freeform', 'wheelform', 'commerce']);

        $this->assertTrue(Event::hasHandlers(Mailer::class, Mailer::EVENT_BEFORE_SEND));
        $this->assertTrue(Event::hasHandlers(Form::class, Form::EVENT_AFTER_VALIDATE));
        $this->assertTrue(Event::hasHandlers(MessageController::class, MessageController::EVENT_AFTER_VALIDATE));
        $this->assertTrue(Event::hasHandlers(Payments::class, Payments::EVENT_BEFORE_PROCESS_PAYMENT));
        $this->assertTrue(Event::hasHandlers(Order::class, Order::EVENT_BEFORE_COMPLETE_ORDER));

        $event = new RegisterIntegrationsEvent();
        Event::trigger(Integrations::class, Integrations::EVENT_REGISTER_INTEGRATIONS, $event);
        $this->assertIsArray($event->captchas);
        $this->assertContains(OpportifyCaptcha::class, $event->captchas);
    }

    public function test_settings_page_lists_the_installed_plugins(): void
    {
        $plugin = $this->boot(['formie', 'commerce']);
        $view = $this->createMock(View::class);
        $view->expects($this->once())->method('renderTemplate')
            ->with('opportify-fraud-protection/_settings', $this->callback(
                static fn (array $variables): bool => $variables['settings'] instanceof Settings
                    && $variables['riskLevels'] === RiskLevel::options()
                    && $variables['formieInstalled'] === true
                    && $variables['commerceInstalled'] === true
                    && $variables['contactFormInstalled'] === false
                    && $variables['freeformInstalled'] === false
                    && $variables['wheelFormInstalled'] === false,
            ))
            ->willReturn('<form>settings</form>');
        $this->app->view = $view;

        // Craft calls this protected hook when it builds the plugin's settings page.
        $this->assertSame('<form>settings</form>', (new \ReflectionMethod($plugin, 'settingsHtml'))->invoke($plugin));
    }
}
