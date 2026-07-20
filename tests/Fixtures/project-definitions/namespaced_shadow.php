<?php

namespace App;

function curl_exec($value)
{
    return $value;
}

class Redis
{
}

interface Cacheable
{
}

trait UsesCache
{
}

enum Status
{
    case Ready;
}

curl_exec("value");