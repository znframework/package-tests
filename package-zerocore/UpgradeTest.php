<?php namespace ZN;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN', ['file_get_contents']);

/**
 * Tests the upgrade process with prepared Github responses.
 */
class UpgradeTest extends ZerocoreExtends
{
    use InaccessibleMembers;

    const folder = 'UpgradeExample/';

    public function setUp() : void
    {
        $this->keepStatics([Singleton::class => ['singleton'], ZN::class => ['defines', 'upgradeError', 'lastestVersion']]);

        Filesystem::createFolder(self::folder);

        file_put_contents(self::folder . 'changed.txt', 'old');
        file_put_contents(self::folder . 'same.txt', 'same');
    }

    public function tearDown() : void
    {
        FakeFunctions::stop();

        $this->restoreStatics();

        foreach( [self::folder, 'UpgradeBackups/' . ZN_VERSION, 'Upgrade' . md5('upgrade')] as $folder )
        {
            is_dir($folder) && Filesystem::deleteFolder($folder);
        }

        is_dir('UpgradeBackups') && @rmdir('UpgradeBackups');
    }

    /**
     * Prepares responses of the Github API.
     */
    protected function github(array $responses)
    {
        $this->setProperty(Singleton::class, 'singleton', ['ZN\Services\CURL' => new class($responses)
        {
            protected $responses, $url;

            public function __construct($responses){ $this->responses = $responses; }

            public function init($url){ $this->url = $url; return $this; }

            public function exec(){ return json_encode($this->responses[$this->url]); }

            public function __call($method, $parameters){ return $this; }

        }] + $this->getProperty(Singleton::class, 'singleton'));

        FakeFunctions::start(['file_get_contents' => function($file, ...$parameters)
        {
            return strpos($file, 'raw://') === 0 ? substr($file, 6) : \file_get_contents($file, ...$parameters);
        }]);
    }

    protected function newVersion()
    {
        $this->github
        ([
            'https://api.github.com/repos/znframework/fullpack-edition/tags' => 
            [
                ['name' => '999.1.0', 'commit' => ['url' => 'commit1']],
                ['name' => '999.0.0', 'commit' => ['url' => 'commit2']],
                ['name' => '1.0.0'  , 'commit' => ['url' => 'unused']]
            ],
            'commit1' => ['files' => 
            [
                ['filename' => self::folder . 'changed.txt' , 'raw_url' => 'raw://new'],
                ['filename' => self::folder . 'same.txt'    , 'raw_url' => 'raw://same'],
                ['filename' => self::folder . 'removed.txt' , 'raw_url' => NULL],
                ['filename' => PROJECTS_DIR . 'example.txt' , 'raw_url' => 'raw://project'],
                ['filename' => SETTINGS_DIR . 'example.txt' , 'raw_url' => 'raw://settings']
            ]],
            'commit2' => ['files' => 
            [
                ['filename' => self::folder . 'changed.txt' , 'raw_url' => 'raw://older'],
                ['filename' => self::folder . 'sub/new.txt' , 'raw_url' => 'raw://added']
            ]]
        ]);
    }

    public function testUpgradeAndUndo()
    {
        $this->newVersion();

        # Project and settings files are ignored. The latest version of the file is used.
        $this->assertSame
        (
            [self::folder . 'changed.txt', self::folder . 'same.txt', self::folder . 'sub/new.txt'], 
            ZN::upgradeFiles()
        );

        $this->assertTrue(ZN::upgrade());
        $this->assertSame('new'  , file_get_contents(self::folder . 'changed.txt'));
        $this->assertSame('same' , file_get_contents(self::folder . 'same.txt'));
        $this->assertSame('added', file_get_contents(self::folder . 'sub/new.txt'));

        # Only changed files are backed up.
        $backup = 'UpgradeBackups/' . ZN_VERSION . '/' . self::folder;

        $this->assertSame('old', file_get_contents($backup . 'changed.txt'));
        $this->assertFalse(is_file($backup . 'same.txt'));

        $this->assertTrue(ZN::undoUpgrade());
        $this->assertSame('old', file_get_contents(self::folder . 'changed.txt'));
        $this->assertFalse(is_dir($backup));
    }

    public function testUndoWithVersion()
    {
        $this->newVersion();

        ZN::upgrade();

        $this->assertIsString(ZN::undoUpgrade('0.0.0'));
        $this->assertSame('new', file_get_contents(self::folder . 'changed.txt'));
        $this->assertTrue(ZN::undoUpgrade(ZN_VERSION));
        $this->assertSame('old', file_get_contents(self::folder . 'changed.txt'));
    }

    public function testAlreadyUpToDate()
    {
        $this->github(['https://api.github.com/repos/znframework/fullpack-edition/tags' => [['name' => ZN_VERSION]]]);

        $this->assertFalse(ZN::upgrade());
        $this->assertSame([], ZN::upgradeFiles());
    }

    public function testLimitExceeded()
    {
        $this->github(['https://api.github.com/repos/znframework/fullpack-edition/tags' => ['message' => 'API rate limit exceeded']]);

        $this->assertFalse(ZN::upgrade());
        $this->assertEquals('API rate limit exceeded', ZN::upgradeError());
    }

    public function testStructurePaths()
    {
        $this->assertInstanceOf(ZN::class, ZN::defines(['VIEWS_DIR' => 'Pages/']));

        $custom = $this->invoke(ZN::class, 'CE_STRUCTURE_PATHS');

        $this->assertSame('Pages/', $custom['VIEWS_DIR']);
        $this->assertSame('zeroneed.php', $custom['DIRECTORY_INDEX']);
        $this->assertNull($custom['MODELS_DIR']);

        $single = $this->invoke(ZN::class, 'SE_STRUCTURE_PATHS');

        $this->assertSame('Pages/', $single['VIEWS_DIR']);
        $this->assertSame('Libraries/', $single['INTERNAL_DIR']);
        $this->assertSame('Config/', $single['SETTINGS_DIR']);
        $this->assertSame('Models/', $single['MODELS_DIR']);

        $this->assertSame('Settings/', $this->invoke(ZN::class, 'EIP_STRUCTURE_PATHS')['SETTINGS_DIR']);
    }

    public function testHost()
    {
        $server = $_SERVER;

        $_SERVER['HTTP_X_FORWARDED_HOST'] = 'proxy.com, example.com';

        $this->assertSame('example.com', $this->invoke(ZN::class, 'host'));

        $_SERVER = $server;
    }

    public function testCallStatic()
    {
        $this->assertInstanceOf(Regex::class, ZN::{Regex::class}());
    }
}
