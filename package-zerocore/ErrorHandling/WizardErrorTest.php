<?php namespace ZN\ErrorHandling;

use ZN\Lang;
use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN\ErrorHandling', ['header', 'http_response_code']);

/**
 * Tests how the error screen finds the source of the error and explains it.
 */
class WizardErrorTest extends \PHPUnit\Framework\TestCase
{
    use InaccessibleMembers;

    const directory = VIEWS_DIR . 'WizardError/';

    protected $server;

    public function setUp() : void
    {
        $this->server = $_SERVER;

        is_dir(self::directory) || mkdir(self::directory, 0755, true);
    }

    public function tearDown() : void
    {
        FakeFunctions::stop();

        $_SERVER = $this->server;

        array_map('unlink', glob(self::directory . '*.php'));

        rmdir(self::directory);
    }

    protected function wizard(string $content, string $name = 'example.wizard.php') : string
    {
        file_put_contents(self::directory . $name, $content);

        return self::directory . $name;
    }

    protected function language() : array
    {
        return Lang::default('ZN\ErrorHandling\ErrorHandlingDefaultLanguage')::select('Templates');
    }

    protected function suggestions(string $message, $file = NULL) : array
    {
        return $this->invoke(Exceptions::class, 'getErrorSuggestions', $message, $this->language(), $file);
    }

    protected function source($file, $line, $trace)
    {
        return $this->invoke(Exceptions::class, 'getProjectSourceLocation', $file, $line, $trace);
    }

    public function testSourceInWizard()
    {
        $wizard    = $this->wizard('{{ $name }}');
        $buffering = INTERNAL_DIR . 'package-zerocore' . DS . 'Buffering.php';
        $call      = ['function' => 'use', 'args' => [$wizard]];

        # The error is thrown by the evaluated code.
        $this->assertEquals((object) ['file' => $wizard, 'line' => 7], $this->source($buffering, 7, [$call]));

        # The error is thrown by a method called in the wizard.
        $trace = [['function' => 'a'], ['file' => 'a' . DS . 'Facade.php', 'line' => 1], ['file' => $buffering, 'line' => 9], $call];

        $this->assertEquals((object) ['file' => $wizard, 'line' => 9], $this->source('Library.php', 3, $trace));

        # The wizard path is found by its short name.
        $this->assertEquals
        (
            (object) ['file' => $wizard, 'line' => 4], 
            $this->source($buffering, 4, [['args' => ['WizardError/example.wizard']]])
        );

        $this->assertTrue($this->invoke(Exceptions::class, 'tracePassesThroughWizardEval', $buffering, []));
        $this->assertFalse($this->invoke(Exceptions::class, 'tracePassesThroughWizardEval', 'Library.php', [['file' => 'Other.php']]));
        $this->assertFalse($this->invoke(Exceptions::class, 'tracePassesThroughWizardEval', 'Library.php', []));
    }

    public function testSourceInProject()
    {
        $controller = PROJECTS_DIR . 'Frontend/Controllers/Home.php';

        $this->assertEquals((object) ['file' => $controller, 'line' => 5], $this->source($controller, 5, []));

        $this->assertEquals
        (
            (object) ['file' => $controller, 'line' => 8], 
            $this->source('Library.php', 5, [['file' => 'Library.php'], ['file' => $controller, 'line' => 8]])
        );

        $this->assertEquals((object) ['file' => 'Library.php', 'line' => 5], $this->source('Library.php', 5, []));

        # If the wizard file is not found, the view of the active page is used.
        $this->assertStringEndsWith
        (
            CURRENT_CONTROLLER . '/' . CURRENT_CFUNCTION . '.wizard.php', 
            $this->source('a' . DS . 'Buffering.php', 5, [['args' => ['Unknown/example.wizard']]])->file
        );
    }

