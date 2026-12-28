<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Database\RowVersion;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Media\MediaException;
use LaVolta\Media\MediaLimits;
use LaVolta\Media\MediaPaths;
use LaVolta\Service\MediaService;
use PHPUnit\Framework\Attributes\DataProvider;
use LaVolta\Tests\Support\DatabaseTestCase;
use LaVolta\Tests\Support\ImageFixtures;

/** Prompt 19: the photo library, against the test database and private temporary folders. */
final class MediaServiceTest extends DatabaseTestCase
{
    private ImageFixtures $fx;
    private MediaService $media;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fx = new ImageFixtures();
        $this->media = new MediaService($this->db);
    }

    protected function tearDown(): void
    {
        foreach ([MediaPaths::storageRoot(), MediaPaths::publicRoot()] as $dir) {
            $this->unblock($dir);
        }
        parent::tearDown();
    }

    /** A file where the folder should be: unlike the permissions, it stops root too. */
    private function block(string $dir): void
    {
        MediaService::removeDir($dir);
        file_put_contents($dir, 'not a folder');
    }

    private function unblock(string $dir): void
    {
        if (is_file($dir)) {
            unlink($dir);
            mkdir($dir, 0775, true);
        }
    }

    /** What PHP puts in $_FILES for a file chosen in the form. @return array{name: string, tmp_name: string, error: int, size: int} */
    private function uploaded(string $path, ?string $name = null, int $error = UPLOAD_ERR_OK): array
    {
        return ['name' => $name ?? basename($path), 'tmp_name' => $path, 'error' => $error, 'size' => (int) @filesize($path)];
    }

    /** @param array<string, string> $over */
    private function meta(array $over = []): array
    {
        return $over + ['alt_it' => 'Soggiorno con camino acceso', 'alt_en' => 'Living room with fireplace', 'credit' => '', 'provenance' => '1'];
    }

    /** @param array<string, string> $meta @return array{id: int, key: string, duplicate_of: ?int, width: int, height: int, bytes: int} */
    private function upload(string $path, array $meta = [], ?string $name = null): array
    {
        return $this->media->upload($this->uploaded($path, $name), $this->meta($meta));
    }

    private function countRows(string $table = 'media', string $where = '1=1'): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{{$table}}} WHERE {$where}");
    }

    /** Every file under the two media roots. @return list<string> */
    private function filesOnDisk(): array
    {
        $files = [];
        foreach ([MediaPaths::storageRoot(), MediaPaths::publicRoot()] as $root) {
            if (!is_dir($root)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                if ($entry->isFile()) {
                    $files[] = substr($entry->getPathname(), strlen($root));
                }
            }
        }
        sort($files);
        return $files;
    }

    private function assertNothingLeftBehind(string $message = ''): void
    {
        self::assertSame(0, $this->countRows(), "no row $message");
        self::assertSame([], $this->filesOnDisk(), "no file, no variant, no scratch file $message");
        self::assertSame([], glob(MediaPaths::scratchRoot() . '/*') ?: [], "no scratch folder $message");
    }

    // === Valid uploads ==========================================================

    public function testAJpegBecomesAMasterAndVariantsNamedByARandomKey(): void
    {
        $result = $this->upload($this->fx->jpeg(3000, 2000), [], '../../IMG_0001 vacanza.JPG');

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $result['key']);
        self::assertSame([2400, 1600], [$result['width'], $result['height']], 'the master is at most 2400 px on the long side');

        $row = $this->row('SELECT * FROM {{media}} WHERE id = ?', [$result['id']]);
        self::assertSame($result['key'], $row['file_key']);
        self::assertSame('jpeg', $row['source_type']);
        self::assertSame('480,800,1200,1600', $row['variant_widths']);
        self::assertSame(1, (int) $row['has_webp']);
        self::assertSame(1, (int) $row['provenance_declared']);
        self::assertSame(hash_file('sha256', $this->fx->path('photo.jpg')), $row['content_hash']);

        $total = 0;
        foreach ([480, 800, 1200, 1600] as $width) {
            foreach (['jpg', 'webp'] as $extension) {
                $file = MediaPaths::variant($result['key'], $width, $extension);
                self::assertFileExists($file);
                $size = getimagesize($file);
                self::assertSame($width, $size[0], "$width.$extension width");
                self::assertEqualsWithDelta(1600 * $width / 2400, $size[1], 1.0, 'the proportions are kept');
                $total += filesize($file);
            }
        }
        self::assertFileExists(MediaPaths::master($result['key']));
        $total += filesize(MediaPaths::master($result['key']));
        self::assertSame($total, (int) $row['bytes_total'], 'the quota counts master and variants');
        self::assertSame($total, $result['bytes']);

        // Nothing of the uploaded name reaches the disk: only the key.
        foreach ($this->filesOnDisk() as $file) {
            self::assertStringNotContainsString('IMG_0001', $file);
            self::assertStringNotContainsString('vacanza', $file);
            self::assertStringNotContainsString('..', $file);
        }
        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'media'");
        self::assertSame('created', $audit['action']);
        self::assertStringNotContainsString('IMG_0001', (string) $audit['new_values']);
    }

    public function testVariantsAreNeverLargerThanTheMaster(): void
    {
        $small = $this->upload($this->fx->jpeg(1000, 700));
        self::assertSame('480,800', $this->scalar('SELECT variant_widths FROM {{media}} WHERE id = ?', [$small['id']]), '1200 and 1600 would enlarge');

        $tiny = $this->upload($this->fx->jpeg(300, 200, 'tiny.jpg'));
        self::assertSame('300', $this->scalar('SELECT variant_widths FROM {{media}} WHERE id = ?', [$tiny['id']]), 'a small master still gets one variant, at its own size');
        self::assertFileExists(MediaPaths::variant($tiny['key'], 300, 'jpg'));
    }

    public function testPngAndWebpAreAcceptedToo(): void
    {
        $png = $this->upload($this->fx->png(900, 600), ['alt_it' => 'Prato davanti al casale']);
        $webp = $this->upload($this->fx->webp(900, 600), ['alt_it' => 'Cortile con il pozzo antico']);
        self::assertSame('png', $this->scalar('SELECT source_type FROM {{media}} WHERE id = ?', [$png['id']]));
        self::assertSame('webp', $this->scalar('SELECT source_type FROM {{media}} WHERE id = ?', [$webp['id']]));
        self::assertSame(2, $this->countRows());
    }

    public function testTheMasterAndTheVariantsKeepNoExifOrGps(): void
    {
        $marker = 'GPSLatitude=45.1234 Model=iPhone';
        $result = $this->upload($this->fx->jpegWithExif(1, $marker, 1600, 1000));

        $files = [MediaPaths::master($result['key'])];
        foreach (explode(',', (string) $this->scalar('SELECT variant_widths FROM {{media}} WHERE id = ?', [$result['id']])) as $width) {
            $files[] = MediaPaths::variant($result['key'], (int) $width, 'jpg');
            $files[] = MediaPaths::variant($result['key'], (int) $width, 'webp');
        }
        foreach ($files as $file) {
            $bytes = (string) file_get_contents($file);
            self::assertStringNotContainsString('GPSLatitude', $bytes, basename($file));
            self::assertStringNotContainsString('iPhone', $bytes, basename($file));
            self::assertStringNotContainsString("Exif\0\0", $bytes, basename($file));
            if (str_ends_with($file, '.jpg')) {
                self::assertStringNotContainsString("\xFF\xE1", substr($bytes, 0, 2048), 'no APP1 (EXIF/XMP) segment: ' . basename($file));
            }
        }
    }

    public function testAPhotoTurnedByItsExifOrientationIsStraightened(): void
    {
        // Orientation 6 = "turn 90 degrees clockwise": a 640x480 file becomes 480x640 and its red left half ends up on top.
        $result = $this->upload($this->fx->jpegWithExif(6, 'x', 640, 480));
        self::assertSame([480, 640], [$result['width'], $result['height']]);

        $master = imagecreatefromjpeg(MediaPaths::master($result['key']));
        $top = imagecolorsforindex($master, imagecolorat($master, 240, 40));
        $bottom = imagecolorsforindex($master, imagecolorat($master, 240, 600));
        self::assertGreaterThan(180, $top['red'], 'the red half is on top');
        self::assertGreaterThan(180, $bottom['blue'], 'the blue half is at the bottom');
    }

    public function testATransparentPngGetsAWhiteBackground(): void
    {
        $result = $this->upload($this->fx->png(400, 300, true), ['alt_it' => 'Logo su sfondo trasparente']);
        $master = imagecreatefromjpeg(MediaPaths::master($result['key']));
        $pixel = imagecolorsforindex($master, imagecolorat($master, 50, 50));
        self::assertGreaterThan(240, min($pixel['red'], $pixel['green'], $pixel['blue']), 'white, never black');
    }

    // === Hostile and unusual files =============================================

    /** @return array<string, array{string, string}> fixture method => reason */
    public static function rejectedFiles(): array
    {
        return [
            'php renamed .jpg' => ['phpPretendingToBeAJpeg', 'not_image'],
            'gif/php polyglot' => ['gifPhpPolyglot', 'gif'],
            'svg with script' => ['svgWithScript', 'svg'],
            'gif' => ['gif', 'gif'],
            'heic from an iPhone' => ['heic', 'heic'],
            'cmyk jpeg' => ['cmykJpeg', 'cmyk'],
            '16 bit png' => ['png16bit', 'bit16'],
            'animated png' => ['animatedPng', 'animated'],
            'animated webp' => ['animatedWebp', 'animated'],
            'truncated jpeg' => ['truncatedJpeg', 'truncated'],
            'truncated png' => ['truncatedPng', 'truncated'],
            'empty file' => ['empty', 'empty'],
            'declared size is a bomb' => ['pngBomb', 'too_many_pixels'],
        ];
    }

    #[DataProvider('rejectedFiles')]
    public function testUnusableFilesAreRefusedWithAMessageAndLeaveNothing(string $fixture, string $reason): void
    {
        $path = $this->fx->{$fixture}();
        $peakBefore = memory_get_peak_usage(true);

        try {
            $this->upload($path);
            self::fail('the file should have been refused');
        } catch (ValidationException $e) {
            self::assertSame(['file' => 'file_rejected'], $e->errors());
            self::assertSame($reason, $e->context()['file_reason']);
            $message = (string) $e->context()['messages']['file'];
            self::assertNotSame('', $message);
            self::assertStringNotContainsString(basename($path), $message, 'the message never repeats the file name');
            self::assertStringNotContainsString(sys_get_temp_dir(), $message, 'nor a path');
        }
        self::assertLessThan(60 * 1024 * 1024, memory_get_peak_usage(true) - $peakBefore, 'the rejection happened before decoding');
        $this->assertNothingLeftBehind($fixture);
    }

    public function testTheMessagesTellTheOwnerWhatToDo(): void
    {
        $heic = $this->messageFor($this->fx->heic());
        self::assertStringContainsString('Impostazioni › Fotocamera › Formati', $heic);
        self::assertStringContainsString('Più compatibile', $heic);
        self::assertStringContainsString('RGB', $this->messageFor($this->fx->cmykJpeg()));
        self::assertStringContainsString('8 bit', $this->messageFor($this->fx->png16bit()));
        self::assertMatchesRegularExpression('/massimo è \d/', $this->messageFor($this->fx->pngBomb()), 'says the maximum in megapixels');
        self::assertStringContainsString('megapixel', $this->messageFor($this->fx->pngBomb()));
    }

    private function messageFor(string $path): string
    {
        try {
            $this->upload($path);
        } catch (ValidationException $e) {
            return (string) $e->context()['messages']['file'];
        }
        self::fail('should have been refused');
    }

    public function testAFileOverTheLimitIsRefusedBeforeAnythingElse(): void
    {
        $big = $this->fx->write('big.jpg', "\xFF\xD8\xFF" . str_repeat('A', 11 * 1024 * 1024));
        try {
            $this->upload($big);
            self::fail('should be refused');
        } catch (ValidationException $e) {
            self::assertSame('too_big', $e->context()['file_reason']);
            self::assertStringContainsString('troppo grande', (string) $e->context()['messages']['file']);
        }
        $this->assertNothingLeftBehind();
    }

    #[DataProvider('uploadErrors')]
    public function testIncompleteOrFailedUploadsAreRefused(int $error, string $reason): void
    {
        try {
            $this->media->upload($this->uploaded($this->fx->jpeg(), null, $error), $this->meta());
            self::fail('should be refused');
        } catch (ValidationException $e) {
            self::assertSame($reason, $e->context()['file_reason']);
        }
        $this->assertNothingLeftBehind();
    }

    /** @return array<string, array{int, string}> */
    public static function uploadErrors(): array
    {
        return [
            'partial' => [UPLOAD_ERR_PARTIAL, 'partial'],
            'bigger than the server allows' => [UPLOAD_ERR_INI_SIZE, 'too_big'],
            'bigger than the form allows' => [UPLOAD_ERR_FORM_SIZE, 'too_big'],
            'no file chosen' => [UPLOAD_ERR_NO_FILE, 'no_file'],
            'no temporary folder' => [UPLOAD_ERR_NO_TMP_DIR, 'upload_failed'],
            'cannot write' => [UPLOAD_ERR_CANT_WRITE, 'upload_failed'],
        ];
    }

    public function testNoFileAtAllIsRefused(): void
    {
        try {
            $this->media->upload(null, $this->meta());
            self::fail('should be refused');
        } catch (ValidationException $e) {
            self::assertSame('no_file', $e->context()['file_reason']);
        }
    }

    public function testCodeHiddenInACommentOrATextChunkDoesNotSurviveTheReencoding(): void
    {
        foreach ([
            $this->fx->jpegWithComment('<?php system($_GET["c"]); ?>'),
            $this->fx->pngWithTextChunk("<?php system('id'); ?>"),
        ] as $path) {
            self::assertStringContainsString('<?php', (string) file_get_contents($path), 'the fixture really carries the code');
            $result = $this->upload($path);

            $files = [MediaPaths::master($result['key'])];
            foreach (explode(',', (string) $this->scalar('SELECT variant_widths FROM {{media}} WHERE id = ?', [$result['id']])) as $width) {
                $files[] = MediaPaths::variant($result['key'], (int) $width, 'jpg');
                $files[] = MediaPaths::variant($result['key'], (int) $width, 'webp');
            }
            foreach ($files as $file) {
                self::assertStringNotContainsString('<?php', (string) file_get_contents($file), basename($file));
                self::assertStringNotContainsString('system(', (string) file_get_contents($file), basename($file));
            }
        }
    }

    public function testOnlyTheFilesTheApplicationNamedAreWrittenWhateverTheUploadedNameIs(): void
    {
        $names = ['../../x.php%00.jpg', "a\0b.jpg", "evil\u{202E}gpj.php", str_repeat('a', 300) . '.jpg', 'photo.php.jpg', '.htaccess', '/etc/passwd', 'C:\\windows\\x.jpg'];
        foreach ($names as $i => $name) {
            $this->upload($this->fx->jpeg(320 + $i, 240, "n$i.jpg"), ['alt_it' => 'Veduta della collina n. ' . ($i + 1)], $name);
        }
        self::assertSame(count($names), $this->countRows());

        foreach ($this->filesOnDisk() as $file) {
            self::assertMatchesRegularExpression('#^/(?:[0-9a-f]{32}\.jpg|[0-9a-f]{2}/[0-9a-f]{32}-\d+\.(?:jpg|webp))$#', $file, "unexpected file: $file");
        }
        self::assertSame([], glob(dirname(MediaPaths::storageRoot()) . '/*.php') ?: []);
    }

    public function testTwoIdenticalUploadsGetDifferentNamesAndTheSecondIsFlaggedAsADuplicate(): void
    {
        $path = $this->fx->jpeg(800, 600);
        $first = $this->upload($path);
        $second = $this->upload($path);

        self::assertNotSame($first['key'], $second['key']);
        self::assertNull($first['duplicate_of']);
        self::assertSame($first['id'], $second['duplicate_of'], 'it is allowed, but the owner is told');
        self::assertSame(2, $this->countRows());
    }

    // === Memory ================================================================

    public function testWithLittleMemoryABigPhotoIsRefusedWithAMessageNotAFatalError(): void
    {
        $original = (string) ini_get('memory_limit');
        $usage = memory_get_usage(true);
        $big = $this->fx->jpeg(3000, 2000); // 6 megapixels
        $small = $this->fx->jpeg(800, 600, 'small.jpg'); // 0.5 megapixels

        try {
            ini_set('memory_limit', (string) ($usage + 64 * 1024 * 1024)); // about 4 megapixels of room
            self::assertLessThan(6.0, MediaLimits::maxMegapixels());
            try {
                $this->upload($big);
                self::fail('the big photo should be refused');
            } catch (ValidationException $e) {
                self::assertSame('too_many_pixels', $e->context()['file_reason']);
                self::assertMatchesRegularExpression('/6 megapixel.*massimo è [\d,]+ megapixel/s', (string) $e->context()['messages']['file']);
            }
            $this->assertNothingLeftBehind();

            $ok = $this->upload($small, ['alt_it' => 'Una foto piccola che entra']);
            self::assertGreaterThan(0, $ok['id']);
        } finally {
            ini_set('memory_limit', $original);
        }
    }

    public function testTheLimitsComeFromTheServerSettings(): void
    {
        self::assertSame(8 * 1024 * 1024, MediaLimits::iniBytes('8M'));
        self::assertSame(2 * 1024 * 1024 * 1024, MediaLimits::iniBytes('2G'));
        self::assertSame(512 * 1024, MediaLimits::iniBytes('512K'));
        self::assertSame(0, MediaLimits::iniBytes('-1'));
        self::assertLessThanOrEqual(MediaLimits::HARD_MAX_BYTES, MediaLimits::maxUploadBytes());
        self::assertGreaterThan(0, MediaLimits::maxUploadBytes());
        self::assertLessThanOrEqual(40.0, MediaLimits::maxMegapixels());
    }

    // === All or nothing ========================================================

    public function testAnUnwritablePublicFolderLeavesNothingBehind(): void
    {
        $this->block(MediaPaths::publicRoot());
        try {
            $this->upload($this->fx->jpeg());
            self::fail('the upload should fail');
        } catch (MediaException $e) {
            self::assertSame('write_failed', $e->reason());
            self::assertStringNotContainsString(MediaPaths::publicRoot(), $e->getMessage(), 'no path in the message');
        }
        $this->unblock(MediaPaths::publicRoot());
        $this->assertNothingLeftBehind();
    }

    public function testAnUnwritableMasterFolderLeavesNothingBehind(): void
    {
        $this->block(MediaPaths::storageRoot());
        try {
            $this->upload($this->fx->jpeg());
            self::fail('the upload should fail');
        } catch (MediaException $e) {
            self::assertSame('write_failed', $e->reason());
        }
        $this->unblock(MediaPaths::storageRoot());
        $this->assertNothingLeftBehind();
    }

    public function testAFailureHalfWayThroughRemovesTheFilesAlreadyMovedAndTheRow(): void
    {
        foreach ([1, 3, 5] as $failAfter) {
            $moved = 0;
            $media = new MediaService($this->db, function (string $file) use (&$moved, $failAfter): void {
                if (++$moved >= $failAfter) {
                    throw new MediaException('write_failed', 'Disco pieno (simulato).');
                }
            });
            try {
                $media->upload($this->uploaded($this->fx->jpeg(1700, 1000)), $this->meta());
                self::fail('the upload should fail');
            } catch (MediaException $e) {
                self::assertSame('write_failed', $e->reason());
            }
            $this->assertNothingLeftBehind("after $failAfter moved files");
        }
        self::assertSame(0, $this->countRows('audit_log', "entity_type = 'media'"), 'not even a history entry');
    }

    public function testADatabaseFailureAfterTheFilesAreBuiltLeavesNothingBehind(): void
    {
        // The row cannot be inserted (alt_it longer than the column): the files built in the scratch folder are removed.
        $this->db->exec('ALTER TABLE {{media}} MODIFY alt_it VARCHAR(10) NOT NULL');
        try {
            $this->upload($this->fx->jpeg(), ['alt_it' => 'Una descrizione più lunga di dieci caratteri']);
            self::fail('should fail');
        } catch (\PDOException) {
            // expected
        } finally {
            $this->db->exec('ALTER TABLE {{media}} MODIFY alt_it VARCHAR(150) NOT NULL');
        }
        $this->assertNothingLeftBehind();
    }

    // === Descriptions ==========================================================

    #[DataProvider('badDescriptions')]
    public function testDescriptionsAreCheckedBeforeAnythingIsSaved(array $meta, string $field, string $code, ?string $fileName = null): void
    {
        try {
            $this->upload($this->fx->jpeg(), $meta, $fileName);
            self::fail('should be refused');
        } catch (ValidationException $e) {
            self::assertSame($code, $e->errors()[$field] ?? null);
            self::assertArrayNotHasKey('file', $e->errors(), 'the file itself is fine');
        }
        $this->assertNothingLeftBehind();
    }

    /** @return array<string, array{array<string, string>, string, string, 2?: ?string}> */
    public static function badDescriptions(): array
    {
        return [
            'italian description missing' => [['alt_it' => ''], 'alt_it', 'alt_required'],
            'only spaces' => [['alt_it' => '     '], 'alt_it', 'alt_required'],
            'too short' => [['alt_it' => 'Casa'], 'alt_it', 'alt_length'],
            'too long' => [['alt_it' => str_repeat('a', 151)], 'alt_it', 'alt_length'],
            'the word foto' => [['alt_it' => 'foto'], 'alt_it', 'alt_generic'],
            'the word immagine' => [['alt_it' => 'Immagine'], 'alt_it', 'alt_generic'],
            'camera name' => [['alt_it' => 'IMG_1234'], 'alt_it', 'alt_generic'],
            'camera name with extension' => [['alt_it' => 'DSC0042.jpg'], 'alt_it', 'alt_generic'],
            'only digits' => [['alt_it' => '12345 67'], 'alt_it', 'alt_generic'],
            'same as the file name' => [['alt_it' => 'camera-roja'], 'alt_it', 'alt_generic', 'camera-roja.jpg'],
            'same as the file name with extension' => [['alt_it' => 'terrazza.jpg'], 'alt_it', 'alt_generic', 'terrazza.jpg'],
            'english too short' => [['alt_en' => 'Hi'], 'alt_en', 'alt_length'],
            'english generic' => [['alt_en' => 'photo'], 'alt_en', 'alt_generic'],
            'credit too long' => [['credit' => str_repeat('a', 151)], 'credit', 'credit_length'],
            'no provenance declaration' => [['provenance' => ''], 'provenance', 'provenance_required'],
        ];
    }

    public function testHtmlInTheDescriptionIsStoredAsPlainText(): void
    {
        $result = $this->upload($this->fx->jpeg(), ['alt_it' => '<script>alert(1)</script> Veduta', 'credit' => '<b>Mario</b>']);
        $row = $this->media->find($result['id']);
        self::assertSame('<script>alert(1)</script> Veduta', $row['alt_it'], 'stored as typed; every page escapes it');
        self::assertSame('<b>Mario</b>', $row['credit']);
    }

    public function testEmptyOptionalFieldsAreStoredAsNull(): void
    {
        $result = $this->upload($this->fx->jpeg(), ['alt_en' => '   ', 'credit' => '']);
        $row = $this->media->find($result['id']);
        self::assertNull($row['alt_en']);
        self::assertNull($row['credit']);
    }

    public function testDescriptionsAreChangedWithTheVersionCheckAndTheHistory(): void
    {
        $id = $this->upload($this->fx->jpeg())['id'];

        self::assertTrue($this->media->updateDetails($id, $this->meta(['alt_it' => 'Il camino del soggiorno', 'credit' => 'Mario Rossi']), 1));
        $row = $this->media->find($id);
        self::assertSame('Il camino del soggiorno', $row['alt_it']);
        self::assertSame(2, (int) $row['row_version']);

        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'media' AND action = 'updated'");
        self::assertStringContainsString('Il camino del soggiorno', (string) $audit['new_values']);
        self::assertStringNotContainsString('Mario Rossi', (string) $audit['new_values'], 'the credit may be a person: only "present" is recorded');

        // The same values again: nothing changes.
        self::assertFalse($this->media->updateDetails($id, $this->meta(['alt_it' => 'Il camino del soggiorno', 'credit' => 'Mario Rossi']), 2));
        self::assertSame(2, (int) $this->media->find($id)['row_version']);

        // A form opened before the change is refused.
        $this->expectException(StaleVersionException::class);
        $this->media->updateDetails($id, $this->meta(['alt_it' => 'Un altro testo diverso']), 1);
    }

    public function testChangingTheDescriptionRefusesGenericTextToo(): void
    {
        $id = $this->upload($this->fx->jpeg())['id'];
        $this->expectException(ValidationException::class);
        $this->media->updateDetails($id, $this->meta(['alt_it' => 'IMG_0001']), 1);
    }

    public function testTheVersionOfAFormMustBeAPositiveNumber(): void
    {
        self::assertSame(0, RowVersion::parse('x'));
    }

    // === Variants ==============================================================

    public function testVariantsCanBeBuiltAgainFromTheMaster(): void
    {
        $result = $this->upload($this->fx->jpeg(2000, 1200));
        $files = MediaService::variantFiles($this->media->find($result['id']));
        self::assertCount(8, $files);
        foreach ($files as $file) {
            unlink($file);
        }
        self::assertNotSame([], (new \LaVolta\Service\ConsistencyChecker($this->db))->run(), 'the consistency check sees the missing variants');

        $this->media->regenerate($result['id']);

        foreach ($files as $file) {
            self::assertFileExists($file);
        }
        $row = $this->media->find($result['id']);
        self::assertSame(2, (int) $row['row_version']);
        self::assertSame([], (new \LaVolta\Service\ConsistencyChecker($this->db))->run());
        self::assertSame(0, $this->countRows('audit_log', "action = 'x'"));
    }

    public function testRegeneratingWithoutTheMasterExplainsWhat_To_Do(): void
    {
        $result = $this->upload($this->fx->jpeg());
        unlink(MediaPaths::master($result['key']));
        try {
            $this->media->regenerate($result['id']);
            self::fail('should fail');
        } catch (MediaException $e) {
            self::assertSame('master_missing', $e->reason());
        }
    }

    // === Deleting ==============================================================

    public function testDeletingRemovesTheRowTheVariantsAndTheMaster(): void
    {
        $keep = $this->upload($this->fx->jpeg(900, 600, 'keep.jpg'), ['alt_it' => 'Una foto da tenere']);
        $gone = $this->upload($this->fx->jpeg(900, 700, 'gone.jpg'), ['alt_it' => 'Una foto da eliminare']);
        $goneFiles = [...MediaService::variantFiles($this->media->find($gone['id'])), MediaPaths::master($gone['key'])];

        $this->media->delete($gone['id']);

        self::assertNull($this->media->find($gone['id']));
        foreach ($goneFiles as $file) {
            self::assertFileDoesNotExist($file);
        }
        self::assertNotNull($this->media->find($keep['id']));
        self::assertFileExists(MediaPaths::master($keep['key']));
        self::assertSame([], (new \LaVolta\Service\ConsistencyChecker($this->db))->run());
        self::assertNotFalse($this->row("SELECT id FROM {{audit_log}} WHERE entity_type = 'media' AND action = 'deleted'"));
    }

    public function testAPhotoInUseCannotBeDeleted(): void
    {
        $media = new MediaService($this->db, null, static fn (int $id): array => ['Appartamento Rosa', 'Pagina Home']);
        $result = $media->upload($this->uploaded($this->fx->jpeg()), $this->meta());

        try {
            $media->delete($result['id']);
            self::fail('a photo in use must not be deleted');
        } catch (MediaException $e) {
            self::assertSame('in_use', $e->reason());
            self::assertStringContainsString('Appartamento Rosa', $e->getMessage());
        }
        self::assertNotNull($media->find($result['id']));
        self::assertFileExists(MediaPaths::master($result['key']));
    }

    public function testDeletingAnUnknownPhotoIsNotFound(): void
    {
        $this->expectException(MediaException::class);
        $this->media->delete(999999);
    }

    // === Space =================================================================

    public function testTheQuotaWarnsAtEightyPercentAndRefusesWhenFull(): void
    {
        $this->db->exec('UPDATE {{site_settings}} SET media_quota_mb = 200 WHERE id = 1');
        self::assertSame(200 * 1024 * 1024, $this->media->limitBytes());
        self::assertFalse($this->media->quota()['warning']);

        $this->insertFakeUsage(100 * 1024 * 1024);
        self::assertFalse($this->media->quota()['warning'], '50%');

        $this->db->exec('UPDATE {{media}} SET bytes_total = ' . (170 * 1024 * 1024));
        $quota = $this->media->quota();
        self::assertSame(85, $quota['percent']);
        self::assertTrue($quota['warning']);
        self::assertFalse($quota['full']);
        $this->upload($this->fx->jpeg(), ['alt_it' => 'Ancora c\'è spazio per questa']);

        $this->db->exec('UPDATE {{media}} SET bytes_total = ' . (200 * 1024 * 1024) . ' WHERE id = ' . $this->fakeId);
        self::assertTrue($this->media->quota()['full']);
        try {
            $this->upload($this->fx->jpeg(700, 500, 'late.jpg'), ['alt_it' => 'Questa non entra più']);
            self::fail('over the limit');
        } catch (ValidationException $e) {
            self::assertSame('quota', $e->context()['file_reason']);
            self::assertStringContainsString('esaurito', (string) $e->context()['messages']['file']);
        }
        self::assertSame(2, $this->countRows(), 'only the fake row and the first real photo');
    }

    public function testTheDefaultSpaceIsOnePointFiveGigabytes(): void
    {
        self::assertSame(1500 * 1024 * 1024, $this->media->limitBytes());
    }

    private int $fakeId = 0;

    private function insertFakeUsage(int $bytes): void
    {
        $this->db->prepare(
            "INSERT INTO {{media}} (file_key, width, height, source_type, variant_widths, has_webp, bytes_total, content_hash, alt_it, provenance_declared)
             VALUES (?, 100, 100, 'jpeg', '100', 0, ?, ?, 'Foto di prova per la quota', 1)"
        )->execute([str_repeat('f', 32), $bytes, str_repeat('e', 64)]);
        $this->fakeId = (int) $this->db->lastInsertId();
    }

    // === Database rules ========================================================

    public function testTheDatabaseRefusesABadKeyAndAMissingDeclaration(): void
    {
        foreach ([
            ["'NOT-A-KEY'", 1, "'jpeg'"],
            ["'" . str_repeat('a', 32) . "'", 0, "'jpeg'"],
            ["'" . str_repeat('b', 32) . "'", 1, "'gif'"],
        ] as [$key, $declared, $type]) {
            try {
                $this->db->exec("INSERT INTO {{media}} (file_key, width, height, source_type, variant_widths, bytes_total, content_hash, alt_it, provenance_declared) VALUES ($key, 1, 1, $type, '1', 1, '" . str_repeat('c', 64) . "', 'Descrizione valida', $declared)");
                self::fail("the database should refuse $key $declared $type");
            } catch (\PDOException) {
                // expected
            }
        }
        self::assertSame(0, $this->countRows());
    }

    public function testConsistencyCheckFindsOrphanFilesAndLeftoverFolders(): void
    {
        $key = str_repeat('a', 32);
        mkdir(MediaPaths::publicRoot() . '/aa', 0775, true);
        file_put_contents(MediaPaths::master($key), 'x');
        file_put_contents(MediaPaths::variant($key, 480, 'jpg'), 'x');
        mkdir(MediaPaths::scratchRoot() . '/oldupload', 0775, true);
        touch(MediaPaths::scratchRoot() . '/oldupload', time() - 7200);

        $codes = array_column((new \LaVolta\Service\ConsistencyChecker($this->db))->run(), 'code');
        self::assertContains('media_orphan_files', $codes);
        self::assertContains('media_leftover_uploads', $codes);
    }
}
