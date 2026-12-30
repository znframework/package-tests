<?php namespace ZN\Console;

use Buffer;
use ZN\Filesystem;

class ExportDockerContainerTest extends ConsoleExtends
{
    const files = ['Dockerfile', 'docker-compose.yml'];

    protected function export(string $name) : string
    {
        return Buffer::callback(function() use($name){ new ExportDockerContainer($name); });
    }

    protected function setUp() : void
    {
        if( is_dir('software-drivers') || is_file('Dockerfile') || is_file('docker-compose.yml') )
        {
            $this->markTestSkipped('The project already has a docker container.');
        }
    }

    public function testUnknownContainer()
    {
        $this->assertStringContainsString('software-drivers/Docker/unknown/ not found!', $this->export('unknown'));
    }

    public function testExport()
    {
        Filesystem::createFolder($directory = 'software-drivers/Docker/example/');

        foreach( self::files as $file )
        {
            file_put_contents($directory . $file, 'content of ' . $file);
        }

        $this->export('example');

        foreach( self::files as $file )
        {
            $this->assertSame('content of ' . $file, file_get_contents($file));

            unlink($file);
        }

        $this->assertFalse(is_dir('software-drivers'));
    }
}