    public function testFileOfBufferedView()
    {
        $exists = function($file, $trace = [])
        {
            return \Closure::bind(function() use($file, $trace)
            { 
                self::isWizardOrStandartFileExists($file, $trace); 
                
                return $file; 

            }, NULL, Exceptions::class)();
        };

        $this->wizard('', 'standart.php'); 
        $this->wizard('');

        $this->assertSame(self::directory . 'standart.php', $exists('WizardError/standart'));
        $this->assertSame(self::directory . 'example.wizard.php', $exists('WizardError/example'));
        $this->assertSame(self::directory . 'standart.php', $exists('unknown', [['file' => 'WizardError/standart']]));
        $this->assertSame(VIEWS_DIR . CURRENT_CONTROLLER . '/' . CURRENT_CFUNCTION . '.wizard.php', $exists('unknown'));
    }

    public function testWizardLine()
    {
        $line = function($file, $line, $message = '')
        {
            return $this->invoke(Exceptions::class, 'getTemplateWizardErrorData', $file, $line, [], $message)->line;
        };

        $file = $this->wizard("<b>\n\n{{ strtoupper(\$name) }}\n</b>\n{{ \$other }}\n");

        # The variable is searched in the source.
        $this->assertSame(5, $line($file, 2, 'syntax error, unexpected variable "$other"'));
        $this->assertSame(2, $line($file, 2, 'syntax error, unexpected variable "$unknown"'));

        # The line of the compiled code is searched in the source.
        $this->assertSame(3, $line($file, 3));

        # There is no code in the line or there is no such line.
        $this->assertSame(1 , $line($file, 1));
        $this->assertSame(99, $line($file, 99));
        $this->assertSame(1 , $line($this->wizard('', 'empty.wizard.php'), 1));

        # The error is reported at the end of a string with several lines.
        $file = $this->wizard("{{ implode('\n\n', \$list) }}\n<b></b>");

        $this->assertIsInt($line($file, 3));

        $this->assertNull($this->invoke(Exceptions::class, 'remapWizardCompiledLine', 'unknown.wizard.php', 1));
    }

    public function testRunawayString()
    {
        $find = function($code, $line)
        {
            return $this->invoke(Exceptions::class, 'findWizardRunawayStringLine', $code, $line);
        };

        $code = "<?php\n\$a = 'single';\n\$b = 'first\nsecond\nthird';\n\$c = 1;";

        $this->assertSame(3, $find($code, 5));
        $this->assertSame(3, $find($code, 3));
        $this->assertNull($find($code, 2));
        $this->assertNull($find($code, 6));
    }

    public function testMessageDetails()
    {
        $contains = function($expected, $message)
        {
            $this->assertStringContainsString($expected, $this->suggestions($message)[0]);
        };

        $contains('`$name`'      , 'Undefined variable $name');
        $contains('`id`'         , 'Undefined array key "id"');
        $contains('`Home::list`' , 'Call to undefined method Home::list()');
        $contains('`Account`'    , 'Class "Account" not found');
        $contains('`total`'      , "Unknown column 'total' in 'field list'");
        $contains('`a.php`'      , "Failed opening required 'a.php'");

        $delimiter = $this->suggestions("Unclosed '(' on line 3 does not match ']'")[0];

        $this->assertStringContainsString('`(`', $delimiter);
        $this->assertStringContainsString('`]`', $delimiter);
        $this->assertStringContainsString('3', $delimiter);

        $this->assertSame([$this->language()['genericSuggestion']], $this->suggestions('Something'));
    }

    public function testTypeMismatch()
    {
        $message  = 'Example::run(): Argument #2 ($name) must be of type string, %s given';
        $language = $this->language();

        foreach( ['array' => 'arrayTypeSuggestion', 'null' => 'nullTypeSuggestion', 'int' => 'scalarTypeSuggestion'] as $type => $key )
        {
            $suggestions = $this->suggestions(sprintf($message, $type));

            $this->assertStringContainsString('Example::run()', $suggestions[0]);
            $this->assertStringContainsString('`' . $type . '`', $suggestions[0]);
            $this->assertContains($language[$key], $suggestions);

            # The general type suggestion is unnecessary.
            $this->assertNotContains($language['typeSuggestion'], $suggestions);
        }

        $this->assertContains($language['typeSuggestion'], $this->suggestions('Return value must be of type string'));
    }

