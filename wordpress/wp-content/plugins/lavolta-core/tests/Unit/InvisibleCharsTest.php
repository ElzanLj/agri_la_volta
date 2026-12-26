<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Http\InvisibleChars;
use PHPUnit\Framework\TestCase;

/** Ported from tests/Unit/HardeningUnitTest.php of the old site. */
final class InvisibleCharsTest extends TestCase
{
    public function testInvisibleAndDirectionControlCharactersAreRemoved(): void
    {
        $dirty = "Ro\u{200B}ssi\u{202E}\u{200F}\u{FEFF}\u{2066}x\u{2069}\u{202A}";

        self::assertSame('Rossix', InvisibleChars::strip($dirty));
    }

    public function testVisibleTextAccentsEmojiAndNewlinesAreKept(): void
    {
        $text = "Zoë Müller – “Città”\n😀 Nuova riga\tcon tab";

        self::assertSame($text, InvisibleChars::strip($text));
        self::assertSame('', InvisibleChars::strip(''));
    }

    public function testTextThatIsNotValidUtf8IsLeftAsItIs(): void
    {
        self::assertSame("abc\xFF", InvisibleChars::strip("abc\xFF"));
    }
}
