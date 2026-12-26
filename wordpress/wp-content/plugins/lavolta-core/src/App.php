<?php

declare(strict_types=1);

namespace LaVolta;

use Closure;
use LaVolta\Database\Connection;
use LaVolta\Support\Logger;
use PDO;

/**
 * Holds the configuration and the services shared by a request or CLI run.
 */
final class App
{
    private static ?self $current = null;

    private ?PDO $db = null;
    private ?Service\Services $services = null;
    private ?Closure $requestLink = null;

    /** @param ?Closure(): PDO $connect how to open the database; null = from the configuration (see src/Wp) */
    public function __construct(
        public readonly Config $config,
        public readonly Logger $logger,
        private ?Closure $connect = null,
    ) {
        self::$current = $this;
    }

    public static function current(): self
    {
        if (self::$current === null) {
            throw new \LogicException('Application not bootstrapped.');
        }
        return self::$current;
    }

    /** Lazily opens the database connection, so pages that do not need it never touch it. */
    public function db(): PDO
    {
        return $this->db ??= $this->connect === null ? Connection::fromConfig($this->config) : ($this->connect)();
    }

    public function services(): Service\Services
    {
        return $this->services ??= new Service\Services($this);
    }

    /** How to build the address of a request in the admin, for the e-mail to the manager (see src/Wp). */
    public function useRequestLink(Closure $link): void
    {
        $this->requestLink = $link;
    }

    /** @return ?Closure(int): string */
    public function requestLink(): ?Closure
    {
        return $this->requestLink;
    }

    /** Replaces the service wiring (tests inject a mail transport this way). */
    public function useServices(Service\Services $services): void
    {
        $this->services = $services;
    }

    /** URL path prefix when installed in a subdirectory ("" at the domain root). */
    public function basePath(): string
    {
        $path = parse_url($this->config->string('APP_URL'), PHP_URL_PATH);
        return is_string($path) ? rtrim($path, '/') : '';
    }

    public function isHttps(): bool
    {
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        return ($https !== '' && $https !== 'off')
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || str_starts_with($this->config->string('APP_URL'), 'https://');
    }
}
