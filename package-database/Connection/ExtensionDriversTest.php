<?php namespace ZN\Database;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

// The constants belong to the sqlsrv and oci8 extensions.
foreach( ['SQLSRV_ERR_ERRORS' => 0, 'SQLSRV_FETCH_BOTH' => 4, 'SQLSRV_FETCH_ASSOC' => 2, 'SQLSRV_FETCH_NUMERIC' => 1] as $constant => $value )
{
    defined($constant) || define($constant, $value);
}

FakeFunctions::define('ZN\Database\ODBC', 
[
    'odbc_autocommit', 'odbc_commit', 'odbc_error', 'odbc_errormsg', 'odbc_exec', 'odbc_execute', 'odbc_fetch_array', 'odbc_field_len', 
    'odbc_field_name', 'odbc_field_type', 'odbc_num_fields', 'odbc_num_rows', 'odbc_prepare', 'odbc_rollback', 'odbc_tables'
]);

FakeFunctions::define('ZN\Database\Oracle', 
[
    'oci_error', 'oci_execute', 'oci_fetch_array', 'oci_fetch_assoc', 'oci_fetch_row', 'oci_field_name', 'oci_field_size', 'oci_field_type', 
    'oci_num_fields', 'oci_num_rows', 'oci_parse', 'oci_server_version'
]);

FakeFunctions::define('ZN\Database\SQLServer', 
[
    'sqlsrv_begin_transaction', 'sqlsrv_commit', 'sqlsrv_connect', 'sqlsrv_errors', 'sqlsrv_fetch_array', 'sqlsrv_field_metadata', 'sqlsrv_num_fields', 
    'sqlsrv_query', 'sqlsrv_rollback', 'sqlsrv_rows_affected', 'sqlsrv_server_info'
]);

/**
 * Drivers of databases that are not available everywhere. The extension functions are replaced.
 */
class ExtensionDriversTest extends \PHPUnit\Framework\TestCase
{
    use InaccessibleMembers;

    protected function tearDown() : void
    {
        FakeFunctions::stop();
    }

    protected function connection(string $class, array $fakes)
    {
        FakeFunctions::start($fakes);

        // The constructor requires the extension.
        return $this->withoutConstructor($class, ['connect' => 'connection']);
    }

    protected function assertColumnData($db, array $expected)
    {
        foreach( $expected as $name => [$type, $length] )
        {
            $column = $db->columnData($name);

            $this->assertSame([$name, $type, $length, NULL, NULL], [$column->name, $column->type, $column->maxLength, $column->primaryKey, $column->default]);
        }

        $this->assertSame(array_keys($expected), array_keys($db->columnData()));
    }

    public function testODBC()
    {
        $fields = [1 => ['id', 'INTEGER', 10], 2 => ['name', 'VARCHAR', 255]];

        $db = $this->connection(ODBC\DB::class, 
        [
            'odbc_exec'        => 'result',
            'odbc_prepare'     => 'query',
            'odbc_execute'     => true,
            'odbc_num_rows'    => 5,
            'odbc_num_fields'  => 2,
            'odbc_field_name'  => function($query, $index) use($fields){ return $fields[$index][0]; },
            'odbc_field_type'  => function($query, $index) use($fields){ return $fields[$index][1]; },
            'odbc_field_len'   => function($query, $index) use($fields){ return $fields[$index][2]; },
            'odbc_fetch_array' => ['id' => 1],
            'odbc_error'       => 'S1000',
            'odbc_errormsg'    => 'message'
        ]);

        // There is no query yet.
        $this->assertFalse($db->columnData());
        $this->assertSame([], $db->columns());
        $this->assertSame(0, $db->numRows());
        $this->assertSame(0, $db->numFields());
        $this->assertSame([], $db->fetchArray());
        $this->assertSame([], $db->fetchAssoc());
        $this->assertSame([], $db->fetchRow());

        $this->assertFalse($db->exec(''));
        $this->assertSame('result', $db->exec(' DELETE FROM a '));
        $this->assertSame([['connection', 'DELETE FROM a;']], FakeFunctions::calls('odbc_exec'));

        $this->assertTrue($db->query('SELECT * FROM a WHERE id = ?', [1]));
        $this->assertTrue($db->multiQuery('SELECT * FROM a;'));
        $this->assertSame([['connection', 'SELECT * FROM a WHERE id = ?;'], ['connection', 'SELECT * FROM a;']], FakeFunctions::calls('odbc_prepare'));
        $this->assertSame([['query', [1]], ['query', []]], FakeFunctions::calls('odbc_execute'));

        $this->assertColumnData($db, ['id' => ['INTEGER', 10], 'name' => ['VARCHAR', 255]]);
        $this->assertSame(['id', 'name'], $db->columns());
        $this->assertSame(5, $db->numRows());
        $this->assertSame(['id' => 1], $db->fetchArray());
        $this->assertSame(['id' => 1], $db->fetchAssoc());
        $this->assertSame(['id' => 1], $db->fetchRow());
        $this->assertSame('message', $db->error());
        $this->assertIsString($db->realEscapeString("a'b"));
        $this->assertFalse($db->insertID());
        $this->assertFalse($db->version());
        $this->assertSame(0, $db->affectedRows());
    }

