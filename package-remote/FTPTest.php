<?php namespace ZN\Remote;

use ZN\Test\FakeFunctions;

FakeFunctions::define('ZN\Remote', 
[
    'ftp_connect', 'ftp_ssl_connect', 'ftp_login', 'ftp_pasv', 'ftp_close', 'ftp_mkdir', 'ftp_rmdir', 'ftp_chdir',
    'ftp_rename', 'ftp_delete', 'ftp_chmod', 'ftp_nlist', 'ftp_size', 'ftp_put', 'ftp_get'
]);

class FTPTest extends \PHPUnit\Framework\TestCase
{
    const config = 
    [
        'host'       => 'ftp.example.com',
        'port'       => 21,
        'timeout'    => 90,
        'user'       => 'user',
        'password'   => 'password',
        'sslConnect' => false
    ];

    protected function tearDown() : void
    {
        // An instance closes its connection when it is destroyed, even after the test.
        FakeFunctions::start(['ftp_close' => true]);
    }

    protected function ftp(array $fakes = [], array $config = []) : FTP
    {
        FakeFunctions::start($fakes + ['ftp_connect' => 'connection', 'ftp_login' => true, 'ftp_pasv' => true, 'ftp_close' => true]);

        return new FTP($config + self::config);
    }

    protected function assertThrows(string $exception, callable $callback)
    {
        try
        {
            $callback();
        }
        catch( \Exception $e )
        {
            $this->assertInstanceOf($exception, $e);

            return;
        }

        $this->fail($exception . ' was not thrown.');
    }

    public function testConnection()
    {
        $ftp = $this->ftp();

        $this->assertSame([['ftp.example.com', 21, 90]], FakeFunctions::calls('ftp_connect'));
        $this->assertSame([['connection', 'user', 'password']], FakeFunctions::calls('ftp_login'));
        $this->assertSame([], FakeFunctions::calls('ftp_pasv'));

        unset($ftp);

        $this->assertSame([['connection']], FakeFunctions::calls('ftp_close'));
    }

    public function testSSLPassiveConnection()
    {
        $ftp = $this->ftp(['ftp_ssl_connect' => 'ssl'], ['sslConnect' => true, 'passiveMode' => true]);

        $this->assertSame([], FakeFunctions::calls('ftp_connect'));
        $this->assertSame([['ssl', true]], FakeFunctions::calls('ftp_pasv'));
    }

    public function testDefaultConfiguration()
    {
        FakeFunctions::start(['ftp_connect' => 'connection', 'ftp_ssl_connect' => 'connection', 'ftp_login' => true, 'ftp_pasv' => true, 'ftp_close' => true]);

        $this->assertInstanceOf(FTP::class, new FTP);
    }

    public function testDifferentConnection()
    {
        $new = $this->ftp()->new(['host' => 'other.example.com'] + self::config);

        $this->assertInstanceOf(FTP::class, $new);
        $this->assertSame('other.example.com', FakeFunctions::calls('ftp_connect')[1][0]);
    }

    public function testConnectionFail()
    {
        $this->assertThrows(Exception\IOException::class, function(){ $this->ftp(['ftp_connect' => false]); });
        $this->assertThrows(Exception\IOException::class, function(){ $this->ftp(['ftp_login'   => false]); });
    }

    /**
     * @dataProvider operations
     */
    public function testOperations($function, $method, $parameters, $expected, $exception)
    {
        $ftp = $this->ftp([$function => true]);

        $this->assertTrue($ftp->$method(...$parameters));
        $this->assertSame([array_merge(['connection'], $expected)], FakeFunctions::calls($function));

        if( $exception === NULL )
        {
            return;
        }

        $ftp = $this->ftp([$function => false]);

        $this->assertThrows($exception, function() use($ftp, $method, $parameters){ $ftp->$method(...$parameters); });
    }

    public function operations()
    {
        return
        [
            ['ftp_mkdir' , 'createFolder', ['a']               , ['a']                      , Exception\FolderAllreadyException::class],
            ['ftp_rmdir' , 'deleteFolder', ['a']               , ['a']                      , Exception\FolderNotFoundException::class],
            ['ftp_chdir' , 'changeFolder', ['a']               , ['a']                      , Exception\FolderChangeDirException::class],
            ['ftp_rename', 'rename'      , ['a', 'b']          , ['a', 'b']                 , Exception\FolderChangeNameException::class],
            ['ftp_delete', 'deleteFile'  , ['a.txt']           , ['a.txt']                  , Exception\FileNotFoundException::class],
            ['ftp_chmod' , 'permission'  , ['a.txt', 0644]     , [0644, 'a.txt']            , Exception\IOException::class],
            ['ftp_put'   , 'upload'      , ['l', 'r', 'ascii'] , ['r', 'l', self::mode('ASCII')] , Exception\FileRemoteUploadException::class],
            ['ftp_get'   , 'download'    , ['r', 'l', 'binary'], ['l', 'r', self::mode('BINARY')], Exception\FileRemoteDownloadException::class]
        ];
    }

    protected static function mode(string $type) : int
    {
        return $type === 'ASCII' ? 1 : 2;
    }

    public function testFiles()
    {
        $ftp = $this->ftp(['ftp_nlist' => ['.', '..', 'folder', 'a.txt', 'b.php']]);

        $this->assertSame(['folder', 'a.txt', 'b.php'], $ftp->files('/'));
        $this->assertSame(['b.php'], $ftp->files('/', 'php'));
        $this->assertSame(['folder'], $ftp->files('/', 'dir'));
        $this->assertSame([], $ftp->files('/', 'zip'));

        $this->assertSame([], $this->ftp(['ftp_nlist' => false])->files('/'));
    }

    public function testFileSize()
    {
        $ftp = $this->ftp(['ftp_size' => 1024 * 1024, 'ftp_nlist' => []]);

        $this->assertEquals(1048576, $ftp->fileSize('a.txt'));
        $this->assertEquals(1024   , $ftp->fileSize('a.txt', 'kb'));
        $this->assertEquals(1      , $ftp->fileSize('a.txt', 'mb'));
        $this->assertEquals(0.001  , $ftp->fileSize('a.txt', 'gb', 3));
        $this->assertEquals(1048576, $ftp->fileSize('folder'));
    }

    public function testFolderSize()
    {
        $sizes = ['folder/a.txt' => 10, 'folder/b.txt' => 20, 'folder' => 0];

        $ftp = $this->ftp
        ([
            'ftp_nlist' => ['a.txt', 'b.txt'], 
            'ftp_size'  => function($connect, $path) use($sizes){ return $sizes[$path]; }
        ]);

        $this->assertEquals(30, $ftp->fileSize('folder'));
    }
}
