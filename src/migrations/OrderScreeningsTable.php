<?php

namespace opportify\fraudprotection\migrations;

use craft\db\Migration;
use craft\db\Table;
use opportify\fraudprotection\integrations\commerce\OrderResults;

/**
 * The table that stores the latest Fraud Protection result of each Commerce
 * order. It references the order's element, so it needs no Commerce tables
 * and rows are removed with their order.
 */
final class OrderScreeningsTable
{
    public static function create(Migration $migration): void
    {
        if ($migration->db->tableExists(OrderResults::TABLE)) {
            return;
        }

        $migration->createTable(OrderResults::TABLE, [
            'id' => $migration->primaryKey(),
            'orderId' => $migration->integer()->notNull(),
            'outcome' => $migration->string(16)->notNull(),
            'score' => $migration->smallInteger(),
            'level' => $migration->string(16),
            'factors' => $migration->text(),
            'reason' => $migration->string(100),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ]);

        $migration->createIndex(null, OrderResults::TABLE, ['orderId'], true);
        $migration->addForeignKey(null, OrderResults::TABLE, ['orderId'], Table::ELEMENTS, ['id'], 'CASCADE');
    }

    public static function drop(Migration $migration): void
    {
        $migration->dropTableIfExists(OrderResults::TABLE);
    }
}
