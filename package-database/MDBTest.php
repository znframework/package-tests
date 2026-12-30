<?php namespace ZN\Database;

use ZN\Test\InaccessibleMembers;

extension_loaded('mongodb') || class_exists('MongoDB\Driver\Manager', false) || require __DIR__ . '/../extends/resources/mongodb.php';

/**
 * The extension classes are replaced, so neither the extension nor a server is required.
 */
class MDBTest extends \PHPUnit\Framework\TestCase
{
    use InaccessibleMembers;

    protected $db, $manager;

    protected function setUp() : void
    {
        if( extension_loaded('mongodb') )
        {
            $this->markTestSkipped('The classes of the mongodb extension can not be replaced.');
        }

        $this->db      = MDB::new(['dns' => 'localhost:27017', 'database' => 'example', 'options' => ['a'], 'driverOptions' => ['b']]);
        $this->manager = $this->getProperty($this->db, 'manager');
    }

    protected function results(...$results)
    {
        $this->manager->results = $results;
        $this->manager->calls   = [];
    }

    protected function command(int $index = 0) : array
    {
        return $this->manager->calls[$index][2]->parameters[0];
    }

    public function testConnection()
    {
        $this->assertSame(['mongodb://localhost:27017/', ['a'], ['b']], $this->manager->parameters);
        $this->assertSame([1], MDB::writeConcern(1)->parameters);
        $this->assertSame([1], MDB::readConcern(1)->parameters);
        $this->assertSame([1], MDB::readPreference(1)->parameters);
        $this->assertSame([1], MDB::session(1)->parameters);
    }

    public function testInsert()
    {
        $this->results([], [1]);

        $this->assertTrue($this->db->insert('users', [['name' => 'a'], ['name' => 'b']][0] + [0 => 'c']));

        $this->results([], [], [1, 2]);

        $this->assertTrue($this->db->insert('users', [['name' => 'a'], ['name' => 'b']]));

        [$method, $collection, $bulk] = end($this->manager->calls);

        $this->assertSame(['executeBulkWrite', 'example.users'], [$method, $collection]);
        $this->assertSame([['insert', ['name' => 'a']], ['insert', ['name' => 'b']]], $bulk->operations);
    }

    public function testAutoIncrement()
    {
        $this->results([], [['name' => 'usersIndexes']], [1]);

        $this->assertTrue($this->db->createAutoIncrement('users', 'id'));

        // The counter is read, increased and added to the data.
        $this->results([['name' => 'usersIndexes']], [['_id' => 'x', 'id' => 1]], [], [1], [1]);

        $this->assertTrue($this->db->insert('users', [['name' => 'a']]));
        $this->assertSame([['insert', ['id' => 1, 'name' => 'a']]], end($this->manager->calls)[2]->operations);

        $this->results([['id' => 1]]);

        $this->assertFalse($this->db->createAutoIncrement('users', 'id'));
    }

    public function testUpdateAndDelete()
    {
        $this->results([1], [], [1]);

        $this->assertTrue($this->db->where('id', 1)->upsert()->update('users', ['name' => 'a']));
        $this->assertSame([['update', ['id' => 1], ['$set' => ['name' => 'a']], ['upsert' => true, 'multi' => true]]], $this->manager->calls[0][2]->operations);

        $this->assertFalse($this->db->where('id', 2)->delete('users'));
        $this->assertSame([['delete', ['id' => 2]]], $this->manager->calls[1][2]->operations);

        // The filters are not kept for the next operation.
        $this->assertTrue($this->db->delete('users'));
        $this->assertSame([['delete', []]], $this->manager->calls[2][2]->operations);
    }

    public function testGet()
    {
        $this->results([['id' => 1], ['id' => 2]], [], []);

        $get = $this->db->whereRegex('name', '^a', 'i')->orderBy('name', 'DESC')->limit(5, 10)->get('users');

        [$filters, $options] = $this->manager->calls[0][2]->parameters;

        $this->assertSame(['^a', 'i'], $filters['name']->parameters);
        $this->assertSame(['sort' => ['name' => -1], 'limit' => 10, 'skip' => 5], $options);
        $this->assertSame(2, $get->totalRows());
        $this->assertSame([['id' => 1], ['id' => 2]], $get->result());
        $this->assertSame(1, $get->row()->id);
        $this->assertSame(2, $get->row(-1)->id);
        $this->assertSame(1, $get->row(true));
        $this->assertFalse($get->row(5));
        $this->assertFalse($get->row(-5));

        $this->assertSame([], $this->db->limit(3)->get('users')->result());
        $this->assertSame([[], ['limit' => 3]], $this->manager->calls[1][2]->parameters);
    }

    public function testInvalidOrder()
    {
        $this->expectException(Exception\OrderByInvalidSecondArgumentException::class);

        $this->db->orderBy('name', 'invalid');
    }

    public function testIndexes()
    {
        $this->results([(object) []], [], new \MongoDB\Driver\Exception\RuntimeException('index not found'), [['name' => 'name', 'key' => ['name' => 1]]]);

        $this->assertTrue($this->db->createIndex('users', ['name' => 1]));
        $this->assertSame([['name' => 'name', 'key' => ['name' => 1], 'ns' => 'example.users']], $this->command()['indexes']);
        $this->assertTrue($this->db->dropIndex('users', 'name'));
        $this->assertSame(['dropIndexes' => 'users', 'index' => 'name'], $this->command(1));
        $this->assertFalse($this->db->dropIndex('users', 'name'));
        $this->assertSame('index not found', $this->db->error());
        $this->assertSame([['key' => 'name', 'name' => 'name', 'value' => 1]], $this->db->indexes('users'));
    }

    public function testCollections()
    {
        $error = new \MongoDB\Driver\Exception\RuntimeException('failed');

        $this->results([['databases' => [['name' => 'admin'], ['name' => 'example']]]], [['name' => 'users']], [], $error);

        $this->assertSame(['admin', 'example'], $this->db->databases());
        $this->assertSame(['users'], $this->db->tables());

        $this->assertTrue($this->db->create('users', ['capped' => true, 'size' => 5, 'validator' => ['a' => 1]]));
        $this->assertEquals(['create' => 'users', 'capped' => true, 'size' => 5, 'validator' => (object) ['a' => 1]], $this->command(2));
        $this->assertFalse($this->db->create('users'));

        $this->results([], [], [], [['name' => 'usersIndexes']], [], $error);

        $this->assertTrue($this->db->truncate('users'));
        $this->assertCount(2, $this->manager->calls);

        // The counter of the auto increment is dropped too.
        $this->assertTrue($this->db->drop('users'));
        $this->assertSame(['drop' => 'usersIndexes'], $this->command(4));
        $this->assertFalse($this->db->drop('users'));
        $this->assertSame('failed', $this->db->error());
    }
}
