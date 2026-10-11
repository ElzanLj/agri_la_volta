<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Database\Migrator;
use PDO;

/** Runs the content import of migration 0013 the way the migrator does (statement by statement, on one connection). */
final class ContentImport
{
    public const FILE = __DIR__ . '/../../migrations/0013_content_import.sql';

    /** @param ?string $sql the file text; null = the real file */
    public static function run(PDO $db, ?string $sql = null): void
    {
        foreach (Migrator::splitStatements($sql ?? (string) file_get_contents(self::FILE)) as $statement) {
            $result = $db->query($statement);
            if ($result !== false) {
                $result->closeCursor();
            }
        }
    }

    /** What content/<lang>.php says today. @return array<string, string> */
    public static function texts(string $locale): array
    {
        return require __DIR__ . '/../../content/' . $locale . '.php';
    }

    /** @return array<string, list<array{title: string, body: string}>> the hidden sections of migration 0013 (Italian) */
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
