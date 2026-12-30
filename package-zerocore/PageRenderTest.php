<?php namespace ZN;

use ReflectionClass;
use ZN\Test\FakeFunctions;
use ZN\Inclusion\Properties;
use ZN\Inclusion\Project\Theme;
use ZN\Inclusion\Project\View;
use ZN\Inclusion\Project\Masterpage;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN', ['header']);

/**
 * Tests the classes that prepare the page.
 */
class PageRenderTest extends ZerocoreExtends
{
    use InaccessibleMembers;

    protected $server, $files = [];

    public function setUp() : void
    {
        $this->server = $_SERVER;

        $this->keepConfig();

        $this->keepStatics
        ([
            In::class                    => ['view', 'masterpage'],
            Theme::class                 => ['active'],
            View::class                  => ['data'],
            Masterpage::class            => ['data'],
            Properties::class            => ['parameters'],
            Inclusion\Masterpage::class  => ['settings']
        ]);

        In::$view = []; In::$masterpage = []; Theme::$active = NULL; View::$data = []; Masterpage::$data = []; Properties::$parameters = [];

        FakeFunctions::start(['header' => NULL]);
    }

    public function tearDown() : void
    {
        $this->restoreStatics();

        FakeFunctions::stop();

        $_SERVER = $this->server;

        foreach( $this->files as $file )
        {
            is_file($file) && unlink($file);
        }
    }

    protected function file(string $path, string $content) : string
    {
        is_dir(dirname($path)) || mkdir(dirname($path), 0755, true);

        file_put_contents($path, $content);

        return $this->files[] = $path;
    }

    protected function output(callable $callback) : string
    {
        ob_start();

        $callback();

        return ob_get_clean();
    }

