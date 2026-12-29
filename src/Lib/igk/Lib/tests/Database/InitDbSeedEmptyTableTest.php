<?php
// @author: C.A.D. BONDJE DOUE
// @file: InitDbSeedEmptyTableTest.php
// @desc: initdb must seed the schema entries of a table that already exists but is still empty
namespace IGK\Tests\Database;

use IGK\Controllers\BaseController;
use IGK\Helper\Database;
use IGK\Tests\BaseTestCase;

/**
 * test entries seeding in Database::CreateTableBase
 * @package IGK\Tests\Database
 */
class InitDbSeedEmptyTableTest extends BaseTestCase
{
    const TABLE = 'tbseed_levels';

    private function _init(DummySeedAdapter $adapter, $entries): DummySeedAdapter
    {
        $definition = (object)[
            'columnInfo' => [],
            'description' => null,
            'prefix' => 'lvl_',
            'foreignConstraint' => null,
        ];
        Database::CreateTableBase(
            new DummySeedController(),
            [self::TABLE => $definition],
            [self::TABLE => $entries],
            $adapter
        );
        return $adapter;
    }
    private function _entries(): array
    {
        return [['id' => 1, 'code' => 'A1'], ['id' => 2, 'code' => 'A2']];
    }
    public function test_existing_empty_table_is_seeded()
    {
        $ad = $this->_init(new DummySeedAdapter(true, 0), $this->_entries());
        $this->assertSame([self::TABLE => $this->_entries()], $ad->pushed);
    }
    public function test_existing_filled_table_is_untouched()
    {
        $ad = $this->_init(new DummySeedAdapter(true, 3), $this->_entries());
        $this->assertSame([], $ad->pushed);
    }
    public function test_unknown_count_is_not_seeded()
    {
        $ad = $this->_init(new DummySeedAdapter(true, null), $this->_entries());
        $this->assertSame([], $ad->pushed, 'the default adapter returns 0 instead of a query result');
    }
    public function test_count_uses_unqualified_table_name()
    {
        $ad = new DummySeedAdapter(true, 0);
        $ad->database = 'my.db';
        $this->_init($ad, $this->_entries());
        $this->assertSame(self::TABLE, $ad->counted, 'selectCount escapes the name itself');
        $this->assertSame(['`my.db`.`' . self::TABLE . '`'], array_keys($ad->pushed));
    }
    public function test_empty_table_without_entries_is_untouched()
    {
        $ad = $this->_init(new DummySeedAdapter(true, 0), null);
        $this->assertSame([], $ad->pushed);
    }
    public function test_missing_table_is_not_seeded_when_creation_failed()
    {
        $ad = $this->_init(new DummySeedAdapter(false, 0), $this->_entries());
        $this->assertSame([], $ad->pushed);
    }
}

/**
 * dummy controller
 * @package IGK\Tests\Database
 */
class DummySeedController extends BaseController
{
}

/**
 * adapter whose createTable() always fails, as MySQL does for an existing table
 * @package IGK\Tests\Database
 */
class DummySeedAdapter
{
    var $pushed = [];
    var $DbName = null;
    var $database = null;
    var $counted = null;
    private $m_exists;
    private $m_count;

    public function __construct(bool $exists, ?int $count)
    {
        $this->m_exists = $exists;
        $this->m_count = $count;
    }
    public function getIsConnect()
    {
        return true;
    }
    public function getDbName()
    {
        return $this->database;
    }
    public function escape_table_name(string $v): string
    {
        return '`' . $v . '`';
    }
    public function beginInitDb($ctrl = null)
    {
    }
    public function endInitDb(array $tb, ?array $prefixes = null)
    {
    }
    public function createTable()
    {
        return false;
    }
    public function tableExists(string $table, bool $throwex = true): bool
    {
        return $this->m_exists;
    }
    public function selectCount(string $table, $where = null, $options = null)
    {
        $this->counted = $table;
        if (is_null($this->m_count)) {
            return 0;
        }
        return new class($this->m_count) {
            private $m_count;
            public function __construct(int $count)
            {
                $this->m_count = $count;
            }
            public function getRowAtIndex($index)
            {
                return (object)['count' => (string)$this->m_count];
            }
        };
    }
    public function pushEntries(string $table, $entries, $tableInfo)
    {
        $this->pushed[$table] = $entries;
    }
}
