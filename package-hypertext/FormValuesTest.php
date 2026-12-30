<?php namespace ZN\Hypertext;

use DB;
use Config;
use DBForge;
use ZN\Authorization\PermissionExtends;

/**
 * Tests how form elements are filled with the data of the row and the previous request.
 */
class FormValuesTest extends HypertextExtends
{
    public function tearDown() : void
    {
        $_POST = [];
    }

    /**
     * Creates a form that has the data of a row.
     */
    protected function form(array $row) : Form
    {
        return new class($row) extends Form
        {
            public function __construct($row)
            {
                if( is_callable('parent::__construct') )
                {
                    parent::__construct();
                }

                $this->settings['getrow'] = (object) $row;
            }
        };
    }

    public function testRowValues()
    {
        $form = $this->form(['name' => 'ZN', 'gender' => 'male', 'news' => '1', 'empty' => '', 'langs' => '["php","js"]', 'city' => 2, 'note' => 'text']);

        $this->assertStringContainsString('value="ZN"', (string) $form->text('name'));

        $this->assertStringContainsString('checked', (string) $form->radio('gender', 'male'));
        $this->assertStringNotContainsString('checked', (string) $form->radio('gender', 'female'));

        $this->assertStringContainsString('checked', (string) $form->checkbox('news', '1'));
        $this->assertStringNotContainsString('checked', (string) $form->checkbox('empty', '1'));

        $this->assertStringContainsString('checked', (string) $form->checkbox('langs', 'js'));
        $this->assertStringNotContainsString('checked', (string) $form->checkbox('langs', 'css'));

        // The column may be missing, NULL, numeric or contain an empty list.
        $values = $this->form(['null' => NULL, 'one' => 1, 'zero' => '0', 'list' => '[]']);

        $this->assertStringContainsString('checked', (string) $values->checkbox('one', '1'));

        foreach( ['missing', 'null', 'zero', 'list'] as $name )
        {
            $this->assertStringNotContainsString('checked', (string) $values->checkbox($name, '1'), $name);
        }

        $this->assertStringContainsString('<option value="2" selected="selected">', (string) $form->select('city', [1 => 'A', 2 => 'B']));
        $this->assertStringContainsString('>text</textarea>', (string) $form->textarea('note'));
    }

    public function testPostback()
    {
        $_POST = ['gender' => 'male', 'name' => 'ZN'];

        $form = new Form;

        $this->assertStringContainsString('checked', (string) $form->postBack()->radio('gender', 'male'));
        $this->assertStringNotContainsString('checked', (string) $form->postBack()->checked()->radio('gender', 'female'));
        $this->assertStringContainsString('value="ZN"', (string) $form->postBack()->text('name', 'default'));
    }

    public function testMultiselect()
    {
        $output = (string) (new Form)->multiselect('langs', ['php' => 'PHP', 'js' => 'JS', 'css' => 'CSS'], ['php', 'js']);

        $this->assertStringContainsString('multiple="multiple"', $output);
        $this->assertSame(2, substr_count($output, 'selected="selected"'));

        # Json data can be used.
        $output = (string) (new Form)->multiselect('langs', ['php' => 'PHP', 'js' => 'JS', 'css' => 'CSS'], '["css"]');

        $this->assertStringContainsString('<option value="css" selected="selected">', $output);
        $this->assertSame(1, substr_count($output, 'selected="selected"'));
    }

    public function testSelectWithQueryAndClosure()
    {
        DBForge::createTable('IF NOT EXISTS formvalues', ['id' => [DB::int(11)], 'name' => [DB::varchar(20)]]);

        DB::insert('formvalues', ['id' => 1, 'name' => 'first']);
        DB::insert('formvalues', ['id' => 2, 'name' => 'second']);

        $form = new Form;

        $output = (string) $form->query('SELECT * FROM formvalues')->select('row', ['id' => 'name'], 2);

        $this->assertStringContainsString('<option value="1">first</option>', $output);
        $this->assertStringContainsString('<option value="2" selected="selected">second</option>', $output);

        $output = (string) (new Form)->table('formvalues')->select('row', ['id' => function($row){ return $row->id . '-' . $row->name; }]);

        $this->assertStringContainsString('<option value="2">2-second</option>', $output);

        DBForge::dropTable('formvalues');
    }

    public function testValidationMessage()
    {
        $output = (string) (new Form)->vMessage('Example Message')->text('name');

        $this->assertStringContainsString("setCustomValidity('Example Message')", $output);
    }

    public function testBootstrapGroups()
    {
        $form = new Form;

        $this->assertStringContainsString('class="big form-control"', (string) $form->group('row')->class('big')->text('name'));
        $this->assertStringContainsString('<div class="radio form-group form-group-inline">', (string) $form->group('inline')->radio('gender'));
        $this->assertStringContainsString('<label class="checkbox-inline">', (string) $form->group()->label('Name', 'inline')->checkbox('name'));
    }

    public function testTriggerDataTypes()
    {
        $form = new Form;

        ob_start();

        $form->serializer('home/save', '.result', 'json');
        $form->serializer('home/save', '.result', ['timeout' => 100]);

        $output = ob_get_clean();

        $this->assertStringContainsString('dataType:"json",', $output);
        $this->assertStringContainsString('"timeout":100,', $output);
    }

    public function testPermissionWithoutRole()
    {
        $roleId = PermissionExtends::$roleId;

        PermissionExtends::$roleId = NULL;

        try
        {
            (new Form)->perm('delete')->text('name');

            $this->fail('An exception was expected.');
        }
        catch( Exception\PermissionRoleIdException $e )
        {
            $this->assertIsString($e->getMessage());
        }
        finally
        {
            PermissionExtends::$roleId = $roleId;
        }
    }
}
