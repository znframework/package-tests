<?php namespace ZN\Test;

/**
 * Replaces the functions of a missing extension or an external system during a test.
 * 
 * The framework calls these functions unqualified within a namespace. 
 * PHP looks for the function in that namespace first, so a function with the same 
 * name is defined there. It calls the original function unless a fake is active.
 * 
 * define() must be called at the top of the test file, before any test runs. 
 */
class FakeFunctions
{
    /**
     * Keeps active fakes.
     * 
     * @var array
     */
    protected static $fakes = [];

    /**
     * Keeps calls of active fakes.
     * 
     * @var array
     */
    protected static $calls = [];

    /**
     * Defines functions in the namespace.
     * 
     * @param string $namespace
     * @param array  $functions - ['name', 'name' => 'signature']
     */
    public static function define(string $namespace, array $functions)
    {
        foreach( $functions as $function => $signature )
        {
            if( is_int($function) )
            {
                $function  = $signature;
                $signature = '...$parameters';
            }

            if( function_exists($namespace . '\\' . $function) )
            {
                continue;
            }

            preg_match_all('/&?(\.{3})?\$\w+/', $signature, $match);

            $arguments = implode(', ', array_map(function($argument){ return ltrim($argument, '&'); }, $match[0]));

            $references = implode(', ', array_map(function($argument)
            { 
                return strpos($argument, '...') !== false ? '' : ( $argument[0] === '&' ? $argument : ltrim($argument, '&') ); 

            }, $match[0]));

            $list = strpos($signature, '...') !== false ? '$parameters' : '[' . $references . ']';

            eval
            (
                'namespace ' . $namespace . '; function ' . $function . '(' . $signature . ')
                {
                    return \\' . self::class . '::isActive("' . $function . '")
                         ? \\' . self::class . '::call("' . $function . '", ' . $list . ')
                         : \\' . $function . '(' . $arguments . ');
                }'
            );
        }
    }

    /**
     * Activates fakes. A fake that is not callable is used as the return value.
     * 
     * @param array $fakes
     */
    public static function start(array $fakes)
    {
        self::$fakes = $fakes;
        self::$calls = [];
    }

    /**
     * Deactivates all fakes.
     */
    public static function stop()
    {
        self::$fakes = [];
    }

    /**
     * Gets the parameters of calls.
     * 
     * @param string $function
     * 
     * @return array
     */
    public static function calls(string $function) : array
    {
        return self::$calls[$function] ?? [];
    }

    /**
     * Whether the function is replaced.
     * 
     * @param string $function
     * 
     * @return bool
     */
    public static function isActive(string $function) : bool
    {
        return array_key_exists($function, self::$fakes);
    }

    /**
     * Calls the fake.
     * 
     * @param string $function
     * @param array  $parameters
     * 
     * @return mixed
     */
    public static function call(string $function, array $parameters)
    {
        self::$calls[$function][] = array_values($parameters);

        $fake = self::$fakes[$function];

        return $fake instanceof \Closure ? $fake(...$parameters) : $fake;
    }
}
