<?php namespace ZN\Test;

/**
 * Provides access to protected members of framework classes.
 */
trait InaccessibleMembers
{
    /**
     * Keeps static property values. [[class, property, value], ...]
     * 
     * @var array
     */
    protected $keptStatics = [];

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

    /**
     * Keeps the values of static properties until restoreStatics() is called.
     * 
     * @param array $properties - ['class' => ['property', ...]]
     */
    protected function keepStatics(array $properties)
    {
        foreach( $properties as $class => $names )
        {
            foreach( $names as $name )
            {
                $this->keptStatics[] = [$class, $name, $this->getProperty($class, $name)];
            }
        }
    }

    protected function restoreStatics()
    {
        foreach( $this->keptStatics as [$class, $name, $value] )
        {
            $this->setProperty($class, $name, $value);
        }

        $this->keptStatics = [];
    }

    /**
     * Keeps the configuration. 
     * 
     * A configuration file is read only once, so all files are loaded before keeping.
     */
    protected function keepConfig()
    {
        foreach( array_merge(glob(SETTINGS_DIR . '*.php'), glob(CONFIG_DIR . '*.php')) as $file )
        {
            \ZN\Config::get(basename($file, '.php'));
        }

        $this->keepStatics([\ZN\Config::class => ['config', 'setConfigs']]);
    }
}
