<?php namespace ZN\Cache;

use ZN\Test\InaccessibleMembers;

class MemoryDriversTest extends CacheExtends
{
    use InaccessibleMembers;

    protected function server(array $methods)
    {
        return new class($methods)
        {
            public $calls = [];

            private $methods;

            public function __construct(array $methods)
            {
                $this->methods = $methods;
            }

            public function __call($method, $parameters)
            {
                if( ! array_key_exists($method, $this->methods) )
                {
                    throw new \BadMethodCallException($method);
                }

                $this->calls[] = array_merge([$method], $parameters);

                return $this->methods[$method];
            }
        };
    }

    public function testMemcache()
    {
        $server = $this->server(['get' => 'value', 'set' => true, 'delete' => true, 'increment' => 3, 'decrement' => 1, 'flush' => true, 'getStats' => false]);

        $driver = $this->withoutConstructor(Drivers\MemcacheDriver::class, ['memcache' => $server]);

        $this->assertSame('value', $driver->select('key'));
        $this->assertTrue($driver->insert('key', 'value', 60, false));
        $this->assertTrue($driver->delete('key'));
        $this->assertSame(3, $driver->increment('key', 2));
        $this->assertSame(1, $driver->decrement('key', 2));
        $this->assertTrue($driver->clean());
        $this->assertSame([], $driver->info());

        $this->assertSame
        (
            [['get', 'key'], ['set', 'key', 'value', 60], ['delete', 'key'], ['increment', 'key', 2], ['decrement', 'key', 2], ['flush'], ['getStats']], 
            $server->calls
        );
    }

    public function testRedis()
    {
        $server = $this->server(['get' => 'value', 'set' => true, 'del' => 1, 'incr' => 3, 'decr' => 1, 'flushDB' => true, 'info' => ['version' => 1], 'close' => true]);

        $driver = $this->withoutConstructor(Drivers\RedisDriver::class, ['redis' => $server]);

        $this->assertEquals(1, $driver->delete('key'));

        $this->assertSame('value', $driver->select('key'));
        $this->assertTrue($driver->insert('key', 'value', 60, false));
        $this->assertSame(3, $driver->increment('key', 2));
        $this->assertSame(1, $driver->decrement('key', 2));
        $this->assertTrue($driver->clean());
        $this->assertSame(['version' => 1], $driver->info());

        $driver->close();

        $this->assertSame
        (
            [['del', 'key'], ['get', 'key'], ['set', 'key', 'value', 60], ['incr', 'key', 2], ['decr', 'key', 2], ['flushDB'], ['info'], ['close']], 
            $server->calls
        );
    }

    public function testApc()
    {
        // The driver builds the function name from this prefix.
        $driver = $this->withoutConstructor(Drivers\ApcDriver::class, ['apc' => __NAMESPACE__ . '\fakeapc']);

        $this->assertTrue($driver->insert('key', 5, 60, false));
        $this->assertSame(5, $driver->select('key'));
        $this->assertSame(7, $driver->increment('key', 2));
        $this->assertSame(4, $driver->decrement('key', 3));
        $this->assertSame(['key' => 4], $driver->info('user'));
        $this->assertTrue($driver->delete('key'));
        $this->assertFalse($driver->select('key'));
        $this->assertTrue($driver->clean());
        $this->assertSame([], $driver->info());
    }
}

function fakeapc_data($data = NULL)
{
    static $cache = [];

    return $data === NULL ? $cache : $cache = $data;
}

function fakeapc_store($key, $value, $time)
{
    fakeapc_data([$key => $value] + fakeapc_data());

    return true;
}

function fakeapc_fetch($key)
{
    return fakeapc_data()[$key] ?? false;
}

function fakeapc_inc($key, $step)
{
    fakeapc_store($key, $value = fakeapc_fetch($key) + $step, 0);

    return $value;
}

function fakeapc_dec($key, $step)
{
    return fakeapc_inc($key, - $step);
}

function fakeapc_delete($key)
{
    fakeapc_data(array_diff_key(fakeapc_data(), [$key => 1]));

    return true;
}

function fakeapc_clear_cache()
{
    fakeapc_data([]);

    return true;
}

function fakeapc_cache_info($type)
{
    return fakeapc_data();
}
