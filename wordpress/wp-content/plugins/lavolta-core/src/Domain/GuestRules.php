<?php

declare(strict_types=1);

namespace LaVolta\Domain;

/**
 * The rules an apartment puts on the people of a request, in one place: capacity, minimum number of people, children, pets.
 * Pure: it reads an `apartments` row and a GuestCounts, never the database. The public list of apartments and the search for
 * alternative dates use it; BookingService applies the same rules (with the same codes) when a request is stored.
 */
final class GuestRules
{
    /**
     * The first rule the group breaks, or null when the apartment can take it.
     *
     * @param array<string, mixed> $apartment a row of `apartments`
     * @return array{field: string, code: string, context: array<string, int>}|null
     */
    public static function violation(array $apartment, GuestCounts $guests): ?array
    {
        $maxGuests = self::intOrNull($apartment['max_guests'] ?? null);
        if ($guests->exceedsCapacity($maxGuests)) {
            return ['field' => 'guests', 'code' => 'over_capacity', 'context' => []];
        }
        $minGuests = ((int) ($apartment['min_guests_enabled'] ?? 0)) === 1 ? self::intOrNull($apartment['min_guests'] ?? null) : null;
        if ($guests->belowMinimum($minGuests)) {
            return ['field' => 'guests', 'code' => 'below_min_guests', 'context' => ['min' => (int) $minGuests, 'min_guests' => (int) $minGuests]];
        }
        $maxChildren = self::intOrNull($apartment['max_children'] ?? null);
        if ($maxChildren !== null && $guests->children > $maxChildren) {
            return ['field' => 'children', 'code' => 'too_many_children', 'context' => ['max' => $maxChildren, 'max_children' => $maxChildren]];
        }
        $maxPets = self::intOrNull($apartment['max_pets'] ?? null);
        if ($maxPets !== null && $guests->pets > $maxPets) {
            return ['field' => 'pets', 'code' => $maxPets === 0 ? 'pets_not_allowed' : 'too_many_pets', 'context' => ['max' => $maxPets, 'max_pets' => $maxPets]];
        }
        return null;
    }

    private static function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
