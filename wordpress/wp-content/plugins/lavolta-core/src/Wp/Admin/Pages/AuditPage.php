<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\Labels;
use LaVolta\Repository\ListFilters;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;

/** Read-only change history (SPEC §15). */
final class AuditPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('storico');
    }

    public function title(): string
    {
        return __('Storico', 'lavolta');
    }

    protected function prepare(): void
    {
        $filters = ListFilters::fromQuery(Input::queryAll(), allowedEntities: Labels::ENTITIES);
        $valid = $filters->isValid();
        $queries = $this->queries();

        $this->show('audit/index', $this->title(), [
            'filters' => $filters,
            'rows' => $valid ? $queries->audit($filters) : [],
            'pagination' => $this->pagination($filters->page, $valid ? $queries->countAudit($filters) : 0, ListFilters::PER_PAGE),
        ], $valid ? 200 : 400);
    }
}
