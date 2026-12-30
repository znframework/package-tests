<?php namespace ZN\Protection;

use Json;

class JsonErrorTest extends ProtectionExtends
{
    public function testError()
    {
        Json::check('{"foo""Foo","bar":"Bar"}');

        # PHP 8.6 adds the location of the error.
        $this->assertStringStartsWith('Syntax error', Json::error());
    }

    public function testErrno()
    {
        Json::check('{"foo""Foo","bar":"Bar"}');

        $this->assertEquals(4, Json::errno());
    }
}