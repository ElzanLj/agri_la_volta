<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\MediaHttpTestCase;

/** Every upload door of WordPress refuses: photographs come in only from Sito > Foto. */
final class UploadEntrancesTest extends MediaHttpTestCase
{
    private const MESSAGE = 'Carica le foto da Sito › Foto';

    private function assertNothingCameIn(): void
    {
        self::assertSame(0, $this->attachments());
        self::assertSame([], $this->photos());
        clearstatcache();
        $files = array_values(array_diff(self::filesUnder(self::UPLOADS), ['.lavolta-test-uploads', 'lavolta/.htaccess']));
        self::assertSame([], $files, 'no file in uploads');
    }

    private static function json(HttpResponse $response): array
    {
        $data = json_decode($response->body, true);
        self::assertIsArray($data, $response->body);
        return $data;
    }

    public function testTheRestApiRefusesARawBodyAndAForm(): void
    {
        $headers = ['X-WP-Nonce' => $this->restNonce($this->admin)];
        $path = $this->fx->jpegWithGps();

        $raw = $this->admin->send('POST', '/wp-json/wp/v2/media', (string) file_get_contents($path), $headers + ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'attachment; filename="a.jpg"']);
        self::assertGreaterThanOrEqual(400, $raw->status);
        self::assertSame(self::MESSAGE, self::json($raw)['message']);

        $form = $this->admin->postMultipart('/wp-json/wp/v2/media', [], ['file' => ['path' => $path, 'filename' => 'b.jpg']], $headers);
        self::assertGreaterThanOrEqual(400, $form->status);
        self::assertSame(self::MESSAGE, self::json($form)['message']);

