<?php namespace ZN\Console;

use DB;
use Config;
use DBForge;
use ZN\Singleton;
use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN\Console', 
[
    'exec' => '$command, &$output = NULL, &$code = NULL', 'sleep', 'proc_open' => '$command, $descriptors, &$pipes', 'proc_get_status'
]);

class AsyncTest extends ConsoleExtends
{
    use InaccessibleMembers;

    const directory = self::default . 'package-console/resources/async/';

    const database = ['driver' => 'sqlite', 'database' => self::default . 'package-console/resources/asyncdb', 'password' => '1234'];

    const isWindows = DIRECTORY_SEPARATOR === '\\';

    protected $services, $connection;

    protected function setUp() : void
    {
        is_dir(self::directory) || mkdir(self::directory, 0777, true);

        array_map('unlink', glob(self::directory . '*'));

        // A PHP binary with a php.ini next to it.
        file_put_contents(self::directory . '../php'    , '');
        file_put_contents(self::directory . '../php.ini', '');

        $this->services   = Config::get('Services', 'processor');
        $this->connection = Config::get('Database', 'database');

        Config::set('Services', 'processor', ['path' => self::directory . '../php', 'driver' => 'exec']);
        Config::set('Database', 'database', self::database);

        // Connections of other tests are not used.
        $this->keepStatics([Singleton::class => ['singleton']]);
        $this->setProperty(Singleton::class, 'singleton', array_filter((array) $this->getProperty(Singleton::class, 'singleton'), function($class)
        {
            return stripos($class, 'ZN\\Database') !== 0;

        }, ARRAY_FILTER_USE_KEY));

        Async::driver('file');
        Async::setProcDirectory(self::directory);

        $this->setProperty(Async::class, 'procId', '');
        $this->setProperty(Async::class, 'socketURI', '');
    }

    protected function tearDown() : void
    {
        FakeFunctions::stop();

        $this->invoke(Async::class, 'unlock');

        if( $this->getProperty(Async::class, 'driver') === 'db' )
        {
            DBForge::dropTable($this->getProperty(Async::class, 'table'));
        }

        Async::driver('file', 'AsyncProcFiles');
        Async::setProcDirectory(FILES_DIR);

        Config::set('Services', 'processor', $this->services);
        Config::set('Database', 'database', $this->connection);

        $this->restoreStatics();

        array_map('unlink', array_merge(glob(self::directory . '*'), glob(self::directory . '../php*')));
        rmdir(self::directory);
    }

    /**
     * Runs the scenario for both of the drivers.
     */
    protected function drivers(callable $callback)
    {
        $callback('');

        Async::driver('db', 'AsyncTestFiles');

        $callback(Async::DB_PROC_PREFIX);
    }

    protected function start(int $pid = 987654321, array $fakes = [])
    {
        FakeFunctions::start($fakes + 
        [
            'proc_open'       => fopen('php://memory', 'r'), 
            'proc_get_status' => ['pid' => $pid, 'running' => true],
            'exec'            => ''
        ]);
    }

    public function testRun()
    {
        $this->drivers(function($prefix)
        {
            $this->start();

            $procId = Async::run('run-command Example:run', ['a' => 1], 'my name!');

            $this->assertSame(self::directory . $prefix . 'myname', $procId);
            $this->assertSame($procId, Async::getProcId());

            $command = FakeFunctions::calls('proc_open')[0][0];

            $this->assertStringContainsString(' zerocore run-command Example:run ', $command);
            $this->assertStringContainsString('php.ini', $command);
            $this->assertStringContainsString($procId, $command);

            $data = Async::getData($procId);

            $this->assertSame(1, $data['a']);
            $this->assertSame(987654321, $data['status']['pid']);
            $this->assertSame('run-command Example:run', $data['status']['run']);
            $this->assertSame(PHP_VERSION, $data['php_info']['parent_version']);

            $this->assertTrue(Async::isExists($procId));
            $this->assertCount(1, Async::list());
            $this->assertSame($prefix . 'myname', Async::list()[0]['procKey']);
            $this->assertFalse(Async::isFinish($procId));

            Async::close($procId);

            $this->assertStringContainsString('987654321', FakeFunctions::calls('exec')[0][0]);
            $this->assertFalse(Async::isExists($procId));
            $this->assertSame([], Async::getData($procId));
            $this->assertTrue(Async::isFinish($procId));
            $this->assertFalse(Async::remove($procId));
        });
    }

