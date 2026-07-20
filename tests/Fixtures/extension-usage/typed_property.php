<?php

class Cache
{
    private Redis $redis;

    public function getValue()
    {
        return $this->redis->get('x');
    }
}