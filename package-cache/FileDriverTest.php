<?php namespace ZN\Cache;

use ZN\Filesystem;
use ZN\Test\InaccessibleMembers;

class FileDriverTest extends CacheExtends
{
    use InaccessibleMembers;

    protected $driver, $path;

    public function setUp() : void
    {
        $this->path   = STORAGE_DIR . 'CacheExample/';
        $this->driver = new Drivers\FileDriver;

        $this->setProperty($this->driver, 'path', $this->path);
        $this->invoke($this->driver, 'createCacheDirectoryIfNotExists');
    }

    public function tearDown() : void
    {
        Filesystem::deleteFolder($this->path);
    }

    public function testExpired()
    {
        $this->assertDirectoryExists($this->path);

        file_put_contents($this->path . 'expired', serialize(['time' => time() - 100, 'ttl' => 10, 'data' => 'old']));

        $this->assertFalse($this->driver->select('expired', false));
        $this->assertFalse(is_file($this->path . 'expired'));
    }

    public function testNonNumeric()
    {
        file_put_contents($this->path . 'text', serialize(['time' => time(), 'ttl' => 100, 'data' => 'text']));

        $this->assertFalse($this->driver->increment('text', 1));
        $this->assertFalse($this->driver->decrement('text', 1));
    }
}
