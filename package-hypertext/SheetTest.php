<?php namespace ZN\Hypertext;

class SheetTest extends HypertextExtends
{
    public function testCreate()
    {
        $sheet = new Sheet;

        $this->assertSame
        (
            '#box{' . EOL . ' color:red; width:10px;' . EOL . '}' . EOL, 
            $sheet->selector('#box')->attr(['color' => 'red', 'width' => '10px'])->create()
        );

        # Variables are reset after creation.
        $this->assertSame('this{top:1px;left:1px;}' . EOL, $sheet->create('top:1px;', 'left:1px;'));
    }

    public function testCreateWithTag()
    {
        $output = (new Sheet(true))->selector('.a')->attr(['color' => 'red'])->create();

        $this->assertStringStartsWith('<style', $output);
        $this->assertStringContainsString('.a{', $output);
        $this->assertStringContainsString('</style>', $output);
    }
}
