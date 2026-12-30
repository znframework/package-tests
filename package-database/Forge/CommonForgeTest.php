<?php namespace ZN\Database;

use DB;
use DBTool;
use DBForge;
use ZN\Test\InaccessibleMembers;

class CommonForgeTest extends DatabaseExtends
{
    use InaccessibleMembers;

    const table = 'commonforge';

    public function tearDown() : void
    {
        $this->forge()->dropTable(self::table);
        $this->forge()->dropTable(self::table . 'temp');
    }

    protected function forge()
    {
        return DBForge::new(self::sqlite);
    }

    protected function columns(string $table = self::table) : array
    {
        return DB::new(self::sqlite)->get($table)->columns();
    }

    public function testTableMethods()
    {
        $forge = $this->forge();

        $forge->commonforgeCreate(['id' => ['INTEGER'], 'name' => ['VARCHAR(10)']]);

        $this->assertSame(['id', 'name'], $this->columns());

        $forge->commonforgeAlter(['addColumn' => ['phone' => ['VARCHAR(20)']]]);

        $this->assertSame(['id', 'name', 'phone'], $this->columns());

        $forge->alterTable(self::table, ['renameColumn' => ['phone' => 'gsm']]);
        $forge->commonforgeRename(self::table . 'temp');

        $this->assertContains(self::table . 'temp', DBTool::new(self::sqlite)->listTables());

        DB::new(self::sqlite)->insert(self::table . 'temp', ['id' => 1]);

        $forge->renameTable(self::table . 'temp', self::table);
        $forge->commonforgeTruncate();

        $this->assertSame(0, DB::new(self::sqlite)->get(self::table)->totalRows());

        $forge->commonforgeDrop();

        $this->assertNotContains(self::table, DBTool::new(self::sqlite)->listTables());
    }

    public function testUndefinedMethod()
    {
        $this->expectException(\Exception::class);

        $this->forge()->commonforgeUnknown();
    }

    public function testTemporaryTable()
    {
        $forge = $this->forge();

        $this->assertTrue((bool) $forge->createTempTable(self::table . 'temp', ['id' => ['INTEGER']]));
        $this->assertStringStartsWith('CREATE TEMPORARY TABLE commonforgetemp(id INTEGER)', preg_replace('/\s+/', ' ', $forge->stringQuery()));

        # Temporary tables belong only to the connection.
        $this->assertNotContains(self::table . 'temp', DBTool::new(self::sqlite)->listTables());
    }

    public function testAutoIncrement()
    {
        $forge = $this->forge();
        $db    = DB::new(self::sqlite);

        $forge->createTable(self::table, ['id' => [$db->int(11), $db->primaryKey(), $db->autoIncrement()], 'name' => ['VARCHAR(10)']]);

        $db->insert(self::table, ['name' => 'first']);

        $forge->startAutoIncrement(self::table, 100);

        $db->insert(self::table, ['name' => 'second']);

        $this->assertGreaterThanOrEqual(100, DB::new(self::sqlite)->where('name', 'second')->get(self::table)->row()->id);

        # An existing column can not be changed in SQLite.
        $this->assertFalse($forge->addAutoIncrement(self::table, 'id', 5));
    }

    public function testAutoIncrementOfDrivers()
    {
        $queries = [];

        # The driver returns its own statement or uses the common process.
        foreach( ['custom', NULL] as $custom )
        {
            $forge = $this->withoutConstructor(get_class($this->recorder()), 
            [
                'forge' => new class($custom) extends DriverForge
                {
                    protected $custom;

                    public function __construct($custom){ $this->custom = $custom; }

                    public function addAutoIncrementExtras($table, $column, $start){ return $this->custom; }

                    protected function db(){ return new class
                    { 
                        public function autoIncrement(){ return 'AUTO_INCREMENT'; } 
                    }; }
                }
            ]);

            $this->assertTrue($forge->addAutoIncrement('a', 'id', 5));

            $queries[] = $forge->queries;
        }

        $this->assertSame(['custom'], $queries[0]);
        $this->assertSame('ALTER TABLE a AUTO_INCREMENT=5;', $queries[1][0]);
        $this->assertStringStartsWith('ALTER TABLE a MODIFY id', $queries[1][1]);
    }

    protected function recorder()
    {
        return new class(self::sqlite) extends \ZN\Database\DBForge
        {
            public $queries = [];

            # There is no connection to be closed.
            public function __destruct(){}

            protected function runExecQuery($query)
            {
                $this->queries[] = $query;

                return true;
            }
        };
    }

    public function testDropColumns()
    {
        $forge = $this->withoutConstructor(get_class($this->recorder()), ['forge' => new DriverForge, 'db' => new class
        { 
            public function error(){ return false; } 
        }]);

        $forge->dropColumn('a', ['first', 'second' => 'INTEGER']);

        $this->assertSame(['ALTER TABLE a DROP first;', 'ALTER TABLE a DROP second;'], $forge->queries);
    }

    public function testCommonSyntax()
    {
        $forge = new DriverForge;

        $this->assertSame('ENGINE=InnoDB', $forge->extras('ENGINE=InnoDB'));
        $this->assertSame('CREATE DATABASE a CHARSET utf8 COLLATE utf8_bin;', $forge->createDatabase('a', ['CHARSET utf8', 'COLLATE utf8_bin']));
        $this->assertNull($forge->addAutoIncrementExtras('a', 'id', 5));
        $this->assertNull($forge->alterTable('a', []));
        $this->assertStringEndsWith(' key;', $forge->dropPrimaryKey('a', 'key'));
        $this->assertStringEndsWith(' key;', $forge->dropForeignKey('a', 'key'));
        $this->assertStringStartsWith('ALTER TABLE a DROP ', $forge->dropForeignKey('a', 'key'));
    }
}