    public function testWizardSuggestions()
    {
        $language = $this->language();
        $syntax   = 'syntax error, unexpected token ")"';

        $file = $this->wizard("{{ \$name \n@if(\$a):\n text");

        $suggestions = implode("\n", $this->suggestions($syntax, $file));

        $this->assertStringContainsString('{{', $suggestions);
        $this->assertStringContainsString('@endif', $suggestions);
        $this->assertStringNotContainsString('@endforeach', $suggestions);

        $this->assertContains($language['wizardStrayCloseTagSuggestion'], $this->suggestions($syntax, $this->wizard('<?php ?>')));

        $this->assertStringContainsString
        (
            "@t('Key'):", 
            implode($this->suggestions($syntax, $this->wizard("<b>@t('Key') </b>")))
        );

        # The file is correct.
        $file = $this->wizard("@if(\$a):\n{{ \$name }}\n@endif:\n");

        $this->assertContains($language['wizardSuggestion'], $this->suggestions($syntax, $file));
        $this->assertNotContains($language['wizardSuggestion'], $this->suggestions('Undefined variable $name', $file));
        $this->assertNotContains($language['wizardSuggestion'], $this->suggestions($syntax, $this->wizard('')));
    }

    public function testDisplayWizard()
    {
        $file = $this->wizard("<!-- comment -->\n<a href=\"home\">{{ \$name }}</a>\n{[ \$a = 1; ]}\n@if(\$a):\n@endif:");

        ob_start();

        Exceptions::display($file, 2, 1);

        $output = ob_get_clean();

        foreach( ['html-comment', 'html-tag', 'html-attribute', 'html-value', 'wizard-expression', 'wizard-php', 'wizard-directive'] as $class )
        {
            $this->assertStringContainsString('source-' . $class, $output);
        }

        $this->assertStringContainsString('<span class="source-line is-error"><span class="source-line-number">2</span>', $output);
    }

    public function testDisplayPHP()
    {
        $file = $this->wizard("<?php\n// comment\nreturn \$a . 'text' . 12 . strlen('') == TRUE;", 'standart.php');

        ob_start();

        Exceptions::display($file, 3, 1);

        $output = ob_get_clean();

        foreach( ['comment', 'keyword', 'variable', 'string', 'number', 'name', 'operator'] as $class )
        {
            $this->assertStringContainsString('source-php-' . $class, $output);
        }

        ob_start();

        Exceptions::display('unknown.php', 0, 1);

        $this->assertStringNotContainsString('source-line-number', ob_get_clean());
    }

    public function testAjaxError()
    {
        FakeFunctions::start(['header' => NULL, 'http_response_code' => 200]);

        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

        # The active buffer is closed by the error screen.
        ob_start();

        $json = json_decode(Exceptions::continue('Undefined variable $name', 'example.php', 11));

        $this->assertSame([[500]], FakeFunctions::calls('http_response_code'));
        $this->assertTrue($json->error);
        $this->assertSame('Undefined variable $name', $json->errorMessage);
        $this->assertSame(11, $json->debug->line);
        $this->assertStringContainsString('example.php', $json->debug->html);
        $this->assertStringContainsString('$name', $json->debug->suggestions[0]);
    }

    public function testSensitiveData()
    {
        $data = $this->invoke(Exceptions::class, 'hideSensitiveDebugData', ['user' => 'zn', 'login' => ['password' => '1234', 'apiKey' => 'x']]);

        $this->assertSame(['user' => 'zn', 'login' => ['password' => '********', 'apiKey' => '********']], $data);
        $this->assertSame('text', $this->invoke(Exceptions::class, 'hideSensitiveDebugData', 'text'));
    }

    public function testFunctionInTrace()
    {
        $debug = $this->invoke(Exceptions::class, 'throwFinder', [['function' => 'helper', 'file' => 'a.php', 'line' => 3], [], ['file' => 'b.php', 'line' => 5]], 0, 2);

        $this->assertSame(['helper', 'a.php', 3], [$debug['class'], $debug['file'], $debug['line']]);
    }
}
