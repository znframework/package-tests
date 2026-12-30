<?php namespace ZN\Remote;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN\Remote', 
[
    'ssh2_connect', 'ssh2_auth_password', 'ssh2_exec', 'ssh2_scp_send', 'ssh2_scp_recv', 'ssh2_sftp_mkdir', 
    'ssh2_sftp_rmdir', 'ssh2_sftp_rename', 'ssh2_sftp_unlink', 'ssh2_sftp_chmod'
]);

class SSHTest extends \PHPUnit\Framework\TestCase
{
    use InaccessibleMembers;

    const config = 
    [
        'host'      => 'ssh.example.com',
        'port'      => 22,
        'user'      => 'user',
        'password'  => 'password',
        'methods'   => [],
        'callbacks' => []
    ];

    protected function ssh(array $fakes = [], array $config = []) : SSH
    {
        FakeFunctions::start($fakes + ['ssh2_connect' => 'connection', 'ssh2_auth_password' => true, 'ssh2_exec' => true]);

        // The constructor requires the ssh2 extension.
        $this->ssh = $this->withoutConstructor(SSH::class);

        return $this->invoke($this->ssh, '_connect', $config + self::config);
    }

    protected $ssh;

    protected function tearDown() : void
    {
        $this->ssh = NULL;

        FakeFunctions::stop();
    }

    public function testExtensionNotLoaded()
    {
        if( function_exists('ssh2_connect') )
        {
            $this->markTestSkipped('The ssh2 extension is loaded.');
        }

        $this->expectException(\ZN\Exception::class);

        new SSH(self::config);
    }

    public function testConnection()
    {
        $this->ssh();

        $this->assertSame([['ssh.example.com', 22]], FakeFunctions::calls('ssh2_connect'));
        $this->assertSame([['connection', 'user', 'password']], FakeFunctions::calls('ssh2_auth_password'));

        $this->ssh([], ['methods' => ['a'], 'user' => '']);

        $this->assertSame([['ssh.example.com', 22, ['a']]], FakeFunctions::calls('ssh2_connect'));
        $this->assertSame([], FakeFunctions::calls('ssh2_auth_password'));

        $this->ssh([], ['methods' => ['a'], 'callbacks' => ['b']]);

        $this->assertSame([['ssh.example.com', 22, ['a'], ['b']]], FakeFunctions::calls('ssh2_connect'));
    }

    public function testConnectionFail()
    {
        $this->expectException(Exception\ConnectionErrorException::class);

        $this->ssh(['ssh2_connect' => false]);
    }

    public function testLoginFail()
    {
        $this->expectException(Exception\LoginErrorException::class);

        $this->ssh(['ssh2_auth_password' => false]);
    }

    public function testRunAndOutput()
    {
        $ssh = $this->ssh(['ssh2_exec' => function($connect, $command)
        {
            $stream = fopen('php://memory', 'w+');

            fwrite($stream, 'output of ' . $command);
            rewind($stream);

            return $stream;
        }]);

        $ssh->command('ls')->command('-la')->run();

        $this->assertSame('output of ls -la', $ssh->output());

        $ssh->command('ls /home/')->run();

        $this->assertSame('output of ls /home/', $ssh->output());

        $ssh->run('pwd');

        $this->assertSame('output of pwd', $ssh->output(3));
    }

    public function testClose()
    {
        $ssh = $this->ssh();

        $this->assertTrue($this->invoke($ssh, '_close'));
        $this->assertSame([['connection', 'exit']], FakeFunctions::calls('ssh2_exec'));
        $this->assertFalse($this->invoke($ssh, '_close'));
        $this->assertFalse($ssh->run('ls'));
    }

    /**
     * @dataProvider operations
     */
    public function testOperations($function, $method, $parameters, $expected, $exception)
    {
        $this->assertTrue($this->ssh([$function => true])->$method(...$parameters));
        $this->assertSame([array_merge(['connection'], $expected)], FakeFunctions::calls($function));

        $ssh = $this->ssh([$function => false]);

        if( $exception === NULL )
        {
            $this->assertFalse($ssh->$method(...$parameters));

            return;
        }

        $this->expectException($exception);

        $ssh->$method(...$parameters);
    }

    public function operations()
    {
        return
        [
            ['ssh2_scp_send'   , 'upload'      , ['l', 'r']     , ['l', 'r']       , Exception\FileRemoteUploadException::class],
            ['ssh2_scp_recv'   , 'download'    , ['r', 'l']     , ['r', 'l']       , Exception\FileRemoteDownloadException::class],
            ['ssh2_sftp_mkdir' , 'createFolder', ['a']          , ['a', 0777, true], Exception\FolderAllreadyException::class],
            ['ssh2_sftp_rmdir' , 'deleteFolder', ['a']          , ['a']            , Exception\FolderNotFoundException::class],
            ['ssh2_sftp_rename', 'rename'      , ['a', 'b']     , ['a', 'b']       , Exception\FolderChangeNameException::class],
            ['ssh2_sftp_unlink', 'deleteFile'  , ['a.txt']      , ['a.txt']        , Exception\FileNotFoundException::class],
            ['ssh2_sftp_chmod' , 'permission'  , ['a.txt', 0644], ['a.txt', 0644]  , NULL]
        ];
    }
}
