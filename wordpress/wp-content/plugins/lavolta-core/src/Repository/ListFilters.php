<?php

declare(strict_types=1);

namespace LaVolta\Repository;

use LaVolta\Domain\StayDates;
use LaVolta\Service\BookingService;

/**
 * Validated list filters read from the query string: status, period of the view, apartment, origin, dates, page.
 * Invalid values never reach the SQL layer; they are reported and the list is shown empty.
 *
 * Views (fase WP 9): a list may have a default view (e.g. «Da gestire» = stato=pending), applied only when neither
 * "stato" nor "periodo" is in the address. «Tutte» is the explicit value stato=tutte, which the links of the pages
 * carry: an empty status would fall back to the default view on page 2.
 */
final class ListFilters
{
    public const PER_PAGE = 50;
    /** The explicit "every status" of the address. */
    public const ALL = 'tutte';
    /** Values of "periodo": stays not finished yet (departure today or later) or finished. */
    public const PERIODS = ['future', 'past'];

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
        public readonly bool $allStatuses = false,
        public readonly ?string $period = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $query the query string parameters, already unslashed
     * @param array<string, string> $allowedStatuses value => label
     * @param array<string, string> $allowedEntities value => label (only for the audit log)
     * @param array<string, string> $defaultView e.g. ['stato' => 'pending'], used when stato and periodo are both absent
     * @param bool $withPeriod whether the list accepts "periodo" (future|past)
     */
    public static function fromQuery(
        array $query,
        array $allowedStatuses = [],
        bool $withOrigin = false,
        array $allowedEntities = [],
        array $defaultView = [],
        bool $withPeriod = false,
    ): self {
        if (($query['stato'] ?? '') === '' && ($query['periodo'] ?? '') === '') {
            $query = $defaultView + $query;
        }

        $errors = [];
        foreach (['stato', 'periodo', 'appartamento', 'origine', 'tipo', 'dal', 'al', 'pagina'] as $key) {
            if (is_array($query[$key] ?? null)) {
                $errors[$key] = 'Parametro non valido.';
            }
        }
        $read = static fn (string $key): string => is_string($query[$key] ?? null) ? $query[$key] : '';

        $status = $read('stato');
        $all = $status === self::ALL && $allowedStatuses !== [];
        if ($status !== '' && !$all && !isset($allowedStatuses[$status])) {
            $errors['stato'] = 'Stato non valido.';
        }

        $period = $read('periodo');
        if ($period !== '' && (!$withPeriod || !in_array($period, self::PERIODS, true))) {
            $errors['periodo'] = 'Periodo non valido.';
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
            ($status === '' || $all || isset($errors['stato'])) ? null : $status,
            $apartmentId,
            ($origin === '' || isset($errors['origine'])) ? null : $origin,
            ($from === '' || isset($errors['dal'])) ? null : $from,
            ($to === '' || isset($errors['al'])) ? null : $to,
            ($entity === '' || isset($errors['tipo'])) ? null : $entity,
            $pageNumber,
            $errors,
            $all && !isset($errors['stato']),
            ($period === '' || isset($errors['periodo'])) ? null : $period,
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

    /** The view: status (or the explicit «tutte») and period. @return array<string, string> */
    public function viewParams(): array
    {
        return array_filter([
            'stato' => $this->allStatuses ? self::ALL : $this->status,
            'periodo' => $this->period,
        ], static fn (?string $v): bool => $v !== null && $v !== '');
    }

    /** The "other filters" (apartment, origin, dates, type), without the view. @return array<string, string> */
    public function otherParams(): array
    {
        return array_filter([
            'appartamento' => $this->apartmentId === null ? null : (string) $this->apartmentId,
            'origine' => $this->origin,
            'dal' => $this->from,
            'al' => $this->to,
            'tipo' => $this->entity,
        ], static fn (?string $v): bool => $v !== null && $v !== '');
    }

    /** Query string for links that keep the view and the filters (without the page). @return array<string, string> */
    public function queryParams(): array
    {
        return $this->viewParams() + $this->otherParams();
    }
}
