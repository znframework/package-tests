<?php namespace ZN\Database;

use DB;
use ZN\Test\InaccessibleMembers;

class QueryDetailsTest extends DatabaseExtends
{
    use InaccessibleMembers;

    const table = 'querydetails';

    protected $db;

    public function setUp() : void
    {
        \DBForge::new(self::sqlite)->createTable('IF NOT EXISTS ' . self::table, ['name' => ['VARCHAR(20)'], 'total' => ['INTEGER']]);

        $this->db = DB::new(self::sqlite);

        $this->db->insert(self::table, ['name' => 'first' , 'total' => 5]);
        $this->db->insert(self::table, ['name' => 'second', 'total' => 10]);
    }

    public function tearDown() : void
    {
        \DBForge::new(self::sqlite)->dropTable(self::table);
    }

    public function testConjunctions()
    {
        $clean = function($clause)
        {
            return trim($this->invoke($this->db, 'whereHavingConjuctionClean', $clause));
        };

        foreach( ['and', 'xor', 'not', 'OR', '||', '&&', '!'] as $conjunction )
        {
            $this->assertSame("Name = 'A'", $clean("Name = 'A' " . $conjunction));
        }

        $this->assertSame('', $clean(''));
    }

    public function testNestedGroup()
    {
        $get = $this->db->whereGroup([['name =', 'first', 'or'], ['name =', 'second']], 'and')->where('total >', 5)->get(self::table);

        $this->assertSame('second', $get->row()->name, $get->stringQuery());
    }

    public function testPreselect()
    {
        $this->assertStringContainsString('WITH', $this->db->string()->preselect('WITH list AS (SELECT 1)')->get(self::table));
    }

    public function testExpression()
    {
        $this->db->where('name', 'first')->update(self::table, ['exp:total' => 'total + 3']);

        $this->assertEquals(8, $this->db->where('name', 'first')->get(self::table)->row()->total);
    }

    public function testIncrementString()
    {
        $this->assertStringContainsString('SET total=total+2', str_replace(' + ', '+', $this->db->string()->where('name', 'first')->increment(self::table, 'total', 2)));
    }

    public function testMathFunctionAlias()
    {
        $math = $this->invoke($this->db, 'setMathFunction', 'sum', ['total', 'as sum']);

        $this->assertSame('SUM(total) as sum', $math->args);
        $this->assertFalse($math->return);

        $math = $this->invoke($this->db, 'setMathFunction', 'sum', ['total', 'as sum', true]);

        $this->assertSame('SUM(total) as sum', $math->args);
        $this->assertTrue($math->return);
    }

    public function testNullValues()
    {
        $this->assertSame('NULL', $this->invoke($this->db, 'nailEncode', NULL));
        $this->assertSame('NULL', $this->invoke($this->db, 'nailEncodeExpression', NULL));
    }

    public function testPaginationUrl()
    {
        $settings = $this->db->limit(0, 1)->get(self::table)->pagination('list/page', [], false);

        $this->assertSame('list/page', $settings['url']);
        $this->assertEquals(2, $settings['totalRows']);
    }

    public function testNativeTableNames()
    {
        $this->assertNull($this->db->nativeTableNames());
    }

    public function testTable()
    {
        $this->assertCount(2, $this->db->table(self::table)->get()->result());
    }
}
