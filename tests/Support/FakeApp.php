<?php

namespace opportify\fraudprotection\tests\Support;

use craft\errors\MissingComponentException;
use craft\helpers\Db;
use craft\helpers\Session;
use yii\base\Event;
use yii\base\InvalidConfigException;
use yii\log\Logger;

/**
 * A stand-in for the Craft application, so code that reads `Craft::$app` or
 * `Plugin::getInstance()` can be unit-tested without installing Craft or a
 * database. Each component is a test double that the test sets up; a
 * component that is not set behaves as if it were unavailable.
 *
 * Tests use it through {@see UsesFakeApp}.
 */
final class FakeApp
{
    public const CRAFT_VERSION = '5.0.0';

    /** @var array<class-string, object> Read by `Module::getInstance()`. */
    public array $loadedModules = [];

    /** Read by `Yii::t()`. */
    public string $language = 'en-US';

    /** Read by Yii's string validator. */
    public string $charset = 'UTF-8';

    public ?object $request = null;

    public ?object $session = null;

    public ?object $user = null;

    public ?object $sites = null;

    public ?object $view = null;

    public ?object $config = null;

    public ?object $db = null;

    public ?object $assetManager = null;

    public ?object $security = null;

    public ?object $plugins = null;

    public ?\yii\caching\CacheInterface $cache = null;

    private ?object $i18n = null;

    /** Messages logged with `Craft::info()` and `Craft::warning()` while installed. */
    public Logger $logger;

    public static function install(): self
    {
        if (! class_exists('Yii', false)) {
            require_once dirname(__DIR__, 2).'/vendor/yiisoft/yii2/Yii.php';
        }
        if (! class_exists('Craft', false)) {
            require_once dirname(__DIR__, 2).'/vendor/craftcms/cms/src/Craft.php';
        }

        $app = new self();
        $app->logger = new Logger();
        self::setApp($app);
        \Yii::setLogger($app->logger);
        Session::reset();
        Db::reset();

        return $app;
    }

    public static function uninstall(): void
    {
        self::setApp(null);
        \Yii::setLogger(null);
        Session::reset();
        Db::reset();
        Event::offAll();
    }

    /**
     * Messages logged at a level, e.g. `Logger::LEVEL_INFO`.
     *
     * @return list<string>
     */
    public function logged(int $level): array
    {
        $messages = [];
        foreach ($this->logger->messages as $message) {
            if ($message[1] === $level && is_string($message[0])) {
                $messages[] = $message[0];
            }
        }

        return $messages;
    }

    public function getRequest(): ?object
    {
        return $this->request;
    }

    public function getSession(): object
    {
        return $this->session ?? throw new MissingComponentException('No session in unit tests.');
    }

    public function getUser(): ?object
    {
        return $this->user;
    }

    public function getSites(): ?object
    {
        return $this->sites;
    }

    public function getView(): ?object
    {
        return $this->view;
    }

    public function getConfig(): ?object
    {
        return $this->config;
    }

    public function getDb(): object
    {
        return $this->db ?? throw new InvalidConfigException('No database in unit tests.');
    }

    public function getAssetManager(): ?object
    {
        return $this->assetManager;
    }

    public function getSecurity(): ?object
    {
        return $this->security;
    }

    public function getPlugins(): ?object
    {
        return $this->plugins;
    }

    public function getCache(): ?\yii\caching\CacheInterface
    {
        return $this->cache;
    }

    /**
     * The application is always initialized: callbacks run at once.
     */
    public function onInit(callable $callback): void
    {
        $callback();
    }

    public function getVersion(): string
    {
        return self::CRAFT_VERSION;
    }

    /**
     * Translations and validation messages return the source message with
     * its parameters filled in.
     */
    public function getI18n(): object
    {
        return $this->i18n ??= new class () {
            /** @var array<string, mixed> Message sources, as registered by plugins. */
            public array $translations = [];

            /**
             * @param  array<string, mixed>  $params
             */
            public function translate(string $category, string $message, array $params, string $language): string
            {
                return $this->format($message, $params, $language);
            }

            /**
             * @param  array<string, mixed>  $params
             */
            public function format(string $message, array $params, string $language): string
            {
                $placeholders = [];
                foreach ($params as $name => $value) {
                    $placeholders['{'.$name.'}'] = (string) $value;
                }

                return strtr($message, $placeholders);
            }
        };
    }

    private static function setApp(?self $app): void
    {
        // Craft's PHPStan stubs type Craft::$app as a real application.
        (new \ReflectionProperty(\Yii::class, 'app'))->setValue(null, $app);
    }
}