        $this->assertNothingCameIn();
    }

    public function testTheUploadsOfTheAdminRefuse(): void
    {
        $file = ['async-upload' => ['path' => $this->fx->jpeg(), 'filename' => 'a.jpg']];
        $page = $this->admin->get('/wp-admin/media-new.php')->body;
        self::assertSame(1, preg_match('/"_wpnonce":"([a-f0-9]+)"/', $page, $m), 'the nonce of the uploader');

        // The drag and drop of the media library.
        $async = $this->admin->postMultipart('/wp-admin/async-upload.php', ['action' => 'upload-attachment', 'name' => 'a.jpg', '_wpnonce' => $m[1]], $file);
        self::assertFalse(self::json($async)['success']);
        self::assertStringContainsString('Carica le foto da Sito', self::json($async)['data']['message']);

        // The plain form of the browser.
        $plain = $this->admin->postMultipart('/wp-admin/media-new.php', ['html-upload' => 'Carica', '_wpnonce' => $m[1], 'post_id' => '0'], $file);
        self::assertStringContainsString('Carica le foto da Sito', $plain->body);

        $this->assertNothingCameIn();
    }

    /** @return string path of a small ZIP with the folder of a plugin or of a theme */
    private function package(string $folder, string $file, string $header): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
        $zip->addFromString("$folder/$file", $header);
        if ($file === 'style.css') {
            $zip->addFromString("$folder/index.php", "<?php\n"); // a theme without it is not installed
        }
        $zip->close();
        return $path;
    }

    private function packageNonce(string $screen): string
    {
        $page = $this->admin->get($screen)->body;
        preg_match('/name="_wpnonce" value="([a-f0-9]+)"/', (string) substr($page, (int) strpos($page, 'wp-upload-form')), $m);
        self::assertNotEmpty($m, 'the upload form is not on ' . $screen);
        return $m[1];
    }

    public function testTheAdministratorUploadsTheZipOfAPluginAndOfAThemeAndNothingElse(): void
    {
        $plugin = $this->package('lv-test-package', 'lv-test-package.php', "<?php\n/*\n * Plugin Name: LV test package\n */\n");
        $theme = $this->package('lv-test-theme', 'style.css', "/*\nTheme Name: LV test theme\n*/\n");
        try {
            $response = $this->admin->postMultipart('/wp-admin/update.php?action=upload-plugin', ['_wpnonce' => $this->packageNonce('/wp-admin/plugin-install.php?tab=upload'), 'install-plugin-submit' => 'x'], ['pluginzip' => ['path' => $plugin, 'filename' => 'lv-test-package.zip']]);
            self::assertStringNotContainsString(self::MESSAGE, $response->body);
            self::assertFileExists('/var/www/html/wp-content/plugins/lv-test-package/lv-test-package.php');

            $response = $this->admin->postMultipart('/wp-admin/update.php?action=upload-theme', ['_wpnonce' => $this->packageNonce('/wp-admin/theme-install.php?browse=popular'), 'install-theme-submit' => 'x'], ['themezip' => ['path' => $theme, 'filename' => 'lv-test-theme.zip']]);
            self::assertStringNotContainsString(self::MESSAGE, $response->body);
            self::assertFileExists('/var/www/html/wp-content/themes/lv-test-theme/style.css');

            // A photograph sent to the same screen is still refused, with its own name and with the one of a ZIP.
            $nonce = $this->packageNonce('/wp-admin/plugin-install.php?tab=upload');
            $send = fn (string $name): string => $this->admin->postMultipart('/wp-admin/update.php?action=upload-plugin', ['_wpnonce' => $nonce, 'install-plugin-submit' => 'x'], ['pluginzip' => ['path' => $this->fx->jpegWithGps(), 'filename' => $name]])->body;
            self::assertStringContainsString('Only .zip archives', $send('a.jpg'));
            self::assertStringContainsString(self::MESSAGE, $send('a.zip'));
        } finally {
            $this->wp('eval', 'require_once ABSPATH . "wp-admin/includes/file.php"; WP_Filesystem(); global $wp_filesystem;
                $wp_filesystem->delete(WP_PLUGIN_DIR . "/lv-test-package", true); $wp_filesystem->delete(get_theme_root() . "/lv-test-theme", true);
                foreach (get_posts(["post_type" => "attachment", "post_status" => "any", "numberposts" => -1]) as $a) { wp_delete_attachment($a->ID, true); }');
            foreach (self::filesUnder(self::UPLOADS) as $file) {
                if (str_ends_with($file, '.zip')) {
                    @unlink(self::UPLOADS . '/' . $file);
                }
            }
            @unlink($plugin);
            @unlink($theme);
        }
    }

    public function testAZipIsRefusedEverywhereElse(): void
    {
        $zip = $this->package('lv-test-package', 'a.php', '<?php');
        $page = $this->admin->get('/wp-admin/media-new.php')->body;
        preg_match('/"_wpnonce":"([a-f0-9]+)"/', $page, $m);

        foreach (['/wp-admin/async-upload.php', '/wp-admin/async-upload.php?action=upload-plugin'] as $path) {
            $response = $this->admin->postMultipart($path, ['action' => 'upload-attachment', 'name' => 'a.zip', '_wpnonce' => $m[1]], ['async-upload' => ['path' => $zip, 'filename' => 'a.zip']]);
            self::assertFalse(self::json($response)['success'], $path);
        }
        unlink($zip);
        $this->assertNothingCameIn();
    }

    public function testWpCliCannotImportAFile(): void
    {
        [$code, $output] = $this->wpResult('media', 'import', $this->fx->jpeg(), '--user=' . $this->accounts['ADMIN_USER']);

        self::assertNotSame(0, $code, $output);
        self::assertStringContainsString(self::MESSAGE, $output);
        $this->assertNothingCameIn();
    }

    public function testOnlyTheFormatsOfTheLibraryAreAllowedTypes(): void
    {
        $output = $this->wp('eval', 'echo implode(",", get_allowed_mime_types());', '--user=' . $this->accounts['ADMIN_USER']);

        self::assertSame('image/jpeg,image/png,image/webp', trim($output));
    }
}
