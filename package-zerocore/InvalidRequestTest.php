<?php namespace ZN;

use ZN\Test\FakeFunctions;
use ZN\Inclusion\Project\View;
use ZN\ErrorHandling\Exceptions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN', ['header']);

class InvalidRequestTest extends ZerocoreExtends
{
    use InaccessibleMembers;

    protected $server;

    public function setUp() : void
    {
        $this->server = $_SERVER;

        $this->keepConfig();

        FakeFunctions::start(['header' => NULL]);
    }

    public function tearDown() : void
    {
        $this->restoreStatics();

        FakeFunctions::stop();

        $_SERVER = $this->server;
    }

    /**
     * Returns whether the request has been redirected.
     */
    protected function isRedirected(string $type, bool $comparison, $methods, string $requestMethod) : bool
    {
        FakeFunctions::start(['header' => NULL]);

        $_SERVER['REQUEST_METHOD'] = $requestMethod;

        Config::routing('requestMethods', ['page' => 'invalid/request', $type => [CURRENT_CFPATH => $methods]]);

        In::invalidRequest($type, $comparison);

        return strpos(json_encode(FakeFunctions::calls('header'), JSON_UNESCAPED_SLASHES), 'invalid/request') !== false;
    }

    public function testDisallowMethods()
    {
        $this->assertTrue($this->isRedirected('disallowMethods', true, ['get', 'post'], 'POST'));
        $this->assertTrue($this->isRedirected('disallowMethods', true, 'POST', 'POST'));
        $this->assertFalse($this->isRedirected('disallowMethods', true, ['post'], 'GET'));
    }

    public function testAllowMethods()
    {
        $this->assertTrue($this->isRedirected('allowMethods', false, ['post'], 'GET'));
        $this->assertFalse($this->isRedirected('allowMethods', false, ['post'], 'POST'));
        $this->assertFalse($this->isRedirected('allowMethods', false, ['POST'], 'POST'));
    }

    public function testWithoutRestriction()
    {
        Config::routing('requestMethods', ['page' => 'invalid/request']);

        In::invalidRequest('allowMethods', false);

        $this->assertSame([], FakeFunctions::calls('header'));
    }

    public function testImportPrefixes()
    {
        foreach( ['page', 'view', 'cview', 'template', 'something', 'script', 'style', 'font', 'theme', 'plugin'] as $method )
        {
            $this->assertTrue($this->isImportMethod($method . ':file'), $method);
        }

        $this->assertFalse($this->isImportMethod('other:file'));
    }

    protected function isImportMethod(string $parameter) : bool
    {
        return \Closure::bind(static function() use($parameter)
        {
            return static::isImportMethod($parameter, $match);

        }, NULL, View::class)();
    }

    public function testExceptionToString()
    {
        $level = ob_get_level(); ob_start();

        $output = (string) new Exceptions('Exception Message');

        while( ob_get_level() > $level ) $output .= ob_get_clean();
        while( ob_get_level() < $level ) ob_start();

        $this->assertStringContainsString('Exception Message', $output);
    }
}
