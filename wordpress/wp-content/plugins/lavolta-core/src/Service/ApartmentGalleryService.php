<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\StateException;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Support\AuditLog;
use PDO;

/**
 * The photo gallery of an apartment: photographs of the library, in order (the first is the cover), at most 20.
 *
 * Every action names the apartment AND the gallery entry: an entry that belongs to another apartment is refused as "not
 * found", so changing the ids in a form can never touch somebody else's gallery.
 */
final class ApartmentGalleryService
{
    public const MAX_PHOTOS = 20;

    private TransactionRunner $tx;
    private AuditLog $audit;
    private ApartmentRepository $apartments;

    public function __construct(private PDO $db)
    {
        $this->tx = new TransactionRunner($db);
        $this->audit = new AuditLog($db);
        $this->apartments = new ApartmentRepository($db);
    }

    /** @return list<array<string, mixed>> the gallery in order: the entry id as 'entry_id' and the media columns */
    public function gallery(int $apartmentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id AS entry_id, p.sort_order, m.* FROM {{apartment_photos}} p JOIN {{media}} m ON m.id = p.media_id
              WHERE p.apartment_id = ? ORDER BY p.sort_order, p.id'
        );
        $stmt->execute([$apartmentId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> photographs of the library that are not in this gallery yet */
    public function available(int $apartmentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT m.* FROM {{media}} m WHERE m.id NOT IN (SELECT media_id FROM {{apartment_photos}} WHERE apartment_id = ?) ORDER BY m.id DESC'
        );
        $stmt->execute([$apartmentId]);
        return $stmt->fetchAll();
    }

    /** @throws StateException|BusyException */
    public function add(int $apartmentId, int $mediaId): void
    {
        $this->tx->run(function () use ($apartmentId, $mediaId): void {
            $this->apartments->lockForUpdate($apartmentId) ?? throw new StateException('apartment_not_found');
            $stmt = $this->db->prepare('SELECT id FROM {{media}} WHERE id = ?');
            $stmt->execute([$mediaId]);
            if ($stmt->fetchColumn() === false) {
                throw new StateException('media_not_found');
            }
            $stmt = $this->db->prepare('SELECT COUNT(*), COALESCE(MAX(sort_order), 0) FROM {{apartment_photos}} WHERE apartment_id = ?');
            $stmt->execute([$apartmentId]);
            [$count, $last] = array_map('intval', $stmt->fetch(PDO::FETCH_NUM));
            if ($count >= self::MAX_PHOTOS) {
                throw new StateException('gallery_full');
            }
            $stmt = $this->db->prepare('SELECT 1 FROM {{apartment_photos}} WHERE apartment_id = ? AND media_id = ?');
            $stmt->execute([$apartmentId, $mediaId]);
            if ($stmt->fetchColumn() !== false) {
                throw new StateException('photo_already_in_gallery');
            }
            $this->db->prepare('INSERT INTO {{apartment_photos}} (apartment_id, media_id, sort_order) VALUES (?, ?, ?)')->execute([$apartmentId, $mediaId, $last + 10]);
            $this->audit->record('apartment', $apartmentId, 'photo_added', 'Foto aggiunta alla galleria', null, ['media_id' => $mediaId]);
        });
    }

    /** @param 'up'|'down' $direction @throws StateException|BusyException */
    public function move(int $apartmentId, int $entryId, string $direction): void
    {
        $this->tx->run(function () use ($apartmentId, $entryId, $direction): void {
            $this->apartments->lockForUpdate($apartmentId) ?? throw new StateException('apartment_not_found');
            $stmt = $this->db->prepare('SELECT id FROM {{apartment_photos}} WHERE apartment_id = ? ORDER BY sort_order, id');
            $stmt->execute([$apartmentId]);
            $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $position = array_search($entryId, $ids, true);
            if ($position === false) {
                throw new StateException('photo_not_found'); // not in THIS apartment's gallery
            }
            $target = $direction === 'up' ? $position - 1 : $position + 1;
            if ($target < 0 || $target >= count($ids)) {
                return;
            }
            [$ids[$position], $ids[$target]] = [$ids[$target], $ids[$position]];
            $update = $this->db->prepare('UPDATE {{apartment_photos}} SET sort_order = ? WHERE id = ? AND apartment_id = ?');
            foreach ($ids as $index => $id) {
                $update->execute([($index + 1) * 10, $id, $apartmentId]);
            }
            $this->audit->record('apartment', $apartmentId, 'photo_moved', 'Foto spostata nella galleria', null, ['entry_id' => $entryId, 'direction' => $direction]);
        });
    }

    /** Removes the photograph from the gallery (the photograph stays in the library). @throws StateException|BusyException */
    public function remove(int $apartmentId, int $entryId): void
    {
        $this->tx->run(function () use ($apartmentId, $entryId): void {
            $this->apartments->lockForUpdate($apartmentId) ?? throw new StateException('apartment_not_found');
            $stmt = $this->db->prepare('SELECT media_id FROM {{apartment_photos}} WHERE id = ? AND apartment_id = ?');
            $stmt->execute([$entryId, $apartmentId]);
            $mediaId = $stmt->fetchColumn();
            if ($mediaId === false) {
                throw new StateException('photo_not_found');
            }
            $this->db->prepare('DELETE FROM {{apartment_photos}} WHERE id = ? AND apartment_id = ?')->execute([$entryId, $apartmentId]);
            $this->audit->record('apartment', $apartmentId, 'photo_removed', 'Foto tolta dalla galleria', ['media_id' => (int) $mediaId], null);
        });
    }
}
