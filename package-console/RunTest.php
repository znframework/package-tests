<?php namespace ZN\Console;

use Buffer;
use ZN\Test\InaccessibleMembers;

class RunTest extends ConsoleExtends
{
    use InaccessibleMembers;

    protected function command(string ...$parameters) : string
    {
        return Buffer::callback(function() use($parameters)
        {
            new Run(array_merge(['zerocore'], $parameters));
        });
    }

    public function testRunClass()
    {
        $this->assertStringContainsString('2', $this->command('run-class', 'ZN\Test\ConsoleTarget:sum', '1', '1'));
        $this->assertStringContainsString('5', $this->command('project-name', DEFAULT_PROJECT, 'run-model', 'ZN\Test\ConsoleTarget:sum', '2', '3'));
    }

    public function testRunFunction()
    {
        $this->assertStringContainsString('CBA', $this->command('run-function', 'strrev', 'ABC'));
    }

    public function testRunCommands()
    {
        foreach( ['run-command' => PROJECT_COMMANDS_NAMESPACE, 'run-external-command' => EXTERNAL_COMMANDS_NAMESPACE] as $command => $namespace )
        {
            class_exists($namespace . 'ConsoleTarget', false) || class_alias(\ZN\Test\ConsoleTarget::class, $namespace . 'ConsoleTarget');

            $this->assertStringContainsString('7', $this->command($command, 'ConsoleTarget:sum', '3', '4'));
        }

        $this->assertStringContainsString('9', $this->command('ConsoleTarget:sum', '4', '5'));
        $this->assertStringContainsString('9', $this->command('External\ConsoleTarget:sum', '4', '5'));
    }

    public function testRunController()
    {
        $this->assertIsString($this->command('run-uri', 'home/main'));
    }

    public function testRunCron()
    {
        $this->command('run-cron', 'ConsoleTarget:sum', 'daily');

        $this->assertStringContainsString('ConsoleTarget', file_get_contents(self::job));

        $this->command('remove-cron', 'ConsoleTarget');

        $this->assertStringNotContainsString('ConsoleTarget', file_get_contents(self::job));
    }

    public function testRunConsoleClass()
    {
        $this->assertNotEmpty($this->command('command-list'));
    }

    public function testRunTerminalCommand()
    {
        $this->assertStringContainsString('hello', $this->command('echo', 'hello'));
    }

    public function testEmptyCommand()
    {
        // The process ends after the command list, so it needs its own process.
        exec(escapeshellarg(PHP_BINARY) . (stripos(PHP_BINARY, 'phpdbg') !== false ? ' -qrr' : '') . ' zerocore', $output);

        $this->assertStringContainsString('run-cron', implode(PHP_EOL, $output));
    }

    public function testHelpers()
    {
        $this->assertSame('CleanCache', $this->invoke(Run::class, 'titleCase', 'clean-cache'));
        $this->assertSame(['c'], $this->invoke(Run::class, 'arrayRemoveFirst', ['a', 'b', 'c'], 2));
    }
}
