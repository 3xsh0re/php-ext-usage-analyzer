<?php

$ext = 'openssl';
$requirements = [
    'php' => [
        'curl',
        'openssl',
    ],
];

foreach ($requirements as $group) {
    foreach ($group as $item) {
        extension_loaded($item);
    }
}

extension_loaded($ext);
extension_loaded('pdo_mysql');

$options = [
    PDO::MYSQL_ATTR_SSL_CA => '/tmp/ca.pem',
];
