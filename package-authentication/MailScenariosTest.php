<?php namespace ZN\Authentication;

use DB;
use DBForge;
use ZN\Singleton;
use ZN\Test\FakeMailer;
use ZN\Test\InaccessibleMembers;

/**
 * Tests the processes that send e-mails without a mail server.
 */
class MailScenariosTest extends AuthenticationExtends
{
    use InaccessibleMembers;

    const table = 'mailaccounts';

    protected $mailer, $singletons, $requestUri;

    public function setUp() : void
    {
        DBForge::createTable('IF NOT EXISTS ' . self::table,
        [
            'username'     => [DB::varchar(255)],
            'password'     => [DB::varchar(255)],
            'email'        => [DB::varchar(255)],
            'active'       => [DB::int(1)],
            'banned'       => [DB::int(1)],
            'activation'   => [DB::int(1)],
            'verification' => [DB::varchar(20)]
        ]);

        $this->singletons = $this->getProperty(Singleton::class, 'singleton');
        $this->requestUri = $_SERVER['REQUEST_URI'] ?? NULL;
        $this->mailer     = new FakeMailer;

        $this->setProperty(Singleton::class, 'singleton', ['ZN\Email\Sender' => $this->mailer] + (array) $this->singletons);

        Properties::$parameters = [];
    }

    public function tearDown() : void
    {
        DBForge::dropTable(self::table);

        $this->setProperty(Singleton::class, 'singleton', $this->singletons);

        $_SERVER['REQUEST_URI'] = $this->requestUri;

        Properties::$parameters = [];
    }

    protected function make(string $class, array $columns = [])
    {
        $instance = new $class;

        $columns += ['tableName' => self::table, 'emailColumn' => 'email', 'otherLoginColumns' => []];

        foreach( $columns as $name => $value )
        {
            $this->setProperty($instance, $name, $value);
        }

        return $instance;
    }

    protected function insert(array $row = [])
    {
        DB::insert(self::table, $row +
        [
            'username'     => 'member',
            'password'     => 'old',
            'email'        => 'member@znframework.com',
            'active'       => 0,
            'banned'       => 0,
            'activation'   => 0,
            'verification' => 'x89'
        ]);
    }

    protected function row(string $username = 'member')
    {
        return DB::where('username', $username)->get(self::table)->row();
    }

    public function testForgotPasswordBefore()
    {
        $this->insert();

        $forgot = $this->make(ForgotPassword::class);

        $this->assertTrue($forgot->do('member@znframework.com', 'password/change'));
        $this->assertEquals('Your password has been sent to your email.', Properties::$success);
        $this->assertSame([['member@znframework.com', 'member@znframework.com']], $this->mailer->sent('receiver'));
        $this->assertSame([['robot@znframework.com', 'ZN Test']], $this->mailer->sent('sender'));

        $password = $this->row()->password;

        $this->assertNotEquals('old', $password);
        $this->assertPattern
        (
            '~password/change/' . $this->segment('member') . '/[a-f0-9]{64}' . $this->segment($password) . '~', 
            $this->mailer->sent('content')[0][0]
        );
    }

    public function testForgotPasswordAfter()
    {
        $this->insert();

        $forgot = $this->make(ForgotPassword::class);

        $forgot->email('member@znframework.com');
        $forgot->returnLink('https://example.com/change');
        $forgot->passwordChangeProcess('after');
        $forgot->setEmailTemplate('{user}|{url}', 'Subject');

        $this->assertTrue($forgot->do());

        # The password is not changed until the link is opened.
        $this->assertEquals('old', $this->row()->password);
        $this->assertSame([['Subject']], $this->mailer->sent('subject'));

        [$user, $url] = explode('|', $this->mailer->sent('content')[0][0]);

        $this->assertEquals('member', $user);
        $this->assertStringStartsWith('https://example.com/change/', $url);

        $_SERVER['REQUEST_URI'] = '/' . BASE_DIR . 'change/' . substr($url, strlen('https://example.com/change/'));

        $this->assertTrue($forgot->passwordChangeComplete('home'));

        $password = $this->row()->password;

        $this->assertStringEndsWith($this->segment($password), $url);

        # The link can only be used once.
        DB::where('username', 'member')->update(self::table, ['password' => 'other']);

        $this->assertFalse($forgot->passwordChangeComplete('home'));
        $this->assertEquals('other', $this->row()->password);
    }

    public function testInvalidPasswordChangeLinks()
    {
        $this->insert();

        $forgot = $this->make(ForgotPassword::class);

        $links =
        [
            'without signature' => base64_encode('member') . '/' . base64_encode('new'),
            'wrong signature'   => $this->segment('member') . '/' . str_repeat('a', 64) . $this->segment('new'),
            'without password'  => $this->segment('member') . '/' . str_repeat('a', 64),
            'unknown user'      => $this->segment('nobody') . '/' . str_repeat('a', 64) . $this->segment('new')
        ];

        foreach( $links as $type => $segments )
        {
            Properties::$error = NULL;

            $_SERVER['REQUEST_URI'] = '/' . BASE_DIR . 'change/' . $segments;

            $this->assertFalse($forgot->passwordChangeComplete('home'), $type);
            $this->assertEquals('You are not registered on the system or your username is incorrect!', Properties::$error, $type);
            $this->assertEquals('old', $this->row()->password, $type);
        }
    }

