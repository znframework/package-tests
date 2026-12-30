<?php namespace ZN\Database;

/**
 * Tests common methods with an example driver.
 */
class DriverMappingTest extends DatabaseExtends
{
    protected function mapping(array $rows)
    {
        return new class($rows) extends DriverMappingAbstract
        {
            protected $rows;

            protected $statements    = ['foreignkey' => 'FOREIGN KEY', 'default' => 'DEFAULT %'];
            protected $variableTypes = ['varchar' => 'VARCHAR', 'text' => ':TEXT'];

            public function __construct($rows){ $this->rows = $rows; $this->query = true; $this->connect = true; }

            public function connect($config){}
            public function exec($query, $security){}
            public function query($query, $security){}
            public function fetchAssoc(){ return array_shift($this->rows); }
        };
    }

    public function testRows()
    {
        $mapping = $this->mapping([['id' => 1], ['id' => 2]]);

        $this->assertSame([['id' => 1], ['id' => 2]], $mapping->resultArray());

        $mapping = $this->mapping([['id' => 1]]);

        $this->assertEquals((object) ['id' => 1], $mapping->row());
        $this->assertTrue($mapping->close());
        $this->assertFalse($mapping->row());
        $this->assertSame([], $mapping->result());
        $this->assertFalse($mapping->close());
    }

    public function testJsonColumns()
    {
        $row = ['data' => '{"a":1}', 'text' => '[x]', 'name' => 'ZN'];

        $this->assertSame([['data' => ['a' => 1]] + $row], $this->mapping([$row])->result('array', '*'));
        $this->assertSame([$row], $this->mapping([$row])->result('array', 'data'));
    }

    public function testStatements()
    {
        $mapping = $this->mapping([]);

        $this->assertSame(' FOREIGN KEY(id) ', $mapping->foreignKey('id'));
        $this->assertSame(' FOREIGN KEY  REFERENCES persons(id)', $mapping->foreignKey('persons', 'id'));
        $this->assertSame(' FOREIGN KEY ', $mapping->foreignKey(NULL, 'id'));
        $this->assertSame(' DEFAULT 5 ', $mapping->statements('default', 5));
        $this->assertFalse($mapping->statements('unknown'));
        $this->assertSame(' VARCHAR(10) ', $mapping->variableTypes('varchar', 10));
        $this->assertSame(' TEXT ', $mapping->variableTypes('text', 10));
        $this->assertFalse($mapping->variableTypes('unknown'));
    }
}
