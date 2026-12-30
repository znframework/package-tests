<?php namespace ZN\Database;

/**
 * The statements are only created, so no connection to these databases is required.
 */
class DriverSyntaxTest extends DatabaseExtends
{
    const columns = ['name' => ['VARCHAR(10)', 'NOT NULL']];

    protected function assertStatements($forge, array $statements)
    {
        foreach( $statements as [$method, $parameters, $expected] )
        {
            $this->assertSame($expected, $forge->$method(...$parameters), get_class($forge) . '::' . $method . '()');
        }
    }

    public function testODBC()
    {
        $this->assertStatements(new ODBC\DBForge, 
        [
            ['createDatabase'         , ['a', NULL]          , false],
            ['dropDatabase'           , ['a']                , false],
            ['createTempTable'        , ['a', [], NULL]      , false],
            ['renameTable'            , ['a', 'b']           , false],
            ['startAutoIncrement'     , ['a', 5]             , false],
            ['addAutoIncrementExtras' , ['a', 'id', 5]       , 'ALTER TABLE a ALTER COLUMN id COUNTER(5, 1);'],
            ['addAutoIncrementExtras' , ['a', 'id', NULL]    , 'ALTER TABLE a ALTER COLUMN id COUNTER(1, 1);'],
            ['addColumn'              , ['a', self::columns] , 'ALTER TABLE a ADD COLUMN name VARCHAR(10) NOT NULL;'],
            ['modifyColumn'           , ['a', self::columns] , 'ALTER TABLE a ALTER COLUMN name VARCHAR(10) NOT NULL;'],
            ['dropColumn'             , ['a', 'name']        , 'ALTER TABLE a DROP COLUMN name;'],
            ['createFulltextIndex'    , ['i', 'a', 'name']   , false],
            ['createSpatialIndex'     , ['i', 'a', 'name']   , false]
        ]);
    }

    public function testOracle()
    {
        $this->assertStatements($forge = new Oracle\DBForge, 
        [
            ['createDatabase'         , ['a', NULL]          , false],
            ['dropDatabase'           , ['a']                , false],
            ['startAutoIncrement'     , ['Users', 5]         , 'ALTER SEQUENCE users_id_seq RESTART START WITH 5;'],
            ['startAutoIncrement'     , ['Users', 5, 'No']   , 'ALTER SEQUENCE users_no_seq RESTART START WITH 5;'],
            ['modifyColumn'           , ['a', self::columns] , 'ALTER TABLE a MODIFY (name VARCHAR(10) NOT NULL);'],
            ['dropColumn'             , ['a', 'name']        , 'ALTER TABLE a DROP COLUMN name;'],
            ['createFulltextIndex'    , ['i', 'a', 'name']   , false],
            ['createSpatialIndex'     , ['i', 'a', 'name']   , false]
        ]);

        $extras = $forge->addAutoIncrementExtras('Users', 'ID', NULL);

        $this->assertStringContainsString('CREATE SEQUENCE users_id_seq START WITH 1 INCREMENT BY 1', $extras);
        $this->assertStringContainsString('TRIGGER users_id_trg BEFORE INSERT ON Users', $extras);
    }

    public function testPostgres()
    {
        $this->assertStatements($forge = new Postgres\DBForge, 
        [
            ['extras'                 , ['ENGINE=InnoDB']                 , NULL],
            ['startAutoIncrement'     , ['Users', 5]                      , 'ALTER SEQUENCE users_id_seq RESTART WITH 5;'],
            ['modifyColumn'           , ['a', ['name' => 'VARCHAR(10)']]  , 'ALTER TABLE a ALTER COLUMN name TYPE VARCHAR(10);'],
            ['modifyColumn'           , ['a', self::columns]              , 'ALTER TABLE a ALTER COLUMN name TYPE VARCHAR(10);ALTER TABLE a ALTER COLUMN name SET NOT NULL;'],
            ['renameColumn'           , ['a', ['old' => 'new']]           , 'ALTER TABLE a RENAME COLUMN old TO new;'],
            ['renameColumn'           , ['a', ['old new' => ['INT']]]     , 'ALTER TABLE a RENAME COLUMN old TO new;'],
            ['addColumn'              , ['a', self::columns]              , 'ALTER TABLE a ADD name VARCHAR(10) NOT NULL;'],
            ['dropColumn'             , ['a', 'name']                     , 'ALTER TABLE a DROP COLUMN name;'],
            ['dropIndex'              , ['i', 'a']                        , 'DROP INDEX i;'],
            ['createFulltextIndex'    , ['i', 'a', 'name']                , false],
            ['createSpatialIndex'     , ['i', 'a', 'name']                , false]
        ]);

        $extras = $forge->addAutoIncrementExtras('Users', 'ID', 5);

        $this->assertStringContainsString('CREATE SEQUENCE IF NOT EXISTS users_id_seq START WITH 5;', $extras);
        $this->assertStringContainsString("SET DEFAULT nextval('users_id_seq');", $extras);
    }

    public function testSQLite()
    {
        $this->assertStatements(new SQLite\DBForge, 
        [
            ['renameColumn'           , ['a', ['old' => 'new']]           , 'ALTER TABLE a RENAME COLUMN old TO new;'],
            ['renameColumn'           , ['a', ['old new' => ['INT']]]     , 'ALTER TABLE a RENAME COLUMN old TO new;']
        ]);
    }

    public function testSQLServer()
    {
        $this->assertStatements(new SQLServer\DBForge, 
        [
            ['extras'                 , ['ENGINE=InnoDB']                  , NULL],
            ['createTempTable'        , ['a', ['id' => 'INT'], NULL]       , 'CREATE TABLE #a(id INT)'],
            ['startAutoIncrement'     , ['a', 5]                           , "DBCC CHECKIDENT ('a', RESEED, 5);"],
            ['addAutoIncrementExtras' , ['a', 'id', 5]                     , false],
            ['renameColumn'           , ['a', ['old' => 'new']]            , "sp_rename 'a.old', 'new', 'COLUMN';"],
            ['renameTable'            , ['a', 'b']                         , "sp_rename 'a', 'b';"],
            ['addColumn'              , ['a', self::columns]               , 'ALTER TABLE a ADD name VARCHAR(10) NOT NULL;'],
            ['modifyColumn'           , ['a', self::columns]               , 'ALTER TABLE a ALTER COLUMN name VARCHAR(10) NOT NULL;'],
            ['dropColumn'             , ['a', 'name']                      , 'ALTER TABLE a DROP COLUMN name;'],
            ['dropIndex'              , ['i', 'a']                         , 'DROP INDEX a.i;'],
            ['createFulltextIndex'    , ['i', 'a', 'name']                 , false],
            ['createSpatialIndex'     , ['i', 'a', 'name']                 , false]
        ]);
    }
}
