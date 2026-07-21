<?php

use Normalizer;

final class AppService
{
    private Redis $redis;

    public function __construct(Redis $redis)
    {
        $this->redis = $redis;
    }

    public function run(string $value, CurlHandle $handle): string
    {
        curl_exec($handle);
        $cached = $this->redis->get('cache-key');

        return (string) Normalizer::normalize($cached ?? $value);
    }
}

function app_main(string $value): string
{
    $redis = new Redis();
    $redis->set('cache-key', $value);
    curl_init();

    return $value;
}
