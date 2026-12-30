<?php namespace MongoDB;

/**
 * The parts of the mongodb extension used by the framework. They keep their parameters.
 */
namespace MongoDB\BSON;

class Regex
{
    public $parameters;

    public function __construct(...$parameters)
    {
        $this->parameters = $parameters;
    }
}

namespace MongoDB\Driver;

class Manager
{
    public $parameters, $calls = [], $results = [];

    public function __construct(...$parameters)
    {
        $this->parameters = $parameters;
    }

    public function __call($method, $parameters)
    {
        $this->calls[] = array_merge([$method], $parameters);

        $result = array_shift($this->results);

        if( $result instanceof \Exception )
        {
            throw $result;
        }

        return new Cursor($result ?? []);
    }
}

class Cursor
{
    private $rows;

    public function __construct($rows)
    {
        $this->rows = $rows;
    }

    public function toArray()
    {
        return $this->rows;
    }

    public function setTypeMap(array $map)
    {

    }

    public function getInsertedCount()
    {
        return count($this->rows);
    }

    public function getDeletedCount()
    {
        return count($this->rows);
    }

    public function getModifiedCount()
    {
        return count($this->rows);
    }
}

class Command extends \MongoDB\BSON\Regex {}

class Query extends \MongoDB\BSON\Regex {}

class Session extends \MongoDB\BSON\Regex {}

class ReadConcern extends \MongoDB\BSON\Regex {}

class WriteConcern extends \MongoDB\BSON\Regex {}

class ReadPreference extends \MongoDB\BSON\Regex {}

class BulkWrite
{
    public $operations = [];

    public function __call($method, $parameters)
    {
        $this->operations[] = array_merge([$method], $parameters);
    }
}

namespace MongoDB\Driver\Exception;

class RuntimeException extends \RuntimeException {}
