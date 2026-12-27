<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Site\Seo;
use PHPUnit\Framework\TestCase;

/** How the <title> and the description of a page are built (used by the plugin's Head). */
final class HeadTextTest extends TestCase
{
    public function testTheTitleCarriesTheNameOfTheFarmOnce(): void
    {
        self::assertSame('Contatti – Agriturismo La Volta', Seo::pageTitle('Contatti', 'Agriturismo La Volta'));
        self::assertSame('Agriturismo La Volta', Seo::pageTitle('', 'Agriturismo La Volta'));
        self::assertSame('Agriturismo La Volta', Seo::pageTitle('Agriturismo La Volta', 'Agriturismo La Volta'));
    }

    public function testADescriptionIsOneLineOfAtMost155Characters(): void
    {
        self::assertSame('', Seo::excerpt("  \n "));
        self::assertSame('Uno due tre', Seo::excerpt("  Uno\n\n due\ttre "));
        self::assertSame(str_repeat('è', 155), Seo::excerpt(str_repeat('è', 155)), '155 characters are kept whole');
        $cut = Seo::excerpt(str_repeat('è', 156));
        self::assertSame(155, mb_strlen($cut));
        self::assertSame(str_repeat('è', 154) . '…', $cut);
        self::assertSame(str_repeat('a', 153) . '…', Seo::excerpt(str_repeat('a', 153) . ' bbbb'), 'no space before the dots');
    }
}
