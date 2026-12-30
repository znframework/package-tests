<?php namespace ZN\Generator;

use DB;
use DBTool;
use DBForge;
use ZN\Filesystem;

/**
 * Tests the synchronization of the files in the Databases/ directory with the database.
 */
class DatabaseStructureTest extends GeneratorExtends
{
    const database = 'generatorstructure';

    const actives  = DATABASES_DIR . 'Actives/' . self::database . '/';
    const archives = DATABASES_DIR . 'Archives/' . self::database . '/';

    public function setUp() : void
    {
        $this->tearDown();

        Filesystem::createFolder(self::actives);
    }

    public function tearDown() : void
    {
        foreach( [self::actives, self::archives] as $directory )
        {
            is_dir($directory) && Filesystem::deleteFolder($directory);
        }

        is_file(self::database) && @unlink(self::database);
    }

    protected function table(string $columns, string $name = 'products')
    {
        file_put_contents(self::actives . $name . '.php', '<?php return [' . $columns . '];');
    }

    public function testCreateTable()
    {
        $this->table("'id' => ['INTEGER'], 'name' => ['VARCHAR(10)']");

        $databases = new Databases;

        $databases->generate();

        $db = DB::new(['driver' => 'sqlite', 'database' => self::database]);

        $columns = $db->get('products')->columns();

        $this->assertContains('id', $columns);
        $this->assertContains('name', $columns);

        # The structure of the table is kept in the name of a column.
        $this->assertCount(1, preg_grep('/^products_000[a-z0-9]{32}$/', $columns));

        $this->assertStringContainsString('CREATE TABLE products', key($databases->info()['active']));
        $this->assertSame('success', current($databases->info()['active']));
    }

    public function testChangeTable()
    {
        $forge = DBForge::new(['driver' => 'sqlite', 'database' => self::database]);

        $forge->createTable('changes', ['id' => ['INTEGER'], 'old' => ['VARCHAR(10)'], 'changes_000abc' => ['VARCHAR(1)']]);

        $this->table("'id' => ['INTEGER'], 'added' => ['VARCHAR(20)']", 'changes');

        $databases = new Databases;

        $databases->generate();

        $queries = implode("\n", array_keys($databases->info()['active']));

        $this->assertStringContainsString('added', $queries);

        # The file of the changed table is archived.
        $archive = glob(self::archives . 'changes_*.php');

        $this->assertCount(1, $archive);
        $this->assertFileEquals(self::actives . 'changes.php', $archive[0]);
    }

    public function testDropArchivedTable()
    {
        $connection = ['driver' => 'sqlite', 'database' => self::database];

        DBForge::new($connection)->createTable('archived', ['id' => ['INTEGER']]);

        Filesystem::createFolder(self::archives);

        # History files are not evaluated.
        file_put_contents(self::archives . 'archived.php', '');
        file_put_contents(self::archives . 'archived_20250101000000.php', '');

        $databases = new Databases;

        $databases->generate();

        $this->assertCount(1, $databases->info()['archive']);
        $this->assertNotContains('archived', DBTool::new($connection)->listTables());
    }
}
