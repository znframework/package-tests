<?php namespace ZN\Helpers;

use ZN\Request\Server;
use ZN\Cryptography\Encode\RandomPassword;

class ConverterUnitsTest extends \PHPUnit\Framework\TestCase
{
    public function testBytes()
    {
        foreach( ['KB' => 1, 'MB' => 2, 'GB' => 3, 'TB' => 4, 'PB' => 5] as $unit => $pow )
        {
            $this->assertEquals(2 * pow(1024, $pow), Converter::toBytes('2' . $unit));
        }

        $this->assertEquals(50, Converter::toBytes('50'));
    }

    public function testTime()
    {
        $seconds = ['second' => 1, 'minute' => 60, 'hour' => 3600, 'day' => 86400, 'week' => 604800, 'month' => 2592000, 'year' => 31104000];

        foreach( $seconds as $unit => $second )
        {
            $this->assertEquals(3 * $second, Converter::time(3, $unit . 's', 'second'));
            $this->assertEquals(3, Converter::time(3 * $second, 'second', $unit));
        }
    }

    public function testRandomPassword()
    {
        foreach( ['numeric' => '/^[0-9]{8}$/', 'alpha' => '/^[a-z]{8}$/i', 'special' => '/^[^a-z0-9]{8}$/i', 'all' => '/^.{8}$/', 'alnum' => '/^[a-z0-9]{8}$/i'] as $type => $pattern )
        {
            $this->assertMatchesPattern($pattern, RandomPassword::create(8, $type));
        }
    }

    protected function assertMatchesPattern(string $pattern, string $value)
    {
        $this->assertSame(1, preg_match($pattern, $value), $value);
    }

    public function testOperatingSystem()
    {
        if( ! in_array(PHP_OS_FAMILY, ['Windows', 'Linux']) )
        {
            $this->markTestSkipped('The expected value is known only for Windows and Linux.');
        }

        $this->assertSame(PHP_OS_FAMILY === 'Windows' ? 'WIN' : 'LINUX', Server::os());
    }
}
