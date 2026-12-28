<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

/**
 * Minimal browser-like client: keeps cookies (with their path), never follows redirects, sends form-encoded
 * POSTs. The site calls itself http://127.0.0.1:8082 (the address on the host); inside the Docker network the
 * connection goes to the "wordpress-test" container.
 */
final class HttpClient
{
    /** @var array<string, array{name: string, value: string, path: string}> "name path" => cookie */
    public array $cookies = [];

    public function __construct(private string $baseUrl, private string $connectHost)
    {
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = []): HttpResponse
    {
        return $this->send('GET', $path, null, $headers);
    }

    /** @param array<string, string> $headers */
    public function head(string $path, array $headers = []): HttpResponse
    {
        return $this->send('HEAD', $path, null, $headers);
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, string> $headers
     */
    public function post(string $path, array $fields = [], array $headers = []): HttpResponse
    {
        return $this->send('POST', $path, http_build_query($fields), $headers + ['Content-Type' => 'application/x-www-form-urlencoded']);
    }

    /**
     * A form with files, as a browser sends it (multipart/form-data).
     *
     * @param array<string, string> $fields
     * @param array<string, array{path: string, filename?: string, type?: string}> $files by field name
     * @param array<string, string> $headers
     */
    public function postMultipart(string $path, array $fields, array $files, array $headers = []): HttpResponse
    {
        foreach ($files as $name => $file) {
            $fields[$name] = new \CURLFile($file['path'], $file['type'] ?? 'image/jpeg', $file['filename'] ?? basename($file['path']));
        }
        return $this->send('POST', $path, $fields, $headers);
    }

    /** The value of the first cookie whose name starts with $prefix. */
    public function cookie(string $prefix): ?string
    {
        foreach ($this->cookies as $cookie) {
            if (str_starts_with($cookie['name'], $prefix)) {
                return $cookie['value'];
            }
        }
        return null;
    }

    /** The token of the WordPress session this client holds. */
    public function sessionToken(): ?string
    {
        $value = $this->cookie('wordpress_logged_in_');
        return $value === null ? null : (explode('|', urldecode($value))[2] ?? null);
    }

    /**
     * @param string|array<string, mixed>|null $body an array is sent as multipart/form-data
     * @param array<string, string> $headers
     */
    public function send(string $method, string $path, string|array|null $body = null, array $headers = []): HttpResponse
    {
        $url = str_starts_with($path, 'http') ? $path : $this->baseUrl . $path;
        $responseHeaders = [];
        $status = 0;

        $lines = ['Expect:'];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $requestPath = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        $sent = [];
        foreach ($this->cookies as $cookie) {
            if (str_starts_with($requestPath, $cookie['path'])) {
                $sent[$cookie['name']] = $cookie['name'] . '=' . $cookie['value'];
            }
        }
        if ($sent !== []) {
            $lines[] = 'Cookie: ' . implode('; ', $sent);
        }

        $parts = parse_url($this->baseUrl);
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECT_TO => [$parts['host'] . ':' . $parts['port'] . ':' . $this->connectHost . ':80'],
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
            throw new \RuntimeException("HTTP request failed: $method $path: " . curl_error($curl));
        }

        foreach ($responseHeaders['set-cookie'] ?? [] as $cookie) {
            $this->storeCookie($cookie);
        }

        return new HttpResponse($status, $responseHeaders, (string) $content);
    }

    private function storeCookie(string $line): void
    {
        $parts = array_map('trim', explode(';', $line));
        [$name, $value] = array_pad(explode('=', array_shift($parts), 2), 2, '');

        $path = '/';
        $expired = false;
        foreach ($parts as $attribute) {
            if (preg_match('/^path=(.+)$/i', $attribute, $m)) {
                $path = $m[1];
            }
            if (preg_match('/^expires=(.+)$/i', $attribute, $m) && strtotime($m[1]) !== false && strtotime($m[1]) < time()) {
                $expired = true;
            }
        }
        if ($expired) {
            unset($this->cookies[$name . ' ' . $path]);
            return;
        }
        $this->cookies[$name . ' ' . $path] = ['name' => $name, 'value' => $value, 'path' => $path];
    }
}
