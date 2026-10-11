<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Database\RowVersion;
use App\Domain\BusyException;
use App\Domain\StaleVersionException;
use App\Domain\StateException;
use App\Domain\ValidationException;
use App\Http\Admin\ErrorMessages;
use App\Http\Admin\Flash;
use App\Http\Request;
use App\Http\Response;
use App\Service\PageAdminService;

/**
 * Admin > Pagine: title, introduction and search-engine texts of the fixed pages, and their text sections
 * (add, edit, move up/down, show/hide, delete). Pages and URLs are never created or renamed here.
 */
final class PageController extends BasePage
{
    private const STALE_PAGE = 'Qualcun altro ha modificato questa pagina mentre la stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).';
    private const STALE_SECTION = 'Qualcun altro ha modificato questa sezione mentre la stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).';
    private const BUSY = 'Il sistema è occupato: riprova tra qualche istante.';

    public function index(Request $request): Response
    {
        return $this->render('admin/pages/index', ['title' => 'Pagine', 'pages' => $this->service()->pages(), 'proposals' => $this->service()->proposals()]);
    }

    /** @param array<string, string> $params */
    public function edit(Request $request, array $params): Response
    {
        $page = $this->page($params);
        if ($page === null) {
            return $this->notFound();
        }
        return $this->pagePage($page, $page['values'], (int) $page['row_version'], [], 200);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $page = $this->page($params);
        if ($page === null) {
            return $this->notFound();
        }
        $values = $this->pageValuesFrom($request);
        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));
        try {
            $changed = $this->service()->updatePage((string) $page['page_key'], $values, $version);
        } catch (ValidationException $e) {
            return $this->pagePage($page, $values, $version, ErrorMessages::forFields($e->errors()), 422);
        } catch (StaleVersionException) {
            return $this->pagePage($page, $values, $version, [], 409, self::STALE_PAGE, true);
        } catch (StateException) {
            return $this->notFound();
        } catch (BusyException) {
            return $this->pagePage($page, $values, $version, [], 503, self::BUSY);
        }
        Flash::ok($changed ? 'Pagina salvata.' : 'Nessuna modifica da salvare.');
        return $this->redirect('/admin/pagine/' . $page['page_key']);
    }

    /** @param array<string, string> $params */
    public function newSection(Request $request, array $params): Response
    {
        $page = $this->page($params);
        if ($page === null || !$page['takes_sections']) {
            return $this->notFound();
        }
        $values = ['is_visible' => '1', 'title_it' => '', 'title_en' => '', 'body_it' => '', 'body_en' => '', 'link_text_it' => '', 'link_text_en' => '', 'link_url' => '', 'media_id' => ''];
        return $this->sectionPage($page, null, $values, 0, [], 200);
    }

    /** @param array<string, string> $params */
    public function createSection(Request $request, array $params): Response
    {
        $page = $this->page($params);
        if ($page === null || !$page['takes_sections']) {
            return $this->notFound();
        }
        $values = $this->sectionValuesFrom($request);
        try {
            $this->service()->addSection((string) $page['page_key'], $values);
        } catch (ValidationException $e) {
            return $this->sectionPage($page, null, $values, 0, ErrorMessages::forFields($e->errors()), 422);
        } catch (StateException $e) {
            if ($e->reason === 'sections_full') {
                return $this->sectionPage($page, null, $values, 0, [], 422, ErrorMessages::forCode('sections_full'));
            }
            return $this->notFound();
        } catch (BusyException) {
            return $this->sectionPage($page, null, $values, 0, [], 503, self::BUSY);
        }
        Flash::ok('Sezione aggiunta.');
        return $this->redirect('/admin/pagine/' . $page['page_key']);
    }

    /** @param array<string, string> $params */
    public function editSection(Request $request, array $params): Response
    {
        [$page, $section] = $this->pageAndSection($params);
        if ($page === null || $section === null) {
            return $this->notFound();
        }
        return $this->sectionPage($page, $section, $this->formValues($section['values']), (int) $section['row_version'], [], 200);
    }

    /** @param array<string, string> $params */
    public function updateSection(Request $request, array $params): Response
    {
        [$page, $section] = $this->pageAndSection($params);
        if ($page === null || $section === null) {
            return $this->notFound();
        }
        $values = $this->sectionValuesFrom($request);
        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));
        try {
            $changed = $this->service()->updateSection((string) $page['page_key'], (int) $section['id'], $values, $version);
        } catch (ValidationException $e) {
            return $this->sectionPage($page, $section, $values, $version, ErrorMessages::forFields($e->errors()), 422);
        } catch (StaleVersionException) {
            return $this->sectionPage($page, $section, $values, $version, [], 409, self::STALE_SECTION, true);
        } catch (StateException) {
            return $this->notFound();
        } catch (BusyException) {
            return $this->sectionPage($page, $section, $values, $version, [], 503, self::BUSY);
        }
        Flash::ok($changed ? 'Sezione salvata.' : 'Nessuna modifica da salvare.');
        return $this->redirect('/admin/pagine/' . $page['page_key']);
    }

    /** @param array<string, string> $params */
    public function moveUp(Request $request, array $params): Response
    {
        return $this->move($params, 'up');
    }

    /** @param array<string, string> $params */
    public function moveDown(Request $request, array $params): Response
    {
        return $this->move($params, 'down');
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        return $this->visibility($params, true);
    }

    /** @param array<string, string> $params */
    public function hide(Request $request, array $params): Response
    {
        return $this->visibility($params, false);
    }

    /** Confirmation page: writes nothing. @param array<string, string> $params */
    public function deleteForm(Request $request, array $params): Response
    {
        [$page, $section] = $this->pageAndSection($params);
        if ($page === null || $section === null) {
            return $this->notFound();
        }
        return $this->render('admin/pages/section_delete', ['title' => 'Elimina la sezione', 'page' => $page, 'section' => $section]);
    }

    /** @param array<string, string> $params */
    public function deleteSection(Request $request, array $params): Response
    {
        [$page, $section] = $this->pageAndSection($params);
        if ($page === null || $section === null) {
            return $this->notFound();
        }
        try {
            $this->service()->deleteSection((string) $page['page_key'], (int) $section['id']);
        } catch (StateException) {
            return $this->notFound();
        } catch (BusyException) {
            Flash::error(self::BUSY);
            return $this->redirect('/admin/pagine/' . $page['page_key']);
        }
        Flash::ok('Sezione eliminata.');
        return $this->redirect('/admin/pagine/' . $page['page_key']);
    }

    // === Helpers ================================================================

    private function service(): PageAdminService
    {
        return new PageAdminService($this->app->db());
    }

    /** @param array<string, string> $params @return array<string, mixed>|null */
    private function page(array $params): ?array
    {
        return $this->service()->page((string) ($params['key'] ?? ''));
    }

    /**
     * The page and the section, the section only if it belongs to THIS page (an id from another page is "not found").
     *
     * @param array<string, string> $params
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>}
     */
    private function pageAndSection(array $params): array
    {
        $page = $this->page($params);
        $id = $this->id($params);
        if ($page === null || $id === null) {
            return [null, null];
        }
        return [$page, $this->service()->section((string) $page['page_key'], $id)];
    }

    /** @param array<string, string> $params */
    private function move(array $params, string $direction): Response
    {
        [$page, $section] = $this->pageAndSection($params);
        if ($page === null || $section === null) {
            return $this->notFound();
        }
        try {
            $this->service()->move((string) $page['page_key'], (int) $section['id'], $direction);
        } catch (StateException) {
            return $this->notFound();
        } catch (BusyException) {
            Flash::error(self::BUSY);
        }
        return $this->redirect('/admin/pagine/' . $page['page_key']);
    }

    /** @param array<string, string> $params */
    private function visibility(array $params, bool $visible): Response
    {
        [$page, $section] = $this->pageAndSection($params);
        if ($page === null || $section === null) {
            return $this->notFound();
        }
        try {
            $this->service()->setVisible((string) $page['page_key'], (int) $section['id'], $visible);
            Flash::ok($visible ? 'Sezione mostrata sul sito.' : 'Sezione nascosta: non compare più sul sito.');
        } catch (ValidationException $e) {
            Flash::error('La sezione non può essere mostrata: ' . implode(' ', ErrorMessages::forFields($e->errors())));
        } catch (StateException) {
            return $this->notFound();
        } catch (BusyException) {
            Flash::error(self::BUSY);
        }
        return $this->redirect('/admin/pagine/' . $page['page_key']);
    }

    /** @return array<string, string> */
    private function pageValuesFrom(Request $request): array
    {
        $values = ['is_draft' => $request->input('is_draft') === '1' ? '1' : '0', 'hero_media_id' => $request->input('hero_media_id')];
        foreach (['it', 'en'] as $locale) {
            foreach (['title', 'intro', 'meta_title', 'meta_description'] as $field) {
                $values[$field . '_' . $locale] = $request->input($field . '_' . $locale);
            }
        }
        return $values;
    }

    /** @return array<string, string> */
    private function sectionValuesFrom(Request $request): array
    {
        $values = ['is_visible' => $request->input('is_visible') === '1' ? '1' : '0', 'link_url' => $request->input('link_url'), 'media_id' => $request->input('media_id')];
        foreach (['it', 'en'] as $locale) {
            foreach (['title', 'body', 'link_text'] as $field) {
                $values[$field . '_' . $locale] = $request->input($field . '_' . $locale);
            }
        }
        return $values;
    }

    /**
     * @param array<string, mixed> $stored values as the service returns them
     * @return array<string, string> values as the form shows them
     */
    private function formValues(array $stored): array
    {
        return array_map(static fn ($v): string => $v === null ? '' : (string) $v, $stored);
    }

    /**
     * @param array<string, mixed> $page
     * @param array<string, mixed> $values
     * @param array<string, string> $errors
     */
    private function pagePage(array $page, array $values, int $version, array $errors, int $status, ?string $notice = null, bool $stale = false): Response
    {
        $values = $this->formValues($values);
        return $this->render('admin/pages/edit', [
            'title' => 'Pagina ' . $this->label((string) $page['page_key']),
            'page' => $page,
            'label' => $this->label((string) $page['page_key']),
            'values' => $values,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
            'sections' => $page['takes_sections'] ? $this->service()->sections((string) $page['page_key']) : [],
            'sectionsMax' => PageAdminService::MAX_SECTIONS,
            'media' => $page['page_key'] === 'home' ? $this->service()->mediaChoices() : [],
        ], $status);
    }

    /**
     * @param array<string, mixed> $page
     * @param array<string, mixed>|null $section null for a new section
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function sectionPage(array $page, ?array $section, array $values, int $version, array $errors, int $status, ?string $notice = null, bool $stale = false): Response
    {
        return $this->render('admin/pages/section', [
            'title' => $section === null ? 'Nuova sezione' : 'Modifica la sezione',
            'page' => $page,
            'label' => $this->label((string) $page['page_key']),
            'section' => $section,
            'values' => $this->formValues($values),
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
            'media' => $this->service()->mediaChoices(),
        ], $status);
    }

    private function label(string $key): string
    {
        return ['home' => 'Home', 'farm' => 'L\'agriturismo', 'apartments' => 'Appartamenti', 'around' => 'Dintorni', 'contact' => 'Contatti', 'privacy' => 'Privacy', 'cookies' => 'Cookie'][$key] ?? $key;
    }
}
