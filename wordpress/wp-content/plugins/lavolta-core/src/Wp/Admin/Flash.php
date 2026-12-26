<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use LaVolta\Wp\Auth\SessionData;

/** One-shot messages shown on the next page of the plugin, kept with the data of the session (SessionData). */
final class Flash
{
    private const KEY = 'lavolta_flash';
    private const MAX = 5;

    public static function ok(string $message): void
    {
        self::add('ok', $message);
    }

    /** Something to know, not a failure: the change was saved. */
    public static function warning(string $message): void
    {
        self::add('warning', $message);
    }

    public static function error(string $message): void
    {
        self::add('error', $message);
    }

    /** @return list<array{type: string, message: string}> */
    public static function pull(): array
    {
        $messages = SessionData::current()[self::KEY] ?? [];
        if (!is_array($messages) || $messages === []) {
            return [];
        }
        SessionData::changeCurrent(static function (array $s): array {
            unset($s[self::KEY]);
            return $s;
        });
        return array_values($messages);
    }

    private static function add(string $type, string $message): void
    {
        SessionData::changeCurrent(static function (array $s) use ($type, $message): array {
            $messages = is_array($s[self::KEY] ?? null) ? $s[self::KEY] : [];
            $messages[] = ['type' => $type, 'message' => $message];
            $s[self::KEY] = array_slice($messages, -self::MAX);
            return $s;
        });
    }
}
