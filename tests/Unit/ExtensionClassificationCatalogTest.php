<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Classification\ExtensionClassificationCatalog;
use PHPUnit\Framework\TestCase;

final class ExtensionClassificationCatalogTest extends TestCase
{
    public function testNormalizesVersionSuffixedClassificationNames(): void
    {
        $catalog = ExtensionClassificationCatalog::loadDefault();

        $ssh2 = $catalog->lookup('ssh2');
        self::assertSame('pecl', $ssh2['channel']);
        self::assertSame('network-protocol', $ssh2['category']);
        self::assertSame('PEER', $ssh2['boundary_class']);
        self::assertSame('libssh2', $ssh2['external_component']);

        self::assertSame('ssh2', ExtensionClassificationCatalog::normalizeExtensionName('ssh2-1.5.0'));
        self::assertSame('apc', ExtensionClassificationCatalog::normalizeExtensionName('APC-3.1.13'));
        self::assertSame('colopl__colopl_timeshifter', ExtensionClassificationCatalog::normalizeExtensionName('colopl__colopl_timeshifter-2.0.0'));
    }
}
