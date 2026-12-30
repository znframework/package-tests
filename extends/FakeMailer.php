<?php namespace ZN\Test;

/**
 * Collects e-mails instead of sending them.
 */
class FakeMailer
{
    /**
     * Keeps calls. ['method', parameters]
     * 
     * @var array
     */
    public $calls = [];

    /**
     * Return value of the send() method.
     * 
     * @var bool
     */
    public $status = true;

    public function __call($method, $parameters)
    {
        $this->calls[] = [$method, $parameters];

        return $method === 'send' ? $this->status : $this;
    }

    /**
     * Gets the parameters of calls.
     */
    public function sent(string $method) : array
    {
        return array_values(array_map(function($call){ return $call[1]; }, array_filter($this->calls, function($call) use($method)
        { 
            return $call[0] === $method; 
        })));
    }
}
