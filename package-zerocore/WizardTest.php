<?php namespace ZN;

class WizardTest extends ZerocoreExtends
{
    public function testHtml()
    {
        Config::viewObjects('wizard', ['html' => true]);
        $this->assertEquals('<b>1</b>', Wizard::data('#b 1 ##b'));
    }

    public function testMultilineRawPhpBlockInsideCallable()
    {
        # {[ ... ]} bloklari {< ... >} govdelerinin icine yerlestirildiginde
        # (orn. @ajax(...)->success({< ... >})) birden fazla satira yayilabilmeli;
        # aksi halde functions() satir sonundaki parantezden hemen sonra PHP
        # etiketini erken kapatip kalan ifadeyi sayfaya ciplak metin olarak sizdirir.
        Config::viewObjects('wizard', []);

        $source = "<?php call_user_func({< \r\n"
                . "{[ \$x = true\r\n"
                . "\t&& !empty('a')\r\n"
                . "\t&& !empty('b')\r\n"
                . "\t&& !empty('c') ]}\r\n"
                . "{{ \$x ? 'yes' : 'no' }}\r\n"
                . ">}); ?>";

        $this->assertEquals('yes', trim(Wizard::data($source)));
    }
}