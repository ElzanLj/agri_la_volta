<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Security\OriginCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OriginCheckTest extends TestCase
{
    private const SITE = 'https://lavolta.example/wp-admin/';

    /** @return array<string, array{string, string, bool}> Origin, Referer, allowed */
    public static function cases(): array
    {
        return [
            'no hint' => ['', '', true],
            'same origin' => ['https://lavolta.example', '', true],
            'same origin, default port and capitals' => ['https://LaVolta.example:443', '', true],
            'same referer' => ['', 'https://lavolta.example/wp-admin/admin.php?page=lavolta', true],
            'opaque' => ['null', '', false],
            'another site' => ['https://evil.example', '', false],
            'another site in the referer' => ['', 'https://evil.example/x', false],
            'lookalike' => ['https://lavolta.example.evil.example', '', false],
            'plain http' => ['http://lavolta.example', '', false],
            'another port' => ['https://lavolta.example:8443', '', false],
            'Origin wins over a good referer' => ['https://evil.example', 'https://lavolta.example/', false],
            'not an address' => ['lavolta.example', '', false],
        ];
    }

    #[DataProvider('cases')]
    public function testOnlyThisSiteIsAllowed(string $origin, string $referer, bool $allowed): void
    {
        self::assertSame($allowed, OriginCheck::allowed($origin, $referer, self::SITE));
    }

    public function testASiteAddressThatIsNotOneRefusesAnyHint(): void
    {
        self::assertFalse(OriginCheck::allowed('https://lavolta.example', '', ''));
    }
}
