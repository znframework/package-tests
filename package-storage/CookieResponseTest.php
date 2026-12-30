<?php namespace ZN\Storage;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN\Storage', ['setcookie']);

class CookieResponseTest extends \PHPUnit\Framework\TestCase
{
    use InaccessibleMembers;

    protected $cookies;

    public function setUp() : void
    {
        $this->cookies = $_COOKIE;
    }

    public function tearDown() : void
    {
        FakeFunctions::stop();

        $_COOKIE = $this->cookies;
    }

    public function testInsert()
    {
        FakeFunctions::start(['setcookie' => true]);

        $cookie = new Cookie;

        $this->setProperty($cookie, 'config', ['regenerate' => false, 'encode' => false] + $this->getProperty($cookie, 'config'));

        $this->assertTrue($cookie->path('/example')->domain('example.com')->insert('name', ['a' => 1], 60));

        [$name, $value, $time, $path, $domain] = FakeFunctions::calls('setcookie')[0];

        $this->assertSame(['name', '{"a":1}', '/example', 'example.com'], [$name, $value, $path, $domain]);
        $this->assertEqualsWithDelta(time() + 60, $time, 5);

        # Settings are used only once.
        $this->assertNull($this->getProperty($cookie, 'path'));
        $this->assertNull($this->getProperty($cookie, 'domain'));
    }

    public function testNotSent()
    {
        FakeFunctions::start(['setcookie' => false]);

        $this->expectException(Exception\SetcookieException::class);

        (new Cookie)->insert('name', 'value');
    }

    public function testDeleteAll()
    {
        FakeFunctions::start(['setcookie' => true]);

        $_COOKIE = ['a' => 1, 'b' => 2];

        $this->assertTrue((new Cookie)->deleteAll());
        $this->assertSame(['a', 'b'], array_column(FakeFunctions::calls('setcookie'), 0));
        $this->assertFalse((new Cookie)->deleteAll());
    }
}
