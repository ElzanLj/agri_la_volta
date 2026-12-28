<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support;

/**
 * Small pictures and hostile files for the photo tests, built on the fly (nothing binary is committed).
 * Every method writes one file in a private temporary folder and returns its path.
 */
final class ImageFixtures
{
    private string $dir;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/lavolta-fixtures-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
    }

    public function __destruct()
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function path(string $name): string
    {
        return $this->dir . '/' . $name;
    }

    // === Real pictures ===========================================================

    /** A picture whose left half is red and right half blue, with a little noise (so it is not tiny). */
    public function jpeg(int $width = 640, int $height = 480, string $name = 'photo.jpg'): string
    {
        $image = $this->halves($width, $height);
        imagejpeg($image, $this->path($name), 90);
        return $this->path($name);
    }

    public function png(int $width = 640, int $height = 480, bool $transparent = false, string $name = 'photo.png'): string
    {
        $image = imagecreatetruecolor($width, $height);
        if ($transparent) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127)); // fully transparent
        } else {
            imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 120, 60));
        }
        imagepng($image, $this->path($name));
        return $this->path($name);
    }

    public function webp(int $width = 640, int $height = 480, string $name = 'photo.webp'): string
    {
        $image = $this->halves($width, $height);
        imagewebp($image, $this->path($name), 80);
        return $this->path($name);
    }

    /** A JPEG with an EXIF block carrying an orientation and some marker text (stands for GPS and the phone model). */
    public function jpegWithExif(int $orientation, string $marker = 'GPSLatitude=45.1234 Model=iPhone', int $width = 640, int $height = 480, string $name = 'exif.jpg'): string
    {
        $jpeg = (string) file_get_contents($this->jpeg($width, $height, 'plain-' . $name));
        // Big-endian TIFF with one IFD entry: orientation (tag 0x0112, type SHORT, count 1).
        $tiff = "MM\x00\x2A\x00\x00\x00\x08" . "\x00\x01" . "\x01\x12\x00\x03\x00\x00\x00\x01" . pack('n', $orientation) . "\x00\x00" . "\x00\x00\x00\x00" . $marker;
        $segment = "Exif\0\0" . $tiff;
        $app1 = "\xFF\xE1" . pack('n', strlen($segment) + 2) . $segment;
        file_put_contents($this->path($name), substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2));
        return $this->path($name);
    }

    // === Pictures full of private data (all invented) ==============================

    /** Every string hidden in the fixtures below: none may be left in any file of the site. */
    public const PRIVATE_MARKERS = ['FictitiousPhone 99', 'GPSLatitude', 'GPSLongitude', 'SEGRETO-XMP', 'SEGRETO-IPTC', 'ns.adobe.com', 'Photoshop 3.0', '8BIM', 'Exif\0\0', 'eXIf'];

    /** A JPEG with EXIF (phone model and GPS position), XMP with the position and an IPTC block. */
    public function jpegWithGps(int $width = 1700, int $height = 1100, string $name = 'gps.jpg'): string
    {
        $jpeg = (string) file_get_contents($this->jpeg($width, $height, 'plain-' . $name));
        $segment = static fn (int $marker, string $data): string => "\xFF" . chr($marker) . pack('n', strlen($data) + 2) . $data;
        $iptc = '';
        foreach ([5 => 'SEGRETO-IPTC titolo', 116 => 'SEGRETO-IPTC autore', 120 => 'SEGRETO-IPTC didascalia'] as $dataset => $text) {
            $iptc .= "\x1C\x02" . chr($dataset) . pack('n', strlen($text)) . $text;
        }
        $resource = "8BIM\x04\x04\x00\x00" . pack('N', strlen($iptc)) . $iptc . (strlen($iptc) % 2 === 1 ? "\x00" : '');
        $private = $segment(0xE1, "Exif\0\0" . $this->tiffWithGps())
            . $segment(0xE1, "http://ns.adobe.com/xap/1.0/\0" . $this->xmpWithGps())
            . $segment(0xED, "Photoshop 3.0\0" . $resource);
        return $this->write($name, substr($jpeg, 0, 2) . $private . substr($jpeg, 2));
    }

    /** A PNG with an eXIf chunk (model and GPS) and XMP in a text chunk. */
    public function pngWithExif(string $name = 'gps.png'): string
    {
        $png = (string) file_get_contents($this->png(900, 600, false, 'plain-' . $name));
        $png = $this->insertChunk($png, 'iTXt', "XML:com.adobe.xmp\0\0\0\0\0" . $this->xmpWithGps());
        return $this->write($name, $this->insertChunk($png, 'eXIf', $this->tiffWithGps()));
    }

    /** A WebP in the extended format with EXIF (model and GPS) and XMP chunks. */
    public function webpWithExif(string $name = 'gps.webp'): string
    {
        $simple = (string) file_get_contents($this->webp(900, 600, 'plain-' . $name));
        $chunk = static fn (string $type, string $data): string => $type . pack('V', strlen($data)) . $data . (strlen($data) % 2 === 1 ? "\x00" : '');
        $canvas = substr(pack('V', 899), 0, 3) . substr(pack('V', 599), 0, 3);
        $payload = 'WEBP' . $chunk('VP8X', "\x0C\x00\x00\x00" . $canvas) . substr($simple, 12)
            . $chunk('EXIF', $this->tiffWithGps()) . $chunk('XMP ', $this->xmpWithGps());
        return $this->write($name, 'RIFF' . pack('V', strlen($payload)) . $payload);
    }

    /**
     * What exif_read_data finds in a picture: PHP reads JPEG and TIFF only, so for PNG and WebP the EXIF chunk is
     * taken out and read as the TIFF it is.
     *
     * @return array<string, mixed>
     */
    public function exifOf(string $path): array
    {
        $bytes = (string) file_get_contents($path);
        if (str_starts_with($bytes, "\x89PNG") && ($at = strpos($bytes, 'eXIf')) !== false) {
            $path = $this->write('exif-of.tif', substr($bytes, $at + 4, (int) unpack('N', substr($bytes, $at - 4, 4))[1]));
        } elseif (str_starts_with($bytes, 'RIFF') && ($at = strpos($bytes, 'EXIF')) !== false) {
            $path = $this->write('exif-of.tif', substr($bytes, $at + 8, (int) unpack('V', substr($bytes, $at + 4, 4))[1]));
        }
        $data = @exif_read_data($path);
        return is_array($data) ? $data : [];
    }

    /** A big-endian TIFF written byte by byte: IFD0 with Model and GPSInfo, then the GPS IFD (invented position). */
    private function tiffWithGps(): string
    {
        $entry = static fn (int $tag, int $type, int $count, string $value): string => pack('nnN', $tag, $type, $count) . str_pad($value, 4, "\x00");
        $model = "FictitiousPhone 99\x00";
        $modelAt = 8 + 2 + 2 * 12 + 4;
        $gpsAt = $modelAt + strlen($model) + strlen($model) % 2;
        $latitudeAt = $gpsAt + 2 + 5 * 12 + 4;
        $ifd0 = pack('n', 2)
            . $entry(0x0110, 2, strlen($model), pack('N', $modelAt))
            . $entry(0x8825, 4, 1, pack('N', $gpsAt))
            . pack('N', 0);
        $gps = pack('n', 5)
            . $entry(0x0000, 1, 4, "\x02\x03\x00\x00")
            . $entry(0x0001, 2, 2, 'N')
            . $entry(0x0002, 5, 3, pack('N', $latitudeAt))
            . $entry(0x0003, 2, 2, 'E')
            . $entry(0x0004, 5, 3, pack('N', $latitudeAt + 24))
            . pack('N', 0);
        $degrees = static fn (int $d, int $m, int $s): string => pack('NNNNNN', $d, 1, $m, 1, $s, 1);
        return "MM\x00\x2A" . pack('N', 8) . $ifd0 . $model . str_repeat("\x00", strlen($model) % 2) . $gps . $degrees(45, 7, 30) . $degrees(9, 12, 15);
    }

    private function xmpWithGps(): string
    {
        return '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description xmlns:exif="http://ns.adobe.com/exif/1.0/" exif:GPSLatitude="45,7.5N" exif:GPSLongitude="9,12.25E" exif:UserComment="SEGRETO-XMP"/>'
            . '</rdf:RDF></x:xmpmeta>';
    }

    /** A JPEG with a comment segment holding text (for example PHP code). */
    public function jpegWithComment(string $comment, string $name = 'comment.jpg'): string
    {
        $jpeg = (string) file_get_contents($this->jpeg(320, 240, 'plain-' . $name));
        $segment = "\xFF\xFE" . pack('n', strlen($comment) + 2) . $comment;
        file_put_contents($this->path($name), substr($jpeg, 0, 2) . $segment . substr($jpeg, 2));
        return $this->path($name);
    }

    /** A valid PNG with an extra text chunk (zTXt-like) holding the given text, inserted before the image data. */
    public function pngWithTextChunk(string $text, string $name = 'text.png'): string
    {
        $png = (string) file_get_contents($this->png(200, 150, false, 'plain-' . $name));
        file_put_contents($this->path($name), $this->insertChunk($png, 'tEXt', "Comment\0" . $text));
        return $this->path($name);
    }

    // === Hostile and unusual files ===============================================

    public function phpPretendingToBeAJpeg(string $name = 'shell.jpg'): string
    {
        return $this->write($name, "<?php echo 'pwned'; system(\$_GET['c']); ?>\n");
    }

    public function gifPhpPolyglot(string $name = 'poly.gif'): string
    {
        return $this->write($name, "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF!\xFE\x10<?php echo 1; ?>\x00;");
    }

    public function svgWithScript(string $name = 'x.svg'): string
    {
        return $this->write($name, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(document.cookie)</script></svg>');
    }

    public function gif(string $name = 'x.gif'): string
    {
        $image = imagecreatetruecolor(20, 20);
        imagegif($image, $this->path($name));
        return $this->path($name);
    }

    public function heic(string $name = 'iphone.heic'): string
    {
        return $this->write($name, "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic" . str_repeat("\x00", 200));
    }

    /** Header of a CMYK JPEG (four components): enough for getimagesize, never decoded. */
    public function cmykJpeg(string $name = 'cmyk.jpg'): string
    {
        $sof = "\xFF\xC0" . pack('n', 8 + 3 * 4) . "\x08" . pack('n', 100) . pack('n', 100) . "\x04" . "\x01\x11\x00\x02\x11\x00\x03\x11\x00\x04\x11\x00";
        return $this->write($name, "\xFF\xD8" . $sof . str_repeat("\x00", 64) . "\xFF\xD9");
    }

    public function png16bit(string $name = 'deep.png'): string
    {
        return $this->write($name, $this->rawPng(10, 10, 16));
    }

    /** A PNG whose header declares a huge picture while the file is tiny: a decompression bomb. */
    public function pngBomb(int $width = 20000, int $height = 20000, string $name = 'bomb.png'): string
    {
        return $this->write($name, $this->rawPng($width, $height, 8));
    }

    public function animatedPng(string $name = 'anim.png'): string
    {
        $png = (string) file_get_contents($this->png(60, 40, false, 'plain-' . $name));
        return $this->write($name, $this->insertChunk($png, 'acTL', pack('N', 2) . pack('N', 0)));
    }

    public function animatedWebp(string $name = 'anim.webp'): string
    {
        $payload = 'WEBP' . 'VP8X' . pack('V', 10) . "\x02\x00\x00\x00" . "\x3F\x00\x00" . "\x3F\x00\x00" . 'ANIM' . pack('V', 6) . "\xFF\xFF\xFF\xFF\x00\x00";
        return $this->write($name, 'RIFF' . pack('V', strlen($payload)) . $payload);
    }

    public function truncatedJpeg(string $name = 'cut.jpg'): string
    {
        $jpeg = (string) file_get_contents($this->noisyJpeg('whole-' . $name));
        return $this->write($name, substr($jpeg, 0, intdiv(strlen($jpeg), 2)));
    }

    public function truncatedPng(string $name = 'cut.png'): string
    {
        $png = (string) file_get_contents($this->png(300, 200, false, 'whole-' . $name));
        return $this->write($name, substr($png, 0, intdiv(strlen($png), 2)));
    }

    public function empty(string $name = 'empty.jpg'): string
    {
        return $this->write($name, '');
    }

    public function write(string $name, string $contents): string
    {
        file_put_contents($this->path($name), $contents);
        return $this->path($name);
    }

    // === Helpers ================================================================

    private function noisyJpeg(string $name): string
    {
        $image = imagecreatetruecolor(400, 300);
        mt_srand(7);
        for ($i = 0; $i < 4000; $i++) {
            imagesetpixel($image, mt_rand(0, 399), mt_rand(0, 299), (int) imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
        imagejpeg($image, $this->path($name), 95);
        return $this->path($name);
    }

    private function halves(int $width, int $height): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, (int) imagecolorallocate($image, 220, 20, 20));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 20, 20, 220));
        return $image;
    }

    private function rawPng(int $width, int $height, int $bitDepth): string
    {
        $ihdr = pack('N', $width) . pack('N', $height) . chr($bitDepth) . "\x02\x00\x00\x00";
        return "\x89PNG\r\n\x1A\n" . $this->chunk('IHDR', $ihdr) . $this->chunk('IDAT', (string) gzcompress("\x00\x00\x00\x00")) . $this->chunk('IEND', '');
    }

    private function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    /** Inserts a chunk right after the IHDR chunk of a PNG. */
    private function insertChunk(string $png, string $type, string $data): string
    {
        return substr($png, 0, 33) . $this->chunk($type, $data) . substr($png, 33);
    }
}
