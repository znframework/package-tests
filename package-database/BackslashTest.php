<?php namespace ZN\Database;

use DB;

class BackslashTest extends DatabaseExtends
{
    protected function encoder(string $driver)
    {
        return new Class($driver) extends Connection
        {
            public function __construct($driver)
            {
                $this->driver = $driver;
            }

            public function __destruct(){}

            public function encode($data)
            {
                return $this->nailEncode($data);
            }

            public function encodeExpression($data)
            {
                return $this->nailEncodeExpression($data);
            }
        };
    }

    public function testMySQLiDoublesBackslash()
    {
        $encoder = $this->encoder('mysqli');

        $this->assertSame('Project\\\\Controllers', $encoder->encode('Project\\Controllers'));
        $this->assertSame('{\\\\"a\\\\":1}', $encoder->encode('{\\"a\\":1}'));
        $this->assertSame('\\\\&#39;', $encoder->encode('\\\''));
        $this->assertSame('NULL', $encoder->encode(NULL));
    }

    public function testOtherDriversKeepBackslash()
    {
        foreach( ['sqlite', 'postgres', 'sqlserver', 'oracle', 'odbc'] as $driver )
        {
            $this->assertSame('Project\\Controllers', $this->encoder($driver)->encode('Project\\Controllers'));
            $this->assertSame('&#39;', $this->encoder($driver)->encode('\''));
        }
    }

    public function testExpressionKeepsBackslash()
    {
        $this->assertSame('REPLACE(name, "\\\\", "/")', $this->encoder('mysqli')->encodeExpression('REPLACE(name, "\\\\", "/")'));
        $this->assertSame('NULL', $this->encoder('mysqli')->encodeExpression(NULL));
    }

    public function testInsertUpdateSelectRoundTrip()
    {
        $name = 'Project\\Controllers\\Home';
        $json = json_encode(['url' => 'http://a/b', 'text' => "1\n2", 'quote' => '"x"']);

        DB::insert('persons', ['name' => $name, 'surname' => $json]);

        $this->assertSame($json, DB::where('name', $name)->persons()->row()->surname);

        DB::where('name', $name)->update('persons', ['surname' => $name]);

        $this->assertSame($name, DB::where('surname', $name)->persons()->row()->surname);

        DB::where('name', $name)->delete('persons');
    }
}
