<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Minimal browser-like client: keeps cookies, never follows redirects (so tests see the raw
 * 303/401/403), sends form-encoded POSTs.
 */
final class HttpClient
{
    /** @var array<string, string> */
    public array $cookies = [];

    public function __construct(private string $baseUrl)
    {
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = []): HttpResponse
    {
        return $this->request('GET', $path, null, $headers);
    }

    /** @param array<string, string> $headers */
    public function head(string $path, array $headers = []): HttpResponse
    {
        return $this->request('HEAD', $path, null, $headers);
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, string> $headers
     */
    public function post(string $path, array $fields = [], array $headers = []): HttpResponse
    {
        return $this->request('POST', $path, http_build_query($fields), $headers + ['Content-Type' => 'application/x-www-form-urlencoded']);
    }

    /**
     * A multipart/form-data POST, like a browser sending a form with files.
     *
     * @param array<string, string> $fields
     * @param array<string, array{path: string, filename: string, type?: string}> $files field name => file to send
     * @param array<string, string> $headers
     */
    public function postMultipart(string $path, array $fields, array $files, array $headers = []): HttpResponse
    {
        $boundary = '----lavolta' . bin2hex(random_bytes(8));
        $body = '';
        foreach ($fields as $name => $value) {
            $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
        }
        foreach ($files as $name => $file) {
            $filename = str_replace('"', '%22', $file['filename']);
            $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"; filename=\"{$filename}\"\r\n"
                . 'Content-Type: ' . ($file['type'] ?? 'application/octet-stream') . "\r\n\r\n" . file_get_contents($file['path']) . "\r\n";
        }
        $body .= "--{$boundary}--\r\n";
        return $this->request('POST', $path, $body, $headers + ['Content-Type' => 'multipart/form-data; boundary=' . $boundary]);
    }

    /** @param array<string, string> $headers */
    public function send(string $method, string $path, ?string $body = null, array $headers = []): HttpResponse
    {
        return $this->request($method, $path, $body, $headers);
    }

    public function sessionId(): ?string
    {
        return $this->cookies['lavolta_session'] ?? null;
    }

    /** @param array<string, string> $headers */
    private function request(string $method, string $path, ?string $body, array $headers): HttpResponse
    {
        $responseHeaders = [];
        $status = 0;

        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        if ($this->cookies !== []) {
            $lines[] = 'Cookie: ' . implode('; ', array_map(static fn (string $k, string $v): string => $k . '=' . $v, array_keys($this->cookies), $this->cookies));
        }

        $curl = curl_init($this->baseUrl . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders, &$status): int {
                if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $m)) {
                    $status = (int) $m[1];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))][] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }

        $content = curl_exec($curl);
        if ($content === false) {
            $error = curl_error($curl);
            curl_close($curl);
            throw new \RuntimeException("HTTP request failed: $method $path: $error");
        }
        curl_close($curl);

        foreach ($responseHeaders['set-cookie'] ?? [] as $cookie) {
            $this->storeCookie($cookie);
        }

        return new HttpResponse($status, $responseHeaders, (string) $content);
    }

    private function storeCookie(string $line): void
    {
        $parts = array_map('trim', explode(';', $line));
        [$name, $value] = array_pad(explode('=', array_shift($parts), 2), 2, '');

        foreach ($parts as $attribute) {
            if (preg_match('/^expires=(.+)$/i', $attribute, $m) && strtotime($m[1]) !== false && strtotime($m[1]) < time()) {
                unset($this->cookies[$name]);
                return;
            }
        }
        $this->cookies[$name] = $value;
    }
}
