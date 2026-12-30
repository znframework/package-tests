<?php namespace ZN\Database;

class ODBCForgeTest extends DatabaseExtends
{ 
    public function testTruncate()
    {
        $this->assertEquals('DELETE FROM table;', (new ODBC\DBForge)->truncate('table'));
    }

    public function testRenameColumn()
    {
        $this->assertFalse((new ODBC\DBForge)->renameColumn('table', ['column' => 'recolumn']));
    }

    public function testDropIndex()
    {
        $this->assertEquals('DROP INDEX index ON table;', (new ODBC\DBForge)->dropIndex('index', 'table'));
    }
}