<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use InvalidArgumentException;
use LaVolta\Database\PrefixedPdo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The placeholders of the table names, without a database (bound values: Integration/PrefixedPdoTest). */
final class PrefixTest extends TestCase
{
    public function testTableAndPrefixPlaceholdersAreExpanded(): void
    {
        self::assertSame(
            'SELECT * FROM `wp_lavolta_bookings` JOIN wp_lavolta_apartments ON 1; CONSTRAINT `wp_fk_x`',
            PrefixedPdo::expandWith('wp_', 'SELECT * FROM `{{bookings}}` JOIN {{apartments}} ON 1; CONSTRAINT `{{_}}fk_x`'),
        );
        self::assertSame('lavolta_media', PrefixedPdo::expandWith('', '{{media}}'));
    }

    /** @return array<string, array{string}> */
    public static function unknown(): array
    {
        return ['unknown table' => ['{{users}}'], 'typo' => ['{{booking}}'], 'upper case' => ['{{Bookings}}'], 'spaces' => ['{{ bookings }}'], 'empty' => ['{{}}']];
    }

    #[DataProvider('unknown')]
    public function testAnUnknownNameIsAnError(string $placeholder): void
    {
        $this->expectException(InvalidArgumentException::class);
        PrefixedPdo::expandWith('wp_', 'SELECT * FROM ' . $placeholder);
    }

    public function testAPrefixThatCouldChangeTheStatementIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PrefixedPdo('wp_`; DROP TABLE x; --', 'mysql:host=unused');
    }
}