    public function testRunDoesNotRestoreFinishedRecord()
    {
        $this->drivers(function()
        {
            // The command ends before run() completes its record.
            $this->start(1, ['proc_open' => function()
            { 
                Async::remove(Async::getProcId());

                return fopen('php://memory', 'r'); 
            }]);

            $this->assertFalse(Async::isExists(Async::run('run-command Example:run')));
        });
    }

    public function testProcessNotStarted()
    {
        $this->drivers(function()
        {
            $this->start(1, ['proc_open' => false]);

            try
            {
                Async::run('run-command Example:run', [], 'fail');

                $this->fail('An exception was expected.');
            }
            catch( \RuntimeException $e )
            {
                $this->assertFalse(Async::isExists());
                $this->assertSame('PROCESS_NOT_STARTED', Async::getError()['code']);
            }
        });
    }

    public function testBinaryNotFound()
    {
        foreach( ['', 'unknown/php', 'unknown-zn-binary'] as $path )
        {
            Config::set('Services', 'processor', ['path' => $path]);

            try
            {
                Async::run('run-command Example:run');

                $this->fail('An exception was expected.');
            }
            catch( \RuntimeException $e )
            {
                $error = Async::getError();

                $this->assertSame('PHP_BINARY_NOT_FOUND', $error['code']);
                $this->assertSame($path, $error['details']['servicePath']);
            }
        }
    }

    public function testIniNotFound()
    {
        unlink(self::directory . '../php.ini');

        if( ! self::isWindows )
        {
            $this->start();

            $this->assertStringNotContainsString(' -c ', [Async::run('example'), FakeFunctions::calls('proc_open')[0][0]][1]);

            return;
        }

        try
        {
            Async::run('example');

            $this->fail('An exception was expected.');
        }
        catch( \RuntimeException $e )
        {
            $this->assertSame('PHP_INI_NOT_FOUND', Async::getError()['code']);
        }
    }

    public function testBinaryInPath()
    {
        $path = getenv('PATH');

        putenv('PATH=' . PATH_SEPARATOR . realpath(self::directory . '..'));

        $binary = $this->invoke(Async::class, 'resolveProcessorPath', 'php');

        putenv('PATH=' . $path);

        $this->assertSame(realpath(self::directory . '../php'), $binary);
    }

    public function testProcess()
    {
        $this->drivers(function($prefix)
        {
            $this->start(0);

            $procId = Async::run('run-command Example:run', ['a' => 1]);

            Async::process($procId, function($data, $id) use($procId)
            {
                $this->assertSame($procId, $id);
                $this->assertSame(1, $data['a']);
                $this->assertSame(self::isWindows, $this->invoke(Async::class, 'isLocked', $id));

                Async::report(['r' => 1]);
                Async::output(['o' => 1]);
            });

            $this->assertFalse(Async::isExists($procId));
            $this->assertFalse($this->invoke(Async::class, 'isLocked', $procId));
            $this->assertNull(Async::getError($procId));
            $this->assertSame(['o' => 1], Async::getReport($procId, 'output', false));
            $this->assertSame(['r' => 1], Async::getReport($procId));
            $this->assertNull(Async::getReport($procId));
            $this->assertSame(1, Async::clear());
        });
    }

