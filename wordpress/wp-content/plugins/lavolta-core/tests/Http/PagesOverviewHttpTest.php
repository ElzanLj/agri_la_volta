<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;

/** Sito > Pagine: the list and the reminder of the texts still to check or write (ported from the overview of Admin > Pagine). */
final class PagesOverviewHttpTest extends PageEditingHttpTestCase
{
    private function overview(): string
    {
        $response = $this->admin->get(self::adminPath('lavolta-pagine'));
        self::assertSame(200, $response->status, $response->body);
        return (string) preg_replace('/\s+/', ' ', $response->body);
    }

    private function age(int $days): void
    {
        $date = gmdate('Y-m-d H:i:s', time() - $days * 86400 - 60);
        $this->db->prepare('UPDATE {{_}}posts SET post_modified = ?, post_modified_gmt = ? WHERE ID IN (' . implode(',', $this->pageIds()) . ')')->execute([$date, $date]);
    }

    public function testTheOverviewListsThePagesWithTheirLinks(): void
    {
        $body = $this->overview();
        foreach (['Home', 'L&#039;agriturismo', 'Appartamenti', 'Dintorni', 'Contatti', 'Privacy', 'Cookie'] as $name) {
            self::assertStringContainsString('<th scope="row">' . $name . '</th>', $body);
        }
        self::assertSame(14, substr_count($body, '>Modifica<span'));
        self::assertStringContainsString('post.php?post=' . $this->pageId('around', 'en') . '&#038;action=edit', $body);
        self::assertStringContainsString('manca EN', $this->overviewAfter('around'));
    }

    private function overviewAfter(string $key): string
    {
        $this->setPage($key, 'it', ['post_content' => self::sectionBlock('Solo italiano', ['body' => ['Testo']])]);
        $this->setPage($key, 'en', ['post_content' => '']);
        return $this->overview();
    }

    public function testTheReminderCountsTheProposalsAndTurnsRedAfterAMonth(): void
    {
        $body = $this->overview();
        self::assertStringContainsString('13 sezioni da verificare o da scrivere', $body);
        self::assertStringNotContainsString('alert-error', $body);

        $this->age(31);
        $body = $this->overview();
        self::assertStringContainsString('class="alert alert-error" role="alert"', $body);
        self::assertStringContainsString('31 giorni', $body);
        self::assertStringContainsString('Nessuna sezione viene cancellata da sola', $body);
    }

    public function testThereIsNoReminderWithoutProposals(): void
    {
        $this->emptyPages();
        self::assertStringNotContainsString('da verificare o da scrivere', $this->overview());
    }

    public function testAProposalCannotBeShown(): void
    {
        $before = $this->content('around');
        $message = $this->refusal($this->savePage('around', ['content' => self::sectionBlock('[DA VERIFICARE] Terme', ['body' => ['Testo']])]));
        self::assertStringContainsString('Il titolo contiene ancora', $message);
        self::assertSame($before, $this->content('around'));
    }
}
