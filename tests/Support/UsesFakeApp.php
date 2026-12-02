<?php

namespace opportify\fraudprotection\tests\Support;

use opportify\fraudprotection\models\Settings;
use opportify\fraudprotection\Plugin;
use opportify\fraudprotection\services\Screening;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Installs a {@see FakeApp} for each test and removes it afterwards.
 */
trait UsesFakeApp
{
    protected FakeApp $app;

    protected function setUp(): void
    {
        $this->app = FakeApp::install();
    }

    protected function tearDown(): void
    {
        FakeApp::uninstall();
    }

    /**
     * Makes `Plugin::getInstance()` return a plugin with these settings and
     * screening service.
     */
    protected function installPlugin(Settings $settings, ?Screening $screening = null): Plugin&MockObject
    {
        $plugin = $this->createMock(Plugin::class);
        $plugin->method('getSettings')->willReturn($settings);
        $plugin->method('getScreening')->willReturn($screening ?? new Screening());
        $plugin->method('getVersion')->willReturn('1.0.0');

        $this->app->loadedModules[Plugin::class] = $plugin;

        return $plugin;
    }
}