    public function testClearByAge()
    {
        file_put_contents(self::directory . 'new-report', '{}');
        file_put_contents(self::directory . 'old-report', '{}');
        file_put_contents(self::directory . 'process', '{}');
        touch(self::directory . 'old-report', time() - 600);

        $this->assertSame(1, Async::clear(5));
        $this->assertSame(['new-report', 'process'], array_map('basename', glob(self::directory . '*')));

        Async::driver('db', 'AsyncTestFiles');

        foreach( ['db__new-report' => 0, 'db__old-report' => 600, 'db__process' => 600] as $key => $age )
        {
            # CURRENT_TIMESTAMP is always UTC in SQLite.
            DB::insert('AsyncTestFiles', ['procKey' => $key, 'data' => '{}', 'addDate' => gmdate('Y-m-d H:i:s', time() - $age)]);
        }

        $this->assertSame(1, Async::clear(5));
        $this->assertSame(['db__new-report', 'db__process'], array_column(Async::list(), 'procKey'));
    }

    protected function displayError(string $file) : string
    {
        // The error template closes the last buffer.
        ob_start(); $level = ob_get_level();

        $output = Async::displayError($file);

        if( ob_get_level() === $level )
        {
            ob_end_clean();
        }

        return $output;
    }

    public function testProcessError()
    {
        $this->drivers(function($prefix)
        {
            $this->start(0);

            $procId = Async::run('run-command Example:run');

            Async::process($procId, function(){ throw new \Exception('Broken', 5); }, true);

            $this->assertSame([], Async::status($procId));

            $error = Async::getError($procId, false);

            $this->assertSame(5, $error['code']);
            $this->assertSame('Broken', $error['message']);
            $this->assertStringContainsString('Broken', $this->displayError(basename($procId) . '-error'));
            $this->assertStringNotContainsString('Broken', $this->displayError('unknown'));
            $this->assertStringNotContainsString('Broken', $this->displayError('../' . basename($procId) . '-error'));

            Async::getError($procId);

            $this->assertNull(Async::getError($procId));

            // Errors are not reported unless they are requested.
            $procId = Async::run('run-command Example:run');

            Async::process($procId, function(){ throw new \Exception('Broken'); });

            $this->assertNull(Async::getError($procId));
        });
    }

    public function testCloseAll()
    {
        file_put_contents(self::directory . 'one', '{"file":"one"}');
        file_put_contents(self::directory . 'two', '{"file":"two"}');

        Async::closeAll();

        $this->assertSame([], Async::list());
    }

    public function testLostProcess()
    {
        if( ! self::isWindows )
        {
            $this->markTestSkipped('Lost commands are only detected on Windows.');
        }

        $this->drivers(function($prefix)
        {
            $dead  = ['exec' => function($command, &$output, &$code){ $output = ['INFO: No tasks']; $code = 0; }];
            $alive = ['exec' => function($command, &$output, &$code){ $output = ['"php.exe","5"'] ; $code = 0; }];

            $record = function($age, $pid) use($prefix)
            {
                $this->invoke(Async::class, 'putData', $prefix . 'lost', ['status' => ['run' => 'command', 'pid' => $pid, 'startTime' => time() - $age]]);
            };

            $record(0, 5);
            $this->start(5, $dead);
            $this->assertFalse(Async::isFinish($prefix . 'lost'));

            $record(10, 5);
            $this->start(5, $alive);
            $this->assertFalse(Async::isFinish($prefix . 'lost'));

            $record(10, 0);
            $this->assertFalse(Async::isFinish($prefix . 'lost'));

            $record(60, 0);
            $this->assertTrue(Async::isFinish($prefix . 'lost'));
            $this->assertSame('PROCESS_LOST', Async::getError($prefix . 'lost')['code']);

            $record(10, 5);
            $this->start(5, $dead);
            $this->assertTrue(Async::isFinish($prefix . 'lost'));

            $error = Async::getError($prefix . 'lost');

            $this->assertSame('PROCESS_LOST', $error['code']);
            $this->assertSame('command', $error['file']);
        });
    }

