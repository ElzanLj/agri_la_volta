<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support;

use LaVolta\Database\Migrator;
use LaVolta\Support\Paths;
use PDO;

/** Puts back the page texts of the seed (DatabaseTestCase empties them before every test). */
final class SeededContent
{
    public static function run(PDO $db): void
    {
        $sql = (string) file_get_contents(Paths::plugin('migrations/0002_seed.sql'));
        foreach (Migrator::splitStatements($sql) as $statement) {
            if (str_starts_with($statement, 'INSERT INTO `{{page_')) {
                $db->exec($statement);
            }
        }
    }

    /** What content/<lang>.php says today. @return array<string, string> */
    public static function texts(string $locale): array
    {
        return require __DIR__ . '/../../content/' . $locale . '.php';
    }

    /** @return array<string, list<array{title: string, body: string}>> the hidden sections of the seed (Italian) */
    public static function proposals(): array
    {
        return require __DIR__ . '/../fixtures/content_import/proposals.php';
    }

    /**
     * The visible legal sections that must come out of content/<lang>.php: page => list of [title, body].
     *
     * @return array<string, list<array{string, string}>>
     */
    public static function legal(string $locale): array
    {
        $c = self::texts($locale);
        $one = static fn (string $page, string $h, string $p): array => [$c["$page.$h"], $c["$page.$p"]];
        return [
            'privacy' => [
                $one('privacy', 'data.h', 'data.p'),
                $one('privacy', 'purpose.h', 'purpose.p'),
                $one('privacy', 'security.h', 'security.p'),
                [$c['privacy.todo.h'], implode("\n", array_map(static fn (string $k): string => '- ' . $c["privacy.todo.$k"], ['controller', 'basis', 'retention', 'recipients', 'rights']))],
            ],
            'cookies' => [
                $one('cookies', 'public.h', 'public.p'),
                $one('cookies', 'admin.h', 'admin.p'),
                $one('cookies', 'future.h', 'future.p'),
            ],
        ];
    }
}
