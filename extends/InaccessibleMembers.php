<?php namespace ZN\Test;

/**
 * Provides access to protected members of framework classes.
 */
trait InaccessibleMembers
{
    /**
     * Creates an instance without connecting to the external system.
     */
    protected function withoutConstructor(string $class, array $properties = [])
    {
        $instance = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

        foreach( $properties as $name => $value )
        {
            $this->setProperty($instance, $name, $value);
        }

        return $instance;
    }

    protected function setProperty($target, string $name, $value)
    {
        $class = is_object($target) ? get_class($target) : $target;

        \Closure::bind(function() use($target, $name, $value)
        { 
            is_object($target) ? $target->$name = $value : static::$$name = $value;

        }, NULL, $class)();
    }

    protected function getProperty($target, string $name)
    {
        $class = is_object($target) ? get_class($target) : $target;

        return \Closure::bind(function() use($target, $name)
        { 
            return is_object($target) ? $target->$name : static::$$name;

        }, NULL, $class)();
    }

    protected function invoke($target, string $method, ...$parameters)
    {
        $class = is_object($target) ? get_class($target) : $target;

        return \Closure::bind(function() use($target, $method, $parameters)
        { 
            return is_object($target) ? $target->$method(...$parameters) : static::$method(...$parameters);

        }, NULL, $class)();
    }
}
