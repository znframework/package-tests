<?php namespace ZN\Database;

use DB;
use DBTool;
use DBForge;
use ZN\Singleton;
use ZN\Filesystem;
use ZN\Test\InaccessibleMembers;

class MigrationVersionTest extends DatabaseExtends
{
    use InaccessibleMembers;

    const path = MODELS_DIR . 'MigrationVersions/';

    public function setUp() : void
    {
        is_dir(self::path) || mkdir(self::path, 0755, true);
    }

    public function tearDown() : void
    {
        is_dir(self::path) && Filesystem::deleteFolder(self::path);
    }

    public function testVersionNumbers()
    {
        $number = function($version)
        {
            return $this->invoke(new Migration, 'getValidVersionNumber', $version);
        };

        $this->assertSame('001', $number(1));
        $this->assertSame('012', $number(12));
        $this->assertSame(123, $number(123));
        $this->assertFalse($number(0));
        $this->assertFalse($number(1000));
        $this->assertFalse($number(-1));
    }

    public function testCreateAndDelete()
    {
        $migration = (new Migration)->path(self::path);

        $this->assertTrue($migration->create('Example'));
        $this->assertFalse($migration->create('Example'));
        $this->assertTrue($migration->create('Example', 12));

        $this->assertStringContainsString('class ' . INTERNAL_ACCESS . 'MigrateExample012 extends', file_get_contents(self::path . 'ExampleVersion/012.php'));

        $this->assertTrue($migration->delete('Example', 12));
        $this->assertFalse($migration->delete('Example', 12));
        $this->assertTrue($migration->delete('Example'));

        $this->assertTrue($migration->create('Example', 1));
        $this->assertTrue($migration->create('Example', 2));
        $this->assertTrue($migration->delete('Example', 'all'));
        $this->assertFalse($migration->delete('Example', 'all'));

        $this->assertFalse(is_dir(self::path . 'ExampleVersion'));
    }

    public function testVersionClasses()
    {
        $migration = new class extends Migration
        {
            const table = 'InternalMigrateCustomers';
        };

        $singletons = $this->getProperty(Singleton::class, 'singleton');

        $this->setProperty(Singleton::class, 'singleton', 
        [
            'InternalMigrateCustomers'    => $first  = new \stdClass, 
            'InternalMigrateCustomers003' => $second = new \stdClass

        ] + $singletons);

        $versions = [$migration->version(), $migration->version(3)];

        $this->setProperty(Singleton::class, 'singleton', $singletons);

        $this->assertSame([$first, $second], $versions);
    }
}