    public function testMasterpageSettings()
    {
        $this->file(VIEWS_DIR . 'PageRender/body.wizard.php', '<main>{{ $view }}{{ $name }}</main>');
        $this->file(VIEWS_DIR . 'PageRender/head.wizard.php', '<meta name="first">');
        $this->file(VIEWS_DIR . 'PageRender/other.wizard.php', '<meta name="second">');

        $image = $this->file(FILES_DIR . 'pagerender.png', '');

        $masterpage = new Inclusion\Masterpage;

        $output = $this->output(function() use($masterpage, $image)
        {
            $masterpage->body('PageRender/body')
                       ->head(['PageRender/head', 'PageRender/other'])
                       ->title('Page Title')
                       ->meta(['name:description' => 'Old', 'http:refresh' => '5', 'property:og:type' => 'article', 'name:robots' => ['index', 'follow']])
                       ->attributes(['html' => ['lang' => 'en'], 'head' => [], 'body' => ['id' => 'page']])
                       ->content(['charset' => 'iso-8859-9', 'language' => 'en'])
                       ->bodyContent('Content')
                       ->headData
                       ([
                            'browserIcon'     => $image, 
                            'backgroundImage' => $image, 
                            'meta'            => ['name:description' => 'New']
                       ])
                       ->use(['name' => 'ZN']);
        });

        $this->assertStringContainsString('<html lang="en">', $output);
        $this->assertStringContainsString('<title>Page Title</title>', $output);
        $this->assertStringContainsString('charset=iso-8859-9', $output);
        $this->assertStringContainsString('<meta name="description" content="New">', $output);
        $this->assertStringContainsString('<meta http-equiv="refresh" content="5">', $output);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $output);
        $this->assertStringContainsString('<meta name="robots" content="index">' . EOL . '<meta name="robots" content="follow">', $output);
        $this->assertStringContainsString('<meta name="first">' . EOL . '<meta name="second">', $output);
        $this->assertStringContainsString('<link rel="shortcut icon" href="' . Request::getBaseURL($image) . '" />', $output);
        $this->assertStringContainsString('<body id="page" background="' . Request::getBaseURL($image) . '" bgproperties="fixed">', $output);
        $this->assertStringContainsString('<main>ContentZN</main>', $output);
    }

    public function testMasterpageWithoutBodyPage()
    {
        Config::set('Masterpage', ['bodyPage' => '', 'headPage' => 'PageRender/head', 'title' => '']);

        $this->file(VIEWS_DIR . 'PageRender/head.wizard.php', '<meta name="single">');

        $output = $this->output(function()
        {
            (new Inclusion\Masterpage)->bodyContent('Only Content')->use();
        });

        $this->assertStringContainsString('<meta name="single">', $output);
        $this->assertStringContainsString('Only Content', $output);
        $this->assertStringNotContainsString('<title>', $output);
    }

    public function testMasterpageLinks()
    {
        $masterpage = new Inclusion\Masterpage;

        $link = function($set, $head) use($masterpage)
        {
            return $this->invoke($masterpage, '_links', $set, $head, 'Script');
        };

        $this->assertFalse($link([], []));

        $first  = $this->file(THEMES_DIR . 'first.js', '');
        $second = $this->file(THEMES_DIR . 'second.js', '');
        $third  = $this->file(THEMES_DIR . 'third.js', '');

        $this->assertStringContainsString('first.js', $link(['Script' => 'first'], []));

        $output = $link(['Script' => ['second']], ['Script' => 'third']);

        $this->assertStringContainsString('second.js', $output);
        $this->assertStringContainsString('third.js', $output);
    }

    public function testTemplate()
    {
        $this->file(TEMPLATES_DIR . 'PageRender.wizard.php', 'Project {{ $name }}');
        $this->file(EXTERNAL_TEMPLATES_DIR . 'PageRenderExternal.wizard.php', 'External {{ $name }}');

        $this->assertSame('Project ZN' , Inclusion\Template::use('PageRender', ['name' => 'ZN'], true));
        $this->assertSame('External ZN', Inclusion\Template::use('PageRenderExternal', ['name' => 'ZN'], true));
        $this->assertFalse(Inclusion\Template::use('PageRenderUnknown', NULL, true));
    }

    public function testContainerView()
    {
        $this->file(CONTAINER_PROJECT_DIR . 'Views/PageRender/container.php', 'Container <?php echo $name ?>');

        $this->assertSame('Container ZN', Inclusion\View::container('PageRender/container', ['name' => 'ZN'], true));
        $this->assertSame('Container ZN', $this->output(function()
        { 
            Inclusion\View::container('PageRender/container', ['name' => 'ZN']);
        }));
    }

    public function testControllerView()
    {
        $this->file(VIEWS_DIR . CURRENT_CONTROLLER . '/pagerender.wizard.php', 'Controller View');

        $this->assertSame('Controller View', Inclusion\View::use('/pagerender', NULL, true));
    }

    public function testThemeView()
    {
        $this->file(VIEWS_DIR . 'Special/PageRender/theme.php', 'Special');
        $this->file(VIEWS_DIR . 'PageRender/theme.php', 'Default');

        $this->assertSame('Default', Inclusion\View::use('PageRender/theme', NULL, true));

        Theme::$active = 'Special/';

        $this->assertSame('Special', Inclusion\View::use('PageRender/theme', NULL, true));
    }

    public function testViewData()
    {
        $this->file(VIEWS_DIR . 'PageRender/data.wizard.php', '{{ $name }}');

        # Sent data
        View::title('Title')->name('ZN');

        $this->assertSame('Title', View::title());
        $this->assertFalse(View::unknown());
        $this->assertSame('ZN', (new View)->name());

        # Imported data
        View::content('view:PageRender/data', ['name' => 'Data']);

        $this->assertSame('Data', View::content());

        View::content('view:PageRender/data');

        $this->assertSame('ZN', View::content());
        $this->assertSame('ZN', View::get('PageRender/data', true));

        # If the file is not found, the value is assigned.
        View::content('view:PageRender/unknown');

        $this->assertSame('view:PageRender/unknown', View::content());
    }

    public function testRecursiveProperty()
    {
        Properties::recursive();

        $this->assertTrue(Properties::$parameters['recursive']);
    }

    public function testViewAutoload()
    {
        $wizard = $this->file(VIEWS_DIR . 'PageRender/auto.wizard.php', 'Wizard View');
        $view   = $this->file(VIEWS_DIR . 'PageRender/plain.php', 'Plain View');

        $render = function($wizard, $view)
        {
            return $this->output(function() use($wizard, $view){ Kernel::viewAutoload($wizard, $view); });
        };

        $this->assertSame('Wizard View', $render($wizard, 'unknown.php'));
        $this->assertSame('Plain View' , $render('unknown.wizard.php', $view));

        # Data of starting controllers opens the masterpage.
        In::$masterpage = [['title' => 'Starting']];

        $this->assertStringContainsString('<title>Starting</title>', $render('unknown.wizard.php', 'unknown.php'));

        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

        $this->assertSame('', $render($wizard, $view));
    }

    public function testViewPath()
    {
        Kernel::viewPathFinder('list', $view, $wizard);

        $this->assertSame(PAGES_DIR . CURRENT_CONTROLLER . '/list.wizard.php', $wizard);

        Config::set('Starting', 'viewNameType', 'file');

        Kernel::viewPathFinder('list', $view, $wizard);

        $this->assertSame(PAGES_DIR . CURRENT_CONTROLLER . '-list.php', $view);

        Kernel::viewPathFinder(CURRENT_COPEN_PAGE, $view, $wizard);

        $this->assertSame(PAGES_DIR . CURRENT_CONTROLLER . '.php', $view);
    }

    public function testInvalidPage()
    {
        $invalid = function(&$controller, &$function)
        {
            \Closure::bind(function() use(&$controller, &$function){ self::invalidControllerPath($controller, $function); }, NULL, Kernel::class)();
        };

        $controller = 'Unknown'; $function = 'main';

        Config::set('Routing', ['runWithoutRedirect' => '', 'show404' => 'Home/s404']);

        $invalid($controller, $function);

        $this->assertStringEndsWith('Home/s404', FakeFunctions::calls('header')[0][0]);

        Config::set('Routing', ['runWithoutRedirect' => '/s404']);

        $invalid($controller, $function);

        $this->assertSame('s404', $function);

        Config::set('Routing', ['runWithoutRedirect' => '', 'show404' => '']);

        $this->expectException(\Exception::class);

        $invalid($controller, $function);
    }

    public function testStartingFiles()
    {
        $this->file(AUTOLOAD_DIR . 'pagerender.php', '<?php function pageRenderStarting(){ return true; }');

        $this->invoke(Kernel::class, 'startingFileLoader', ['autoload' => ['recursive' => false]]);

        $this->assertTrue(\pageRenderStarting());
    }

    protected function controller(string $name, string $body)
    {
        $this->file(CONTROLLERS_DIR . $name . '.php', '<?php namespace Project\Controllers; class ' . $name . ' { public static $called = []; ' . $body . ' }');
    }

    public function testStartingController()
    {
        $this->controller('PageRenderStart', 'public function main(...$p){ self::$called[] = ["main", $p]; } public function run(...$p){ self::$called[] = ["run", $p]; } private function hidden(){}');

        $this->assertFalse(In::startingController('PageRenderUnknown'));

        Config::set('Starting', 'pagerender', 'PageRenderStart');

        In::startingConfig('pagerender');

        Config::set('Starting', 'pagerender2', ['PageRenderStart:run', 'PageRenderStart:main' => ['a', 'b']]);

        In::startingConfig('pagerender2');

        $this->assertSame([['main', []], ['run', []], ['main', ['a', 'b']]], \Project\Controllers\PageRenderStart::$called);

        $this->expectException(Exception::class);

        In::startingController('PageRenderStart:hidden');
    }

    public function testStartingControllerScope()
    {
        $body = 'public function main(){ self::$called[] = true; }';

        $this->controller('PageRenderExclude', 'const exclude = ["' . CURRENT_CFURI . '"]; ' . $body);
        $this->controller('PageRenderInclude', 'const include = ["another/page"]; ' . $body);

        $this->assertFalse(In::startingController('PageRenderExclude'));
        $this->assertFalse(In::startingController('PageRenderInclude'));
        $this->assertSame([], \Project\Controllers\PageRenderExclude::$called);
        $this->assertSame([], \Project\Controllers\PageRenderInclude::$called);
    }

    public function testDependencyInjection()
    {
        $this->controller('PageRenderInject', 'public function main(\ZN\Regex $regex, int $id = 0) : string { return ""; }');

        require_once CONTROLLERS_DIR . 'PageRenderInject.php';

        $class     = 'Project\Controllers\PageRenderInject';
        $reflector = new ReflectionClass($class);

        $this->assertSame([], In::resolvingDependencyInjections($reflector, $class, '__construct'));

        $parameters = In::resolvingDependencyInjections($reflector, $class, 'main', $type);

        $this->assertCount(1, $parameters);
        $this->assertInstanceOf(Regex::class, $parameters[0]);
        $this->assertSame($parameters[0], View::regex());
        $this->assertSame('string', $type);
    }

    public function testAllowedRequestMethod()
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        Config::set('Routing', 'requestMethods', ['page' => 'Home/invalid', 'disallowMethods' => ['another/page' => 'get'], 'allowMethods' => [CURRENT_CFURI => ['get']]]);

        In::invalidRequest('allowMethods', false);

        In::invalidRequest('disallowMethods', true);

        $this->assertSame([], FakeFunctions::calls('header'));
    }

    public function testRouteWithSpecialPattern()
    {
        # Routes of other tests are not included.
        $this->keepStatics([Singleton::class => ['singleton']]);
        $this->setProperty(Singleton::class, 'singleton', array_diff_key($this->getProperty(Singleton::class, 'singleton'), ['ZN\Routing\Route' => true]));
        $this->setProperty(Config::class, 'setConfigs', []);
        $this->setProperty(Config::class, 'config', ['Routing' => ['patternType' => 'special', 'changeUri' => ['user-{word}' => 'user/profile']]] 
                                                  + $this->getProperty(Config::class, 'config'));

        $this->assertSame('user/profile', $this->invoke(In::class, 'applyRouteOnURI', 'user-ozan'));
    }
}
