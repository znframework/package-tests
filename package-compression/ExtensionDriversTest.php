<?php namespace ZN\Compression;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

FakeFunctions::define('ZN\Compression\Drivers', ['lzf_compress', 'lzf_decompress', 'rar_open', 'rar_list', 'rar_entry_get', 'rar_close']);

class ExtensionDriversTest extends CompressionExtends
{
    use InaccessibleMembers;

    protected function tearDown() : void
    {
        FakeFunctions::stop();
    }

    public function testLzf()
    {
        FakeFunctions::start
        ([
            'lzf_compress'   => function($data){ return strrev($data); },
            'lzf_decompress' => function($data){ return strrev($data); }
        ]);

        $lzf = $this->withoutConstructor(Drivers\LzfDriver::class);

        $file = self::path . 'lzf.txt';

        $this->assertSame(3, $lzf->write($file, 'abc'));
        $this->assertSame('cba', file_get_contents($file));
        $this->assertSame('abc', $lzf->read($file));
        $this->assertSame('abc', $lzf->undo($lzf->do('abc')));
        $this->assertFalse($lzf->extract('source', 'target', NULL));

        unlink($file);
    }

    public function testRarExtract()
    {
        $entry = new class
        {
            public $target;

            public function extract($target)
            {
                $this->target = $target;
            }
        };

        FakeFunctions::start(['rar_open' => 'rar', 'rar_list' => ['a.txt'], 'rar_entry_get' => $entry, 'rar_close' => true]);

        $rar = $this->withoutConstructor(Drivers\RarDriver::class);

        $rar->extract('source', 'target', 'password');

        $this->assertSame('target', $entry->target);
        $this->assertSame([['source.rar', 'password']], FakeFunctions::calls('rar_open'));
        $this->assertSame([['rar', 'a.txt']], FakeFunctions::calls('rar_entry_get'));
        $this->assertSame([['rar']], FakeFunctions::calls('rar_close'));

        FakeFunctions::start(['rar_open' => 'rar', 'rar_list' => []]);

        $this->assertFalse($rar->extract('source.rar', 'target', NULL));
    }

    public function testRarUsesGzForData()
    {
        $rar = $this->withoutConstructor(Drivers\RarDriver::class);

        $file = self::path . 'rar.txt';

        $rar->write($file, 'Example Data');

        $this->assertSame('Example Data', $rar->read($file));
        $this->assertSame('Example Data', $rar->undo($rar->do('Example Data')));

        unlink($file);
    }
}
