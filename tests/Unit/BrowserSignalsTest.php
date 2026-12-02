<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\events\TemplateEvent;
use craft\web\Request;
use craft\web\View;
use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use opportify\fraudprotection\web\BrowserSignals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use yii\base\Event;

final class BrowserSignalsTest extends TestCase
{
    use UsesFakeApp;

    private function request(bool $isSiteRequest = true, bool $isPreview = false): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(false);
        $request->method('getIsSiteRequest')->willReturn($isSiteRequest);
        $request->method('getIsPreview')->willReturn($isPreview);
        $this->app->request = $request;
    }

    private static function enabledSettings(): Settings
    {
        $settings = new Settings();
        $settings->browserSignalsEnabled = true;
        $settings->browserSignalsPublicKey = 'pk_test_abc123';

        return $settings;
    }

    public function test_listens_for_front_end_page_renders(): void
    {
        $this->request();

        BrowserSignals::register();

        $this->assertTrue(Event::hasHandlers(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE));
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function notFrontEndPages(): iterable
    {
        yield 'control panel' => [false, false];
        yield 'preview' => [true, true];
    }

    #[DataProvider('notFrontEndPages')]
    public function test_leaves_other_requests_alone(bool $isSiteRequest, bool $isPreview): void
    {
        $this->request($isSiteRequest, $isPreview);

        BrowserSignals::register();

        $this->assertFalse(Event::hasHandlers(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE));
    }

    public function test_leaves_console_requests_alone(): void
    {
        $this->app->request = $this->createMock(\craft\console\Request::class);

        BrowserSignals::register();

        $this->assertFalse(Event::hasHandlers(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE));
    }

    public function test_adds_the_script_to_site_templates(): void
    {
        $this->installPlugin(self::enabledSettings());
        $view = $this->createMock(View::class);
        $view->expects($this->once())->method('registerJsFile')->with(
            BrowserSignals::SCRIPT_URL,
            [
                'position' => View::POS_HEAD,
                'data-opportify-key' => 'pk_test_abc123',
                'data-opty-intercept' => 'disabled',
                'async' => true,
            ],
            'opportify-fraud-protection',
        );
        $this->app->view = $view;

        BrowserSignals::handleBeforeRenderPageTemplate(new TemplateEvent(['templateMode' => View::TEMPLATE_MODE_SITE]));
    }

    public function test_does_not_add_the_script_when_turned_off(): void
    {
        $this->installPlugin(new Settings());
        $view = $this->createMock(View::class);
        $view->expects($this->never())->method('registerJsFile');
        $this->app->view = $view;

        BrowserSignals::handleBeforeRenderPageTemplate(new TemplateEvent(['templateMode' => View::TEMPLATE_MODE_SITE]));
    }

    public function test_does_not_add_the_script_to_control_panel_templates(): void
    {
        $this->installPlugin(self::enabledSettings());
        $view = $this->createMock(View::class);
        $view->expects($this->never())->method('registerJsFile');
        $this->app->view = $view;

        BrowserSignals::handleBeforeRenderPageTemplate(new TemplateEvent(['templateMode' => View::TEMPLATE_MODE_CP]));
    }

    public function test_adds_the_email_validation_attribute_and_the_cached_script_url(): void
    {
        $settings = self::enabledSettings();
        $settings->emailValidationEnabled = true;
        $this->installPlugin($settings);
        $cache = new \yii\caching\ArrayCache();
        $cache->set(\opportify\fraudprotection\web\ScriptUrl::CACHE_KEY, 'https://cdn.opportify.ai/f/v1.7.0.min.js');
        $this->app->cache = $cache;
        $view = $this->createMock(View::class);
        $view->expects($this->once())->method('registerJsFile')->with(
            'https://cdn.opportify.ai/f/v1.7.0.min.js',
            [
                'position' => View::POS_HEAD,
                'data-opportify-key' => 'pk_test_abc123',
                'data-opty-intercept' => 'disabled',
                'async' => true,
                'data-opty-email-validation' => true,
            ],
            'opportify-fraud-protection',
        );
        $this->app->view = $view;

        BrowserSignals::handleBeforeRenderPageTemplate(new TemplateEvent(['templateMode' => View::TEMPLATE_MODE_SITE]));
    }

    public function test_script_url_falls_back_without_a_cache(): void
    {
        $this->assertSame(\opportify\fraudprotection\web\ScriptUrl::FALLBACK_URL, BrowserSignals::scriptUrl());
    }
}
