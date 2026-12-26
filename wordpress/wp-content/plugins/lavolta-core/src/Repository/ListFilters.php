<?php

declare(strict_types=1);

namespace LaVolta\Repository;

use LaVolta\Domain\StayDates;
use LaVolta\Service\BookingService;

/**
 * Validated list filters read from the query string: status, apartment, origin, period, page.
 * Invalid values never reach the SQL layer; they are reported and the list is shown empty.
 */
final class ListFilters
{
    public const PER_PAGE = 50;

    /** @param array<string, string> $errors */
    private function __construct(
        public readonly ?string $status,
        public readonly ?int $apartmentId,
        public readonly ?string $origin,
        public readonly ?string $from,
        public readonly ?string $to,
        public readonly ?string $entity,
        public readonly int $page,
        public readonly array $errors,
    ) {
    }

    /**
     * @param array<array-key, mixed> $query the query string parameters, already unslashed
     * @param array<string, string> $allowedStatuses value => label
     * @param array<string, string> $allowedEntities value => label (only for the audit log)
     */
    public static function fromQuery(array $query, array $allowedStatuses = [], bool $withOrigin = false, array $allowedEntities = []): self
    {
        $errors = [];
        foreach (['stato', 'appartamento', 'origine', 'tipo', 'dal', 'al', 'pagina'] as $key) {
            if (is_array($query[$key] ?? null)) {
                $errors[$key] = 'Parametro non valido.';
            }
        }
        $read = static fn (string $key): string => is_string($query[$key] ?? null) ? $query[$key] : '';

        $status = $read('stato');
        if ($status !== '' && !isset($allowedStatuses[$status])) {
            $errors['stato'] = 'Stato non valido.';
        }

        $apartment = $read('appartamento');
        $apartmentId = null;
        if ($apartment !== '') {
            if (preg_match('/^\d{1,9}\z/', $apartment)) {
                $apartmentId = (int) $apartment;
            } else {
                $errors['appartamento'] = 'Appartamento non valido.';
            }
        }

        $origin = $read('origine');
        if ($origin !== '' && (!$withOrigin || !in_array($origin, ['website', ...BookingService::MANUAL_ORIGINS], true))) {
            $errors['origine'] = 'Origine non valida.';
        }

        $entity = $read('tipo');
        if ($entity !== '' && !isset($allowedEntities[$entity])) {
            $errors['tipo'] = 'Tipo non valido.';
        }

        $from = $read('dal');
        $to = $read('al');
        foreach (['dal' => $from, 'al' => $to] as $field => $value) {
            if ($value !== '' && !StayDates::isValidDate($value)) {
                $errors[$field] = 'Data non valida.';
            }
        }
        if ($from !== '' && $to !== '' && !isset($errors['dal']) && !isset($errors['al']) && $to <= $from) {
            $errors['al'] = 'La data finale deve essere successiva a quella iniziale.';
        }

        $page = $read('pagina');
        $pageNumber = 1;
        if ($page !== '') {
            if (preg_match('/^\d{1,6}\z/', $page) && (int) $page >= 1) {
                $pageNumber = (int) $page;
            } else {
                $errors['pagina'] = 'Pagina non valida.';
            }
        }

        return new self(
            ($status === '' || isset($errors['stato'])) ? null : $status,
            $apartmentId,
            ($origin === '' || isset($errors['origine'])) ? null : $origin,
            ($from === '' || isset($errors['dal'])) ? null : $from,
            ($to === '' || isset($errors['al'])) ? null : $to,
            ($entity === '' || isset($errors['tipo'])) ? null : $entity,
            $pageNumber,
            $errors,
        );
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    public function offset(): int
    {
        return ($this->page - 1) * self::PER_PAGE;
    }

    /** Query string for links that keep the current filters (without the page). @return array<string, string> */
    public function queryParams(): array
    {
        return array_filter([
            'stato' => $this->status,
            'appartamento' => $this->apartmentId === null ? null : (string) $this->apartmentId,
            'origine' => $this->origin,
            'dal' => $this->from,
            'al' => $this->to,
            'tipo' => $this->entity,
        ], static fn (?string $v): bool => $v !== null && $v !== '');
    }
}