    public function testIsRun()
    {
        file_put_contents(self::directory . 'proc', '{"status":{"pid":5}}');

        $this->start(5, ['exec' => function($command, &$output){ $output = ['header', '5 php']; }]);
        $this->assertTrue(Async::isRun('proc'));

        $this->start(5, ['exec' => function($command, &$output){ $output = ['header']; }]);
        $this->assertFalse(Async::isRun('proc'));

        $this->assertFalse(Async::isRun('unknown'));
    }

    public function testListen()
    {
        $script = Async::setSocketURI('socket/uri')->success(function(){ echo 'successCode();'; })->error(function(){ echo 'errorCode();'; })::listen(self::directory . 'proc', 500);

        $this->assertStringContainsString('socket/uri', $script);
        $this->assertStringContainsString('{procId: "proc"}', $script);
        $this->assertStringContainsString('successCode();', $script);
        $this->assertStringContainsString('errorCode();', $script);
        $this->assertStringContainsString('}, 500);', $script);

        $this->assertStringContainsString('{procId: getId()}', Async::listen(function(){ echo 'getId()'; }));
    }

    public function testLoops()
    {
        // The loops are endless, they can only be left with an exception.
        $loop = function($method, ...$parameters)
        {
            $count = 0; $waits = [];

            FakeFunctions::start(['sleep' => function($second) use(&$waits)
            {
                $waits[] = $second;

                if( count($waits) === 3 )
                {
                    throw new \OverflowException;
                }
            }]);

            try
            {
                Async::$method(...array_map(function($parameter) use(&$count)
                { 
                    return $parameter === 'callback' ? function() use(&$count){ $count++; } : $parameter; 

                }, $parameters));
            }
            catch( \OverflowException $e )
            {
                return [$count, $waits];
            }
        };

        $this->assertSame([3, [7, 7, 7]], $loop('loop', 2, 7, 'callback'));

        foreach( ['loopEveryHour' => 3600, 'loopEveryMinute' => 60] as $method => $wait )
        {
            [$count, $waits] = $loop($method, 'callback');

            $this->assertSame(3, $count);
            $this->assertLessThanOrEqual($wait, $waits[0]);
            $this->assertSame([$wait, $wait], array_slice($waits, 1));

            // The callback runs after the first wait.
            $this->assertSame(2, $loop($method, 'callback', false)[0]);
        }
    }

    public function testInvalidTableStructure()
    {
        DBForge::createTable('AsyncInvalidFiles', ['id' => [DB::int(11)]]);

        try
        {
            Async::driver('db', 'AsyncInvalidFiles');

            $this->fail('An exception was expected.');
        }
        catch( \RuntimeException $e )
        {
            $this->assertStringContainsString('AsyncInvalidFiles', $e->getMessage());
        }
    }

    public function testTableSyntax()
    {
        foreach( $this->databases() as [$driver, $syntax, $columns] )
        {
            Config::set('Database', 'database', ['driver' => $driver, 'charset' => 'utf8mb4', 'collation' => NULL] + self::database);

            $this->assertStringContainsString($syntax, $this->invoke(Async::class, 'createTableSql', 'files'));
            $this->assertSame($columns, $this->invoke(Async::class, 'getExpectedColumns'));
        }
    }

    protected function databases()
    {
        $columns = ['ID', 'procKey', 'data', 'addDate'];

        return
        [
            ['mysqli'   , 'COLLATE=utf8mb4_general_ci'    , $columns],
            ['sqlite'   , 'INTEGER PRIMARY KEY'           , $columns],
            ['sqlserver', 'IDENTITY(1,1)'                 , $columns],
            ['odbc'     , 'AUTOINCREMENT PRIMARY KEY'     , $columns],
            ['postgres' , 'SERIAL PRIMARY KEY'            , array_map('strtolower', $columns)],
            ['oracle'   , 'GENERATED BY DEFAULT AS IDENTITY', array_map('strtoupper', $columns)]
        ];
    }
}