    public function testODBCTransaction()
    {
        $db = $this->connection(ODBC\DB::class, ['odbc_autocommit' => true, 'odbc_commit' => true, 'odbc_rollback' => true]);

        $this->assertTrue($db->transStart());
        $this->assertTrue($db->transCommit());
        $this->assertTrue($db->transRollback());
        $this->assertSame([['connection', false], ['connection', true], ['connection', true]], FakeFunctions::calls('odbc_autocommit'));
    }

    public function testODBCTableNames()
    {
        $tables = [['TABLE_NAME' => 'a'], ['TABLE_NAME' => 'b']];

        $db = $this->connection(ODBC\DB::class, 
        [
            'odbc_tables'      => 'tables', 
            'odbc_fetch_array' => function() use(&$tables){ return array_shift($tables) ?: false; }
        ]);

        $this->assertSame(['a', 'b'], $db->tableNames());
    }

    public function testODBCErrors()
    {
        $this->assertFalse($this->connection(ODBC\DB::class, ['odbc_error' => ''])->error());
        $this->assertFalse($this->connection(ODBC\DB::class, ['odbc_prepare' => false])->query('SELECT'));
        $this->assertFalse($this->withoutConstructor(ODBC\DB::class)->error());
    }

    public function testOracle()
    {
        $fields = [1 => ['ID', 'NUMBER', 22], 2 => ['NAME', 'VARCHAR2', 255]];

        $db = $this->connection(Oracle\DB::class, 
        [
            'oci_parse'          => 'statement',
            'oci_execute'        => true,
            'oci_num_rows'       => 5,
            'oci_num_fields'     => 2,
            'oci_field_name'     => function($query, $index) use($fields){ return $fields[$index][0]; },
            'oci_field_type'     => function($query, $index) use($fields){ return $fields[$index][1]; },
            'oci_field_size'     => function($query, $index) use($fields){ return $fields[$index][2]; },
            'oci_fetch_array'    => ['array'],
            'oci_fetch_assoc'    => ['assoc'],
            'oci_fetch_row'      => ['row'],
            'oci_error'          => ['code' => 942, 'message' => 'table or view does not exist'],
            'oci_server_version' => 'Oracle Database 12c'
        ]);

        // There is no query yet.
        $this->assertFalse($db->columnData());
        $this->assertSame([], $db->columns());
        $this->assertSame(0, $db->numRows());
        $this->assertSame(0, $db->numFields());
        $this->assertSame([], $db->fetchArray());
        $this->assertSame([], $db->fetchAssoc());
        $this->assertSame([], $db->fetchRow());

        $this->assertFalse($db->exec(''));
        $this->assertSame('statement', $db->exec('DELETE FROM a'));
        $this->assertTrue($db->query('SELECT * FROM a'));
        $this->assertTrue($db->multiQuery('SELECT * FROM b'));
        $this->assertSame([['connection', 'DELETE FROM a'], ['connection', 'SELECT * FROM a'], ['connection', 'SELECT * FROM b']], FakeFunctions::calls('oci_parse'));

        $this->assertColumnData($db, ['ID' => ['NUMBER', 22], 'NAME' => ['VARCHAR2', 255]]);
        $this->assertSame(['ID', 'NAME'], $db->columns());
        $this->assertSame(5, $db->numRows());
        $this->assertSame(['array'], $db->fetchArray());
        $this->assertSame(['assoc'], $db->fetchAssoc());
        $this->assertSame(['row'], $db->fetchRow());
        $this->assertSame('table or view does not exist', $db->error());
        $this->assertSame('Oracle Database 12c', $db->version());
        $this->assertSame(0, $db->affectedRows());
        $this->assertIsString($db->realEscapeString("a'b"));

        $this->assertFalse($this->connection(Oracle\DB::class, ['oci_error' => false])->error());

        $db = $this->withoutConstructor(Oracle\DB::class);

        $this->assertFalse($db->error());
        $this->assertFalse($db->version());
        $this->assertSame(0, $db->affectedRows());
    }

