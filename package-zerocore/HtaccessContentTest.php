<?php namespace ZN;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN', ['file_put_contents']);

# The constant of the application is defined once by the kernel.
# This constant takes precedence only for the classes in the ZN namespace.
defined('ZN\HTACCESS_CONFIG') || define('ZN\HTACCESS_CONFIG',
[
    'createFile' => true,
    'headers'    => ['Header set Connection keep-alive', ''],
    'ini'        => ['status' => true],
    'settings'   =>
    [
        'IfModule mod_headers.c' => ['Options -Indexes', 'Header' => 'unset ETag'],
        'ServerSignature'        => 'Off',
        'AddDefaultCharset UTF-8'
    ],
    'cache' =>
    [
        'obGzhandler' => true,
        'modGzip'     => ['status' => true, 'includedFileExtension' => 'html?|css'],
        'modExpires'  => ['status' => true, 'defaultTime' => 1, 'fileTypeTime' => ['text/html' => 1, 'text/css' => 604800]],
        'modHeaders'  => ['status' => true, 'fileExtensionTimeAccess' => ['css' => ['time' => 604800, 'access' => 'public']]]
    ]
]);

class HtaccessContentTest extends \PHPUnit\Framework\TestCase
{
    use InaccessibleMembers;

    protected $pathInfo;

    public function setUp() : void
    {
        $this->pathInfo = $_SERVER['PATH_INFO'] ?? NULL;

        $this->keepConfig();

        Config::set('Ini', ['memory_limit' => '256M', 'post_max_size' => '']);

        $this->setProperty(Config::class, 'config', ['Ini' => ['memory_limit' => '128M']] + $this->getProperty(Config::class, 'config'));
    }

    public function tearDown() : void
    {
        FakeFunctions::stop();

        $this->restoreStatics();

        $_SERVER['PATH_INFO'] = $this->pathInfo;
    }

    protected function content($pathInfo = NULL) : string
    {
        $_SERVER['PATH_INFO'] = $pathInfo;

        FakeFunctions::start(['file_put_contents' => 1]);

        $this->assertTrue(Htaccess::create());

        [$file, $content] = FakeFunctions::calls('file_put_contents')[0];

        $this->assertEquals('.htaccess', basename($file));

        return str_replace("\r\n", "\n", $content);
    }

    public function testCacheSections()
    {
        $content = $this->content();

        $this->assertStringContainsString
        (
            "<ifModule mod_gzip.c>\n\tmod_gzip_on Yes\n\tmod_gzip_dechunk Yes\n\tmod_gzip_item_include file .(html?|css)$\n", 
            $content
        );

        $this->assertStringContainsString
        (
            "<ifModule mod_expires.c>\n\tExpiresActive On\n\tExpiresDefault \"access plus 1 seconds\"\n" .
            "\tExpiresByType text/html \"access plus 1 seconds\"\n\tExpiresByType text/css \"access plus 604800 seconds\"\n</ifModule>\n",
            $content
        );

        $this->assertStringContainsString
        (
            "<ifModule mod_headers.c>\n\t<filesMatch \"\\.(css)$\">\n" .
            "\t\tHeader set Cache-Control \"max-age=604800, public\"\n\t</filesMatch>\n</ifModule>\n",
            $content
        );

        $this->assertStringContainsString("<ifModule mod_expires.c>\n\tHeader set Connection keep-alive\n</ifModule>\n", $content);
    }

    public function testSettings()
    {
        $this->assertStringContainsString
        (
            "<IfModule mod_headers.c>\n\tOptions -Indexes\n\tHeader unset ETag\n</IfModule>\n\nServerSignature Off\nAddDefaultCharset UTF-8\n",
            $this->content()
        );
    }

    public function testIni()
    {
        $content = $this->content();

        $this->assertStringContainsString("<IfModule mod_php5.c>\n\tphp_value memory_limit 256M\n</IfModule>", $content);
        $this->assertStringNotContainsString('post_max_size', $content);
    }

    public function testRewriteRule()
    {
        $this->assertStringContainsString('?/$1 [QSA]', $this->content());

        $content = $this->content('/home/main');

        $this->assertStringContainsString('/$1 [L]', $content);
        $this->assertStringNotContainsString('?/$1', $content);
        $this->assertStringContainsString("DirectoryIndex zeroneed.php\n", $content);
    }
}
