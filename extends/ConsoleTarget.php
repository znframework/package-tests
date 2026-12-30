<?php namespace ZN\Test;

/**
 * Target of console commands.
 */
class ConsoleTarget
{
    public function sum($a, $b)
    {
        return (int) $a + (int) $b;
    }
}