    protected function segment(string $data) : string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    protected function assertPattern(string $pattern, string $string)
    {
        $this->assertSame(1, preg_match($pattern, $string), $string);
    }

    public function testForgotPasswordByUsername()
    {
        $this->insert(['username' => 'member@znframework.com']);

        $forgot = $this->make(ForgotPassword::class, ['emailColumn' => '']);

        $this->assertTrue($forgot->do('member@znframework.com', 'password/change'));
        $this->assertNotEquals('old', $this->row('member@znframework.com')->password);
    }

    public function testForgotPasswordVerification()
    {
        $this->insert();

        $forgot = $this->make(ForgotPassword::class, ['verificationColumn' => 'verification']);

        $this->assertFalse($forgot->do('member@znframework.com', 'password/change'));
        $this->assertEquals('Verification code or email information is wrong!', Properties::$error);
        $this->assertSame([], $this->mailer->calls);

        $forgot->verification('x89');

        $this->assertTrue($forgot->do('member@znframework.com', 'password/change'));
    }

    public function testForgotPasswordCouldNotBeSent()
    {
        $this->insert();

        $this->mailer->status = false;

        $this->assertFalse($this->make(ForgotPassword::class)->do('member@znframework.com', 'password/change'));
        $this->assertEquals('old', $this->row()->password);
    }

    public function testRegisterActivation()
    {
        $register = $this->make(Register::class, ['activationColumn' => 'activation']);

        $this->assertTrue($register->do
        ([
            'username'   => 'member',
            'password'   => '1234',
            'email'      => 'member@znframework.com',
            'activation' => 0

        ], false, 'account/activation'));

        $this->assertSame([['member@znframework.com', 'member@znframework.com']], $this->mailer->sent('receiver'));
        $this->assertStringContainsString('account/activation/', $this->mailer->sent('content')[0][0]);

        $password = $this->row()->password;

        # Wrong password
        $_SERVER['REQUEST_URI'] = '/' . BASE_DIR . 'account/activation/user/member/pass/wrong';

        $this->assertFalse($register->activationComplete());
        $this->assertEquals(0, $this->row()->activation);

        # The password is read from the link.
        $_SERVER['REQUEST_URI'] = '/' . BASE_DIR . 'account/activation/user/member/pass/' . $password;

        $this->assertTrue($register->activationComplete());
        $this->assertEquals(1, $this->row()->activation);
    }

    public function testActivationCompleteWithDecryptor()
    {
        $this->insert();

        $_SERVER['REQUEST_URI'] = '/' . BASE_DIR . 'account/activation/user/member';

        $register = $this->make(Register::class, ['activationColumn' => 'activation']);

        $this->assertTrue($register->activationComplete('user', function(){ return 'old'; }));
        $this->assertEquals(1, $this->row()->activation);
    }

    public function testActivationEmailErrors()
    {
        $register = $this->make(Register::class, ['activationColumn' => 'activation']);

        $this->insert();

        try
        {
            $register->resendActivationEmail('member', 'https://example.com/activation');

            $this->fail('The username is not an e-mail address.');
        }
        catch( Exception\InvalidEmailException $e )
        {
            $this->assertStringContainsString('member', $e->getMessage());
        }

        $this->insert(['username' => 'member@znframework.com']);

        $this->assertTrue($register->resendActivationEmail('member@znframework.com', 'https://example.com/activation'));

        $this->mailer->status = false;

        $this->assertFalse($register->resendActivationEmail('member@znframework.com', 'https://example.com/activation'));
    }

    public function testSendEmail()
    {
        $this->insert();
        $this->insert(['username' => 'other@znframework.com', 'email' => '']);
        $this->insert(['username' => 'invalid', 'email' => 'invalid']);
        $this->insert(['username' => 'banned' , 'email' => 'banned@znframework.com', 'banned' => 1]);

        $send = $this->make(SendEmail::class, ['bannedColumn' => 'banned']);

        $send->attachment('robots.txt');
        $send->send('Subject', 'Body', 1);

        $this->assertSame
        (
            [['member@znframework.com', 'member'], ['other@znframework.com', 'other@znframework.com']], 
            $this->mailer->sent('bcc')
        );

        # One e-mail is sent for each group.
        $this->assertCount(3, $this->mailer->sent('send'));
        $this->assertSame(['Subject', 'Body'], $this->mailer->sent('send')[0]);
        $this->assertSame([['robots.txt', NULL, NULL, NULL]], $this->mailer->sent('attachment'));

        $this->assertFalse($this->make(SendEmail::class, ['usernameColumn' => ''])->send('Subject', 'Body'));
    }

    public function testLogoutChangesActiveColumn()
    {
        $this->insert(['active' => 1]);

        $logout = $this->make(Logout::class, ['activeColumn' => 'active']);

        $this->invoke($logout, 'setUserStatePassive', 'member');

        $this->assertEquals(0, $this->row()->active);
    }
}
