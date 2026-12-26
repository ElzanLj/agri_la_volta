<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\BookingHttpTestCase;
use LaVolta\Tests\Support\Http\Form;

/** The forms of the blocks, e-mail queue and export pages, and what may be reached from the web. */
final class OperationsSecurityTest extends BookingHttpTestCase
{
    /** @return array<string, array{Form, array<string, string>}> every new form, with values that would really act */
    private function forms(): array
    {
        $block = ['apartment_id' => (string) $this->apartmentId('rosa'), 'start_date' => '2027-09-01', 'end_date' => '2027-09-03'];
        return [
            'new block' => [$this->form($this->admin, self::adminPath('lavolta-blocchi'), 'lavolta_form', 'create'), $block],
            'remove block' => [$this->form($this->admin, self::adminPath('lavolta-blocchi'), 'lavolta_form', 'remove'), []],
            'retry e-mail' => [$this->form($this->admin, self::adminPath('lavolta-email'), 'lavolta_form', 'retry'), []],
            'export' => [$this->form($this->admin, self::adminPath('lavolta-export'), 'csv', 'richieste'), []],
        ];
    }

    private function seed(): void
    {
        $this->makeRequest(); // queues the message to the manager, which nobody sends: a row to retry
        $this->service->createBlock($this->apartmentId(), '2027-10-01', '2027-10-03');
    }

    public function testEveryPostWithoutAValidNonceOrFromElsewhereIsForbiddenAndChangesNothing(): void
    {
        $this->seed();
        $forms = $this->forms();
        $before = $this->snapshot();
        $outbox = $this->scalar('SELECT CONCAT(status, attempts) FROM {{email_outbox}}');

        foreach ($forms as $name => [$form, $values]) {
            $fields = $values + $form->fields;
            $nonce = $fields['_lavolta_nonce'];
            $without = $fields;
            unset($without['_lavolta_nonce']);

            self::assertSame(403, $this->admin->post($form->action, $without)->status, "$name: no nonce");
            self::assertSame(403, $this->admin->post($form->action, $without + ['_lavolta_nonce' => 'abcdef0123'])->status, "$name: wrong nonce");
            self::assertSame(403, $this->admin->post($form->action . '&_lavolta_nonce=' . $nonce, $without)->status, "$name: nonce in the address");
            self::assertSame(403, $this->admin->post($form->action, $fields, ['Origin' => 'https://evil.example'])->status, "$name: other site");
        }

        $this->assertDatabaseUnchanged($before, 'refused requests change nothing');
        self::assertSame($outbox, $this->scalar('SELECT CONCAT(status, attempts) FROM {{email_outbox}}'));
    }

    public function testAnEditorAndAnAnonymousGet403OrTheLoginOnTheNewPagesAndTheirForms(): void
    {
        $this->seed();
        $forms = $this->forms(); // with the nonces of the administrator
        $editor = $this->editorClient();
        $anonymous = $this->client();
        $before = $this->snapshot();

        foreach (['lavolta-calendario', 'lavolta-blocchi', 'lavolta-email', 'lavolta-storico', 'lavolta-export'] as $page) {
            self::assertSame(403, $editor->get(self::adminPath($page))->status, $page);
        }
        foreach ($forms as $name => [$form, $values]) {
            self::assertSame(403, $editor->post($form->action, $values + $form->fields)->status, "editor: $name");
            $response = $anonymous->post($form->action, $values + $form->fields);
            self::assertSame(302, $response->status, "anonymous: $name");
            self::assertStringContainsString('/wp-login.php', (string) $response->location());
        }

        $this->assertDatabaseUnchanged($before, 'neither may change anything');
        self::assertSame('0', (string) $this->scalar('SELECT attempts FROM {{email_outbox}}'));
    }

    public function testTheScriptsFolderIsNotServedByTheWebServer(): void
    {
        foreach (['bin/send-queued-mail.php', 'bin/', 'bin/.htaccess'] as $path) {
            $response = $this->client()->get('/wp-content/plugins/lavolta-core/' . $path);
            self::assertSame(403, $response->status, $path);
        }
    }
}
