<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** Messages of "Scriveteci": sent from the public form, read and marked as handled by the manager. */
final class MessagesPageTest extends RequestFlowHttpTestCase
{
    private const PAGE = 'lavolta-messaggi';

    /** @param array<string, string> $over */
    private function write(array $over = []): void
    {
        $sent = $this->client()->post(self::path('contact.submit'), $over + [
            'first_name' => 'Maria', 'last_name' => 'Bianchi', 'email' => 'maria.bianchi@example.test', 'phone' => '+39 333 7654321',
            'message' => 'Una domanda <b>sulla</b> piscina', 'privacy_accepted' => '1', '_form' => self::formToken(), 'contact_website' => '',
        ]);
        self::assertSame(303, $sent->status);
        self::assertSame(self::path('contact.received'), $sent->location());
    }

    public function testTheContactPageSendsAMessageThatTheManagerReadsAndCloses(): void
    {
        $contact = $this->body('/contatti');
        self::assertStringContainsString('<form class="enquiry" method="post" action="' . self::path('contact.submit') . '" novalidate>', $contact);
        $this->write();
        self::assertStringContainsString('Messaggio inviato', $this->body(self::path('contact.received')));
        self::assertSame(0, $this->requestCount());

        $admin = $this->loggedInClient();
        $list = $admin->get(self::adminPath(self::PAGE, '&status=new'));
        self::assertStringContainsString('Maria Bianchi', $list->body);
        $id = (int) $this->scalar('SELECT id FROM {{contact_messages}}');
        $page = $admin->get(self::adminPath(self::PAGE, "&id=$id"));
        self::assertStringNotContainsString('<b>sulla</b>', $page->body);
        self::assertStringContainsString('&lt;b&gt;sulla&lt;/b&gt;', $page->body);

        $form = $this->form($admin, self::adminPath(self::PAGE, "&id=$id"), 'lavolta_form', 'handled');
        self::assertSame(303, $this->submit($admin, $form, [])->status);
        self::assertSame('handled', $this->scalar('SELECT status FROM {{contact_messages}}'));
    }

    public function testWithoutItsNonceNothingChanges(): void
    {
        $this->write();
        $id = (int) $this->scalar('SELECT id FROM {{contact_messages}}');

        $response = $this->loggedInClient()->post(self::adminPath(self::PAGE, "&id=$id"), ['lavolta_form' => 'handled']);

        self::assertContains($response->status, [400, 403]);
        self::assertSame('new', $this->scalar('SELECT status FROM {{contact_messages}}'));
    }

    public function testDatesWithoutAnApartmentAreAMessageWithTheDates(): void
    {
        [$in, $out] = $this->stay();

        $this->write(['check_in' => $in, 'check_out' => $out, 'adults' => '2', 'children' => '1', 'children_ages' => '4 anni', 'message' => '']);

        self::assertSame([$in, $out, null, '4 anni'], array_values($this->row('SELECT check_in, check_out, apartment_id, children_ages FROM {{contact_messages}}')));
        self::assertSame(0, $this->requestCount());
        self::assertSame(1, $this->countRows('email_outbox', "type = 'contact_admin'"));
    }
}
