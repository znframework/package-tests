<?php namespace ZN\Database;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN\Database\Postgres', ['pg_last_error', 'pg_version']);

class DriverPropertiesTest extends DatabaseExtends
{
    use InaccessibleMembers;

    public function tearDown() : void
    {
        FakeFunctions::stop();
    }

    public function testPostgresConnectionObject()
    {
        FakeFunctions::start(['pg_last_error' => 'syntax error', 'pg_version' => ['client' => '15.1']]);

        # The connection is an object as of PHP 8.1.
        $db = $this->withoutConstructor(Postgres\DB::class, ['connect' => new \stdClass]);

        $this->assertSame('syntax error', $db->error());
        $this->assertSame('15.1', $db->version());

        $db = $this->withoutConstructor(Postgres\DB::class, ['connect' => false]);

        $this->assertFalse($db->error());
        $this->assertFalse($db->version());
    }

    public function testMongoExecutable()
    {
        $db = $this->withoutConstructor(MDB::class);

        $this->assertSame($db, $db->executable(['option' => 1]));
        $this->assertSame(['option' => 1], $this->getProperty($db, 'executable'));
    }

    public function testRenameColumnWithSQLite()
    {
        \DBForge::createTable('renamecolumns', ['code' => [\DB::varchar(10)], 'title' => [\DB::varchar(10)]]);

        \DBForge::renameColumn('renamecolumns', ['code barcode' => [\DB::varchar(20)]]);
        \DBForge::renameColumn('renamecolumns', ['title' => 'name']);

        $columns = \DB::get('renamecolumns')->columns();

        \DBForge::dropTable('renamecolumns');

        $this->assertSame(['barcode', 'name'], $columns);
    }
}