    public function testSQLServer()
    {
        $db = $this->connection(SQLServer\DB::class, 
        [
            'sqlsrv_connect'           => 'connection',
            'sqlsrv_query'             => 'statement',
            'sqlsrv_field_metadata'    => [['Name' => 'id', 'Type' => 4, 'Size' => 10], ['Name' => 'name', 'Type' => 12, 'Size' => 255]],
            'sqlsrv_num_fields'        => 2,
            'sqlsrv_rows_affected'     => 5,
            'sqlsrv_fetch_array'       => function($query, $type){ return [SQLSRV_FETCH_BOTH => ['both'], SQLSRV_FETCH_ASSOC => ['insert_id' => 7], SQLSRV_FETCH_NUMERIC => [3]][$type]; },
            'sqlsrv_errors'            => [['code' => 208, 'message' => 'Invalid object name']],
            'sqlsrv_server_info'       => ['SQLServerVersion' => '15.00'],
            'sqlsrv_begin_transaction' => true, 
            'sqlsrv_commit'            => true, 
            'sqlsrv_rollback'          => true
        ]);

        $db->connect(DatabaseExtends::sqlserver + ['charset' => 'utf8', 'pconnect' => true, 'encode' => '']);

        [$server, $options] = FakeFunctions::calls('sqlsrv_connect')[0];

        $this->assertSame('127.0.0.1, 1433', $server);
        $this->assertSame(['sa', 'test', 1, 'utf-8'], [$options['UID'], $options['Database'], $options['ConnectionPooling'], $options['CharacterSet']]);

        $this->assertFalse($db->exec(''));
        $this->assertSame('statement', $db->query('SELECT * FROM a'));
        $this->assertTrue($db->multiQuery('SELECT * FROM a'));

        $this->assertColumnData($db, ['id' => [4, 10], 'name' => [12, 255]]);
        $this->assertSame(['id', 'name'], $db->columns());
        $this->assertSame(2, $db->numFields());
        $this->assertSame(['both'], $db->fetchArray());
        $this->assertSame([3], $db->fetchRow());
        $this->assertSame(7, $db->insertID());
        $this->assertSame(3, $db->numRows());
        $this->assertSame(5, $db->affectedRows());
        $this->assertSame('Invalid object name', $db->error());
        $this->assertSame('15.00', $db->version());
        $this->assertTrue($db->transStart());
        $this->assertTrue($db->transCommit());
        $this->assertTrue($db->transRollback());
        $this->assertIsString($db->realEscapeString("a'b"));

        // sp_rename returns this code as a warning.
        $this->assertFalse($this->connection(SQLServer\DB::class, ['sqlsrv_errors' => [['code' => 15477, 'message' => 'Caution']]])->error());
        $this->assertFalse($this->connection(SQLServer\DB::class, ['sqlsrv_errors' => NULL])->error());
    }

    public function testSQLServerConnectionFail()
    {
        $db = $this->connection(SQLServer\DB::class, ['sqlsrv_connect' => false, 'sqlsrv_errors' => [['message' => 'Login failed']]]);

        $this->expectException(Exception\ConnectionErrorException::class);

        $db->connect(DatabaseExtends::sqlserver + ['charset' => '', 'pconnect' => false, 'encode' => false]);
    }

    public function testSQLServerLimit()
    {
        $db = $this->withoutConstructor(SQLServer\DB::class);

        $this->assertSame(' OFFSET 0 ROWS FETCH NEXT 10 ROWS ONLY', $db->limit(10));
        $this->assertSame(' OFFSET 5 ROWS FETCH NEXT 10 ROWS ONLY', $limit = $db->limit(5, 10));
        $this->assertSame('SELECT', trim($db->cleanLimit('SELECT' . $limit)));
        $this->assertSame(['5', '10'], [$db->getLimitValues($limit)['start'], $db->getLimitValues($limit)['limit']]);
    }
}
