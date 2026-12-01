<?php

namespace opportify\fraudprotection\migrations;

use craft\db\Migration;

/**
 * Creates the plugin's tables when it is installed.
 */
class Install extends Migration
{
    public function safeUp(): bool
    {
        OrderScreeningsTable::create($this);

        return true;
    }

    public function safeDown(): bool
    {
        OrderScreeningsTable::drop($this);

        return true;
    }
}
