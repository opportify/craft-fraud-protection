<?php

namespace opportify\fraudprotection\tests\Support;

/**
 * Loads the Yii base class that Craft models and components extend. No Craft
 * application is started.
 */
trait LoadsYii
{
    public static function setUpBeforeClass(): void
    {
        if (! class_exists('Yii', false)) {
            require_once dirname(__DIR__, 2).'/vendor/yiisoft/yii2/Yii.php';
        }
    }
}
