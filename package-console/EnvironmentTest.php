<?php namespace ZN\Console;

class EnvironmentTest extends ConsoleExtends
{
    protected $content;

    protected function setUp() : void
    {
        $this->content = is_file(Environment::env) ? file_get_contents(Environment::env) : NULL;

        file_put_contents(Environment::env, '');
    }

    protected function tearDown() : void
    {
        $this->content === NULL ? unlink(Environment::env) : file_put_contents(Environment::env, $this->content);
    }

    public function testExport()
    {
        new Environment('KEY', ['value']);
        new Environment('OTHER', []);

        $this->assertSame('value', Environment::export('KEY'));
        $this->assertSame('', Environment::export('OTHER'));
        $this->assertSame('', Environment::export('UNKNOWN'));
    }

    public function testOverwrite()
    {
        new Environment('KEY', ['value']);
        new Environment('KEY', ['new']);

        $this->assertSame('new', Environment::export('KEY'));
    }
}
