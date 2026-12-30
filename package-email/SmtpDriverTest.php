<?php namespace ZN\Email;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN\Email\Drivers', 
[
    'stream_socket_client'        => '$address, &$errno = NULL, &$error = NULL, $timeout = NULL, $flags = STREAM_CLIENT_CONNECT, $context = NULL',
    'stream_socket_enable_crypto' => '$stream, $enable, $method = NULL',
    'fsockopen'                   => '$host, $port = -1, &$errno = NULL, &$error = NULL, $timeout = NULL'
]);

/**
 * Talks to one end of a local socket pair, the other end plays the server.
 */
class SmtpDriverTest extends \PHPUnit\Framework\TestCase
{
    use InaccessibleMembers;

    const settings = 
    [
        'host'        => 'smtp.example.com',
        'user'        => 'user',
        'password'    => 'password',
        'from'        => 'from@example.com',
        'port'        => 465,
        'encoding'    => '8bit',
        'timeout'     => 2,
        'authLogin'   => true,
        'encode'      => 'ssl',
        'tos'         => ['to@example.com' => 'To'],
        'commandLine' => "\r\n"
    ];

    const session = 
    [
        '220 ready', "250-smtp.example.com\r\n250 AUTH LOGIN", '334 user', '334 password', '235 authenticated', 
        '250 from', '250 to', '354 data', '250 queued', '221 bye'
    ];

    protected $server;

    protected function tearDown() : void
    {
        FakeFunctions::stop();
    }

    protected function connect(array $responses, array $fakes = [])
    {
        [$client, $this->server] = stream_socket_pair
        (
            DIRECTORY_SEPARATOR === '\\' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0
        );

        stream_set_timeout($this->server, 2);

        fwrite($this->server, implode("\r\n", $responses) . "\r\n");

        FakeFunctions::start($fakes + ['stream_socket_client' => $client]);
    }

    protected function send(array $responses, array $settings = [], array $fakes = [])
    {
        $this->connect($responses, $fakes);

        return (new Drivers\SmtpDriver)->send('to@example.com', 'Subject', "Hello\n.dot", "X-Test: 1\n\n", $settings + self::settings);
    }

    protected function received() : array
    {
        stream_socket_shutdown($this->server, STREAM_SHUT_WR);
        stream_set_blocking($this->server, false);

        return explode("\r\n", trim(stream_get_contents($this->server)));
    }

    protected function assertSendFails(string $exception, array $responses, array $settings = [], array $fakes = [])
    {
        try
        {
            $this->send($responses, $settings, $fakes);
        }
        catch( \Exception $e )
        {
            $this->assertInstanceOf($exception, $e);

            return;
        }

        $this->fail($exception . ' was not thrown.');
    }

    public function testSend()
    {
        $this->assertTrue($this->send(self::session));

        $this->assertSame('ssl://smtp.example.com:465', FakeFunctions::calls('stream_socket_client')[0][0]);

        $received = $this->received();

        $this->assertStringStartsWith('EHLO ', $received[0]);

        $this->assertSame
        (
            [
                'AUTH LOGIN', base64_encode('user'), base64_encode('password'), 'MAIL FROM:<from@example.com>', 'RCPT TO:<to@example.com>', 
                'DATA', "X-Test: 1\n\nHello\n..dot", '.', 'QUIT'
            ], 
            array_slice($received, 1)
        );
    }

    public function testSendWithoutAuthentication()
    {
        $session = ['220 ready', '250 hello', '250 from', '250 to', '250 cc', '250 bcc', '354 data', '250 queued', '250 reset'];

        $this->assertTrue($this->send($session, 
        [
            'authLogin' => false, 
            'encoding'  => '7bit', 
            'encode'    => '', 
            'dsn'       => true, 
            'keepAlive' => true,
            'cc'        => ['cc@example.com'  => 'Cc'],
            'bcc'       => ['bcc@example.com' => 'Bcc']
        ]));

        $this->assertSame('smtp.example.com:465', FakeFunctions::calls('stream_socket_client')[0][0]);

        $received = $this->received();

        $this->assertStringStartsWith('HELO ', $received[0]);
        $this->assertContains('RCPT TO:<to@example.com> NOTIFY=SUCCESS,DELAY,FAILURE ORCPT=rfc822;to@example.com', $received);
        $this->assertContains('RCPT TO:<cc@example.com> NOTIFY=SUCCESS,DELAY,FAILURE ORCPT=rfc822;cc@example.com', $received);
        $this->assertContains('RCPT TO:<bcc@example.com> NOTIFY=SUCCESS,DELAY,FAILURE ORCPT=rfc822;bcc@example.com', $received);
        $this->assertSame('RSET', end($received));
    }

    public function testAlreadyAuthenticated()
    {
        $session = self::session;

        array_splice($session, 2, 3, ['503 already authenticated']);

        $this->assertTrue($this->send($session));
    }

    public function testTLS()
    {
        $session = self::session;

        array_splice($session, 1, 0, ['250 hello', '220 start']);

        $this->assertTrue($this->send($session, ['encode' => 'tls', 'port' => 587], ['stream_socket_enable_crypto' => true]));

        $this->assertSame('STARTTLS', $this->received()[1]);

        $this->assertSendFails(Exception\SMTPConnectException::class, array_merge(array_slice($session, 0, 3), ['454 failed']), ['encode' => 'tls'], 
        [
            'stream_socket_enable_crypto' => false
        ]);
    }

    public function testAuthenticationErrors()
    {
        $hello = ['220 ready', '250 hello'];

        $this->assertSendFails(Exception\SMTPEmptyUserPasswordException::class, $hello, ['user' => '', 'password' => '']);
        $this->assertSendFails(Exception\SMTPFailedLoginException::class  , array_merge($hello, ['500 error']));
        $this->assertSendFails(Exception\SMTPAuthException::class         , array_merge($hello, ['334 user', '500 error']));
        $this->assertSendFails(Exception\SMTPAuthPasswordException::class , array_merge($hello, ['334 user', '334 password', '535 error']));
    }

    public function testServerErrors()
    {
        $this->assertSendFails(Exception\SMTPConnectException::class, ['220 ready', '500 error']);
        $this->assertSendFails(Exception\SMTPConnectException::class, array_merge(array_slice(self::session, 0, 5), ['550 rejected']));
        $this->assertSendFails(Exception\SMTPConnectException::class, array_merge(array_slice(self::session, 0, 8), ['554 not queued']));
        $this->assertSendFails(Exception\SMTPEmptyHostNameException::class, ['220 ready', '250 hello'], ['host' => '']);
    }

    public function testSocketWithoutSSL()
    {
        $this->connect(['220 ready']);

        FakeFunctions::start(['fsockopen' => $this->server]);

        $driver = new Drivers\SmtpDriver('', '', '', '', self::settings);

        \Closure::bind(function() use($driver){ $driver->socketSSLWithoutConnection($errno, $error); }, NULL, Drivers\SmtpDriver::class)();

        $this->assertSame($this->server, $this->getProperty($driver, 'connect'));

        FakeFunctions::start(['fsockopen' => false]);

        $this->expectException(Exception\SMTPConnectException::class);

        \Closure::bind(function() use($driver){ $driver->socketSSLWithoutConnection($errno, $error); }, NULL, Drivers\SmtpDriver::class)();
    }
}
