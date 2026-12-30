<?php namespace ZN\Generator;

use Generate;

class FileOptionsTest extends GeneratorExtends
{
    protected function generate(array $settings) : string
    {
        $file = LIBRARIES_DIR . 'GenerateOptions.php';

        is_file($file) && unlink($file);

        $this->assertTrue(Generate::library('GenerateOptions', $settings + ['application' => 'Frontend']));

        $content = file_get_contents($file);

        $this->assertTrue(Generate::delete('GenerateOptions', 'library', 'Frontend'));
        $this->assertFalse(Generate::delete('GenerateOptions', 'library', 'Frontend'));

        return $content;
    }

    public function testSingleTraitAndSeveralInterfaces()
    {
        $content = $this->generate
        ([
            'namespace'  => 'Example',
            'name'       => 'GenerateOptions',
            'implements' => ['First', 'Second'],
            'traits'     => 'ExampleTrait',
            'alias'      => 'OptionsAlias'
        ]);

        $this->assertStringContainsString('namespace Example;', $content);
        $this->assertStringContainsString('class GenerateOptions implements First, Second', $content);
        $this->assertStringContainsString('use ExampleTrait;', $content);
        $this->assertStringContainsString('"OptionsAlias"', $content);
    }

    public function testExistingFileIsKept()
    {
        $file = LIBRARIES_DIR . 'GenerateExisting.php';

        file_put_contents($file, 'content');

        $this->assertFalse(Generate::library('GenerateExisting', ['application' => 'Frontend']));
        $this->assertSame('content', file_get_contents($file));

        unlink($file);
    }

    public function testVisionWithConnection()
    {
        $vision = new GrandVision;

        $vision->generate(['OptionsVision' => ['driver' => 'sqlite', 'database' => self::default . 'package-database/testdb']]);

        $this->assertDirectoryExists(MODELS_DIR . 'Visions/OptionsVision');

        $vision->delete('OptionsVision');

        $this->assertFalse(is_dir(MODELS_DIR . 'Visions/OptionsVision'));

        is_file('OptionsVision') && @unlink('OptionsVision');
    }
}
