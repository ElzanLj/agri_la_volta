<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Service\PageAdminService;
use LaVolta\Site\Routes;
use LaVolta\Support\Url;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Page;
use LaVolta\Wp\Admin\View;
use LaVolta\Wp\Front\BlockContent;
use LaVolta\Wp\Front\BlockRules;
use LaVolta\Wp\Front\Pages;
use LaVolta\Wp\Front\SectionKinds;
use LaVolta\Wp\Plugin;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Sito › Pagine: the 14 fixed pages at a glance, with the links to the editor, and what needs attention
 * (proposals still to check or write, English missing, drafts). Its one action repairs the pages.
 */
final class PagesOverviewPage extends Page
{
    public function slug(): string
    {
        return AdminUrl::slug('pagine');
    }

    public function title(): string
    {
        return __('Pagine', 'lavolta');
    }

    protected function handlePost(): void
    {
        $this->verifyPost('pages_repair');
        $done = Plugin::ensurePages();
        if ($done === null) {
            Flash::error(__('La riparazione delle pagine non è riuscita: il motivo è nel registro del plugin.', 'lavolta'));
        } else {
            Flash::ok($done === []
                ? __('Le pagine erano già a posto.', 'lavolta')
                : sprintf(__('Pagine riparate (modifiche: %d).', 'lavolta'), count($done)));
        }
        $this->redirect(AdminUrl::page('pagine'));
    }

    public function render(): void
    {
        $ids = Pages::ids();
        $rows = [];
        $proposals = ['count' => 0, 'oldest_days' => 0];
        $italianShown = [];
        foreach (Pages::definitions() as $name => $definition) {
            $post = get_post($ids[$name] ?? 0);
            if (!$post instanceof WP_Post) {
                continue;
            }
            $key = $definition['key'];
            $sections = BlockContent::sections($post->post_content);
            $shown = count(BlockContent::visible($sections, $key));
            $open = count(array_filter($sections, static fn (array $s): bool => PageAdminService::isProposal($s['title'])));
            if ($open > 0) {
                $proposals['count'] += $open;
                // How long the page that holds the proposal has been left untouched.
                $proposals['oldest_days'] = max($proposals['oldest_days'], (int) floor((time() - (int) get_post_timestamp($post, 'modified')) / DAY_IN_SECONDS));
            }
            if ($definition['locale'] === 'it') {
                $italianShown[$key] = $shown;
            }
            $rows[] = [
                'name' => BlockRules::NAMES[$key],
                'locale' => $definition['locale'],
                'takes_sections' => isset(SectionKinds::PAGES[$key]),
                // Sections whose kind this page does not take: the public site leaves them out.
                'unknown' => count(array_filter($sections, static fn (array $s): bool => !in_array($s['kind'], SectionKinds::PAGES[$key] ?? [], true))),
                'sections' => count($sections),
                'shown' => $shown,
                'proposals' => $open,
                'missing_english' => $definition['locale'] === 'en' && $shown === 0 && ($italianShown[$key] ?? 0) > 0,
                'draft' => BlockContent::isDraft($post->ID, $key),
                'edit' => (string) get_edit_post_link($post->ID, 'raw'),
                'view' => Url::to(Routes::path($key, $definition['locale'])),
            ];
        }
        $proposals['overdue'] = $proposals['oldest_days'] >= PageAdminService::PROPOSAL_OVERDUE_DAYS;
        View::render('pages/index', $this->title(), ['rows' => $rows, 'proposals' => $proposals, 'problems' => Pages::check()]);
    }
}
