<?php

namespace opportify\fraudprotection\tests\Unit;

use craft\db\Connection;
use craft\db\Table;
use opportify\fraudprotection\integrations\commerce\OrderResults;
use opportify\fraudprotection\migrations\Install;
use opportify\fraudprotection\tests\Support\UsesFakeApp;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use yii\db\ColumnSchemaBuilder;
use yii\db\Schema;

final class MigrationTest extends TestCase
{
    use UsesFakeApp;

    /**
     * The install migration with a database that has the given tables. Schema
     * changes are recorded instead of run.
     */
    private function migration(bool $tableExists): Install&MockObject
    {
        $schema = $this->createMock(Schema::class);
        $schema->method('createColumnSchemaBuilder')->willReturnCallback(
            static fn (string $type, mixed $length = null): ColumnSchemaBuilder => new ColumnSchemaBuilder($type, $length),
        );

        $db = $this->createMock(Connection::class);
        $db->method('tableExists')->with(OrderResults::TABLE)->willReturn($tableExists);
        $db->method('getSchema')->willReturn($schema);

        $migration = $this->createPartialMock(Install::class, ['createTable', 'createIndex', 'addForeignKey', 'dropTableIfExists']);
        $migration->db = $db;

        return $migration;
    }

    public function test_creates_the_order_results_table(): void
    {
        $migration = $this->migration(tableExists: false);
        $migration->expects($this->once())->method('createTable')->with(
            OrderResults::TABLE,
            $this->callback(static function (array $columns): bool {
                $types = array_map(static fn (ColumnSchemaBuilder $column): string => (string) $column, $columns);

                return array_keys($columns) === ['id', 'orderId', 'outcome', 'score', 'level', 'factors', 'reason', 'dateCreated', 'dateUpdated', 'uid']
                    && $types['orderId'] === 'integer NOT NULL'
                    && $types['outcome'] === 'string(16) NOT NULL'
                    && $types['reason'] === 'string(100)';
            }),
        );
        $migration->expects($this->once())->method('createIndex')->with(null, OrderResults::TABLE, ['orderId'], true);
        $migration->expects($this->once())->method('addForeignKey')
            ->with(null, OrderResults::TABLE, ['orderId'], Table::ELEMENTS, ['id'], 'CASCADE');

        $this->assertTrue($migration->safeUp());
    }

    public function test_keeps_an_existing_table(): void
    {
        $migration = $this->migration(tableExists: true);
        $migration->expects($this->never())->method('createTable');

        $this->assertTrue($migration->safeUp());
    }

    public function test_uninstall_drops_the_table(): void
    {
        $migration = $this->migration(tableExists: true);
        $migration->expects($this->once())->method('dropTableIfExists')->with(OrderResults::TABLE);

        $this->assertTrue($migration->safeDown());
    }
}
