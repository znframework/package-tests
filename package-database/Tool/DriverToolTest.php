<?php namespace ZN\Database;

use DB;
use DBTool;
use DBForge;
use ZN\Test\InaccessibleMembers;

class DriverToolTest extends DatabaseExtends
{
    use InaccessibleMembers;

    public function testODBC()
    {
        $tool = $this->withoutConstructor(ODBC\DBTool::class, ['differentConnection' => new class
        {
            public function nativeTableNames(){ return ['a', 'b']; }
        }]);

        $this->assertSame([self::sqlite['database']], $tool->listDatabases());
        $this->assertSame(['a', 'b'], $tool->listTables());
        $this->assertUnsupported($tool);
    }

    public function testOracle()
    {
        $connection = new class
        {
            public $query;

            public function query($query){ $this->query = $query; return $this; }

            public function result(){ return [(object) ['NAME' => 'a'], (object) ['NAME' => 'b']]; }
        };

        $tool = $this->withoutConstructor(Oracle\DBTool::class, ['differentConnection' => $connection]);

        $this->assertSame(['a', 'b'], $tool->listDatabases());
        $this->assertStringContainsString('all_users', $connection->query);
        $this->assertSame(['a', 'b'], $tool->listTables());
        $this->assertStringContainsString('user_tables', $connection->query);
        $this->assertUnsupported($tool);
    }

    protected function assertUnsupported($tool)
    {
        $this->assertFalse($tool->statusTables('a'));
        $this->assertFalse($tool->optimizeTables('a'));
        $this->assertFalse($tool->repairTables('a'));
        $this->assertFalse($tool->backup('a', 'file', 'path'));
    }

    public function testMySQLi()
    {
        try
        {
            $forge = DBForge::new(self::mysqli);
            $db    = DB::new(self::mysqli);
            $tool  = DBTool::new(self::mysqli);
        }
        catch( Exception\ConnectionErrorException $e )
        {
            $this->markTestSkipped($e->getMessage());
        }

        $forge->dropTable('tooltest');
        $forge->createTable('tooltest', ['id' => 'INT(11)', 'name' => 'VARCHAR(255)', 'note' => 'VARCHAR(255)']);

        $db->insert('tooltest', ['id' => 1, 'name' => 'a "quoted" name', 'note' => NULL]);
        $db->insert('tooltest', ['id' => 2, 'name' => 'second']);

        $path = self::default . 'package-database/resources/backup';

        $this->assertContains('tooltest', $tool->listTables());
        $this->assertContains('test', $tool->listDatabases());
        $this->assertSame('tooltest', $tool->statusTables('tooltest')->Name);
        $this->assertSame('tooltest', $tool->statusTables(['tooltest'])->tooltest->Name);
        $this->assertIsString($tool->optimizeTables('tooltest'));
        $this->assertIsString($tool->repairTables(['tooltest']));
        $this->assertIsString($tool->repairTables('*'));
        $this->assertIsString($tool->backup('tooltest,unknowntable', 'backup.sql', $path));

        $content = file_get_contents($path . '/backup.sql');

        $this->assertStringContainsString('DROP TABLE IF EXISTS tooltest;', $content);
        $this->assertStringContainsString('CREATE TABLE `tooltest`', $content);
        $this->assertStringContainsString('NULL', $content);
        $this->assertStringContainsString('VALUES(2, "second"', $content);

        $forge->dropTable('tooltest');

        $this->assertNotContains('tooltest', DBTool::new(self::mysqli)->listTables());

        $tool->import($path . '/backup.sql');

        $this->assertCount(2, DB::new(self::mysqli)->get('tooltest')->result());
        $this->assertFalse($tool->import('unknown.sql'));

        DBForge::new(self::mysqli)->dropTable('tooltest');

        unlink($path . '/backup.sql');
        rmdir($path);
    }
}
