<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

final class HttpResponse
{
    /** @param array<string, list<string>> $headers lower-case name => values */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    /** Every value of a header, joined (WordPress and the plugin can both send one). */
    public function headerLine(string $name): string
    {
        return implode(', ', $this->headers[strtolower($name)] ?? []);
    }

    /** @return list<string> raw Set-Cookie header lines */
    public function setCookies(): array
    {
        return $this->headers['set-cookie'] ?? [];
    }

    public function location(): ?string
    {
        return $this->header('location');
    }
}
