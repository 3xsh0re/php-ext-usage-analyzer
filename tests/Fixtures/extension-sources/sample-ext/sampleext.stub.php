<?php

namespace {
    function sampleext_ping(): bool {}

    final class SampleExtClient
    {
        public function connect(string $dsn): bool {}
    }
}

namespace SampleExt\Internal {
    final class Inspector
    {
        public static function version(): string {}
    }
}