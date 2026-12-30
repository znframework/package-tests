<?php namespace ZN;

use ZN\Routing\Filter;
use ZN\Routing\Route;
use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN', ['header']);

class RouteFilterTest extends ZerocoreExtends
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
        FakeFunctions::stop();

        $this->restoreStatics();

        $_SERVER = $this->server; $_POST = [];
    }

    /**
     * Runs the filter for the active page.
     */
    protected function filter(string $filter, $value, $redirect = 'Home/invalid') : array
    {
        FakeFunctions::start(['header' => NULL]);

        new Filter
        (
            $filter, 
            [$filter . 's' => [CURRENT_CFURI => [$filter => $value]], 'redirects' => [CURRENT_CFURI => ['redirect' => $redirect]]], 
            ['requestMethods' => ['page' => 'Home/page']]
        );

        return array_map(function($call){ return $call[0]; }, FakeFunctions::calls('header'));
    }

    protected function assertRedirected(string $page, array $headers)
    {
        $this->assertStringStartsWith('Location: ', $headers[0] ?? '');
        $this->assertStringEndsWith($page, $headers[0]);
    }

    public function testAnotherPageIsNotFiltered()
    {
        new Filter('ajax', ['ajaxs' => ['another/page' => ['ajax' => true]]], []);
        new Filter('ajax', [], []);
        new Filter('unknown', ['unknowns' => [CURRENT_CFURI => ['unknown' => true]]], []);

        $this->assertSame([], FakeFunctions::calls('header'));
    }

    public function testAjax()
    {
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);

        $this->assertRedirected('Home/invalid', $this->filter('ajax', true));

        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

        $this->assertSame([], $this->filter('ajax', true));
    }

    public function testMethod()
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->assertRedirected('Home/invalid', $this->filter('method', ['post']));
        $this->assertSame([], $this->filter('method', ['post', 'get']));

        # The page in the configuration is used.
        $this->assertRedirected('Home/page', $this->filter('method', ['post'], NULL));
    }

    public function testCsrf()
    {
        $_SESSION['token'] = 'abc'; 
        
        $_POST['token'] = 'xyz';

        $this->assertRedirected('Home/invalid', $this->filter('csrf', 'post'));

        $_POST['token'] = 'abc';

        $this->assertSame([], $this->filter('csrf', 'post'));
    }

    public function testCallback()
    {
        $called = 0;

        $this->filter('callback', function() use(&$called){ $called++; });

        $this->assertSame(1, $called);
    }

    public function testUsable()
    {
        $_SERVER['REQUEST_URI'] = '/' . BASE_DIR . CURRENT_CFURI;

        $this->assertRedirected('Home/invalid', $this->filter('usable', false));
        $this->assertSame([], $this->filter('usable', true));
    }

    public function testRestore()
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $this->assertSame([], $this->filter('restore', ['ips' => ['127.0.0.1'], 'uri' => 'Home/restore']));
        $this->assertRedirected('Home/restore', $this->filter('restore', ['ips' => ['10.0.0.1'], 'uri' => 'Home/restore']));
        $this->assertRedirected('Home/invalid', $this->filter('restore', ['ips' => '10.0.0.1', 'uri' => NULL]));
    }

    public function testPropertyCreator()
    {
        $route = new class
        {
            use Routing\PropertyCreatorTrait;

            public $filters = [];
        };

        $this->assertSame($route, $route->ajax()->Method('post'));
        $this->assertSame(['ajax' => true, 'method' => 'post'], $route->filters);
    }

    public function testRedirectShow404()
    {
        $route = $this->withoutConstructor(Route::class, ['getConfig' => ['show404' => 'Home/s404']]);

        $route->redirectShow404('unknown');

        $this->assertRedirected('Home/s404', array_column(FakeFunctions::calls('header'), 0));
    }

    public function testSpecialPattern()
    {
        $route = $this->withoutConstructor(Route::class, ['route' => 'user-:name', 'routes' => []]);

        $this->invoke($route, 'changeRouteURI', 'user/profile', ['patternType' => 'special']);

        $this->assertArrayHasKey('user-:name', $this->getProperty($route, 'routes')['changeUri']);
        $this->assertNull($this->getProperty($route, 'route'));
    }
}
