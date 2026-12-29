<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Domain\ValidationException;
use LaVolta\Service\MediaService;
use LaVolta\Tests\Support\DatabaseTestCase;

/** Migration 0005: photographs "da verificare", address of the source and part that stays visible. */
final class RightsStatusTest extends DatabaseTestCase
{
    private function photo(): int
    {
        $this->db->prepare("INSERT INTO {{media}} (file_key, width, height, source_type, variant_widths, bytes_total, content_hash, alt_it, provenance_declared) VALUES (?, 100, 100, 'jpeg', '100', 100, ?, 'Il cortile', 1)")
            ->execute([bin2hex(random_bytes(16)), hash('sha256', random_bytes(8))]);
        return (int) $this->db->lastInsertId();
    }

    public function testOnlyTheDeclarationOfTheOwnerMakesAPhotographVerified(): void
    {
        $service = new MediaService($this->db);
        $id = $this->photo();
        $this->db->exec("UPDATE {{media}} SET rights_status = 'to_verify'");
        try {
            $service->markVerified($id, false);
            self::fail('without the box');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('provenance', $e->errors());
        }
        self::assertSame('to_verify', $service->find($id)['rights_status']);
        $service->markVerified($id, true);
        self::assertSame('verified', $service->find($id)['rights_status']);
    }

    public function testTheAddressOfTheSourceAndTheFocusAreCheckedAndKeptWhenNotGiven(): void
    {
        $service = new MediaService($this->db);
        $id = $this->photo();
        $meta = ['alt_it' => 'Il cortile', 'alt_en' => '', 'credit' => 'Autore'];
        foreach ([['credit_url' => 'http://example.test'], ['credit_url' => 'javascript:alert(1)'], ['focus' => 'sopra']] as $bad) {
            try {
                $service->updateDetails($id, $meta + $bad, (int) $service->find($id)['row_version']);
                self::fail(implode('', $bad));
            } catch (ValidationException $e) {
                self::assertArrayHasKey(array_key_first($bad), $e->errors());
            }
        }
        $service->updateDetails($id, $meta + ['credit_url' => 'https://example.test/foto', 'focus' => 'left-top'], (int) $service->find($id)['row_version']);
        $service->updateDetails($id, ['credit' => 'Altro'] + $meta, (int) $service->find($id)['row_version']);
        $row = $service->find($id);
        self::assertSame(['https://example.test/foto', 'left-top', 'Altro'], [$row['credit_url'], $row['focus'], $row['credit']]);
    }
}
