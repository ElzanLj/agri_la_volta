<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\FakeSmtpServer;
use LaVolta\Tests\Support\Http\BookingHttpTestCase;
use LaVolta\Tests\Support\Http\Form;

/**
 * The e-mails of the decisions, sent for real by the site to the fake SMTP server (there is no cron in the test
 * site: they leave right after the decision), the cancellation draft and the WhatsApp links.
 */
final class AdminMailTest extends BookingHttpTestCase
{
    private ?FakeSmtpServer $smtp = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->smtp = FakeSmtpServer::start('ok', 2525, '0.0.0.0');
    }

    protected function tearDown(): void
    {
        $this->smtp?->stop();
        $this->smtp = null;
        parent::tearDown();
    }

    /** @return list<array{mail_from: ?string, rcpt_to: list<string>, auth_user: ?string, data: string}> */
    private function received(): array
    {
        return $this->smtp->messages();
    }

    private function bodyOf(string $data): string
    {
        [, $body] = explode("\r\n\r\n", $data, 2) + [1 => ''];
        return str_replace("\r\n", "\n", quoted_printable_decode($body));
    }

    /**
     * A pending request without its queued manager notification, so a test only sees the e-mails of the admin action.
     *
     * @param array<string, mixed> $overrides
     * @return array{id: int, reference: string}
     */
    private function quietRequest(string $in = '2027-06-10', string $out = '2027-06-15', array $overrides = []): array
    {
        $request = $this->makeRequest($in, $out, $overrides);
        $this->db->exec("DELETE FROM {{email_outbox}} WHERE type = 'new_request_admin' AND booking_request_id = " . $request['id']);
        return $request;
    }

    private function outboxStatus(string $type): ?string
    {
        return $this->scalar('SELECT status FROM {{email_outbox}} WHERE type = ?', [$type]);
    }

    // === Decisions ===================================================================

    public function testConfirmingSendsTheGuestMessageAtOnceAndSaysSo(): void
    {
        $request = $this->quietRequest();

        $response = $this->confirm($request['id']);

        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$request['id']]));
        self::assertStringContainsString('Email al cliente inviata.', $this->follow($response)->body);
        $messages = $this->received();
        self::assertCount(1, $messages);
        self::assertSame(['mario.rossi@example.com'], $messages[0]['rcpt_to']);
        self::assertSame('sito@lavolta.test', $messages[0]['mail_from']);
        self::assertStringContainsString('siamo lieti di confermare la sua richiesta ' . $request['reference'], $this->bodyOf($messages[0]['data']));
        self::assertSame('sent', $this->outboxStatus('request_confirmed'));
    }

    public function testAnSmtpOutageDoesNotStopTheConfirmationAndIsShown(): void
    {
        $this->smtp->setScenario('greeting_421');
        $request = $this->quietRequest();

        $response = $this->confirm($request['id']);

        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$request['id']]));
        $page = $this->follow($response)->body;
        self::assertStringContainsString('Richiesta confermata: la prenotazione è stata creata.', $page);
        self::assertStringContainsString('Email al cliente NON inviata', $page);
        self::assertStringContainsString('Verrà ritentata automaticamente', $page);
        self::assertStringContainsString('Non inviata', $page, 'the state of the e-mail is on the page of the booking');
        $row = $this->row("SELECT * FROM {{email_outbox}} WHERE type = 'request_confirmed'");
        self::assertSame(['failed', 'temporary_rejection', 1], [$row['status'], $row['error_code'], (int) $row['attempts']]);
        self::assertSame([], $this->received());
    }

    public function testRejectingInEnglishSendsAnEnglishMessage(): void
    {
        $request = $this->quietRequest('2027-06-10', '2027-06-15', ['locale' => 'en']);

        $response = $this->reject($request['id']);

        self::assertStringContainsString('Email al cliente inviata.', $this->follow($response)->body);
        $body = $this->bodyOf($this->received()[0]['data']);
        self::assertStringContainsString('Unfortunately we are not able to accept request ' . $request['reference'], $body);
        self::assertStringContainsString('from 10 June 2027 to 15 June 2027', $body);
    }

    public function testThePreviewIsTheEmailThatIsSent(): void
    {
        $request = $this->quietRequest();
        $preview = $this->page(self::REQUESTS, '&view=rifiuta&id=' . $request['id'])->body;

        $this->follow($this->reject($request['id']));

        self::assertSame(1, preg_match('#<pre class="mail-preview">(.*?)</pre>#s', $preview, $m));
        $shown = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        self::assertSame(rtrim(str_replace("\r\n", "\n", $shown)), rtrim($this->bodyOf($this->received()[0]['data'])));
    }

    public function testARejectionWithAHangingServerIsStillARejection(): void
    {
        $this->smtp->setScenario('hang');
        $request = $this->quietRequest();
        $form = $this->requestForm($request['id'], 'reject');
        $started = microtime(true);

        $response = $this->send($form);

        self::assertSame(303, $response->status);
        self::assertLessThan(8.0, microtime(true) - $started, 'about the 2 second timeout, not more');
        self::assertSame('rejected', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$request['id']]));
        self::assertSame('timeout', $this->scalar("SELECT error_code FROM {{email_outbox}} WHERE type = 'request_rejected'"));
        self::assertStringContainsString('Email al cliente NON inviata', $this->follow($response)->body);
    }

    public function testTheMessageToTheManagerLinksToTheRequestInTheAdmin(): void
    {
        $request = $this->makeRequest(); // its notification to the manager is still queued
        $other = $this->quietRequest('2027-07-10', '2027-07-15');

        $this->follow($this->confirm($other['id']));

        $manager = array_values(array_filter($this->received(), static fn (array $m): bool => $m['rcpt_to'] === ['admin@lavolta.test']));
        self::assertCount(1, $manager, 'the older notification leaves with the next decision');
        $link = self::BASE_URL . '/wp-admin/admin.php?page=lavolta-richieste&id=' . $request['id'];
        self::assertStringContainsString('Apri la richiesta: ' . $link . "\n", $this->bodyOf($manager[0]['data']));
        self::assertStringContainsString($request['reference'], $this->admin->get($link)->body, 'the link opens the request');
    }

    public function testWorkDeferredDuringARequestRunsWhenWordPressShutsDown(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'deferred');
        $code = 'LaVolta\Support\DeferredWork::defer(static function () { file_put_contents(' . var_export($file, true) . ', "sent"); });';

        $process = proc_open(['wp', '--path=/var/www/html', 'eval', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        self::assertSame(0, proc_close($process), $output);
        self::assertSame('sent', file_get_contents($file), 'the shutdown hook flushed the deferred work');
        unlink($file);
    }

    // === Queue: page, retry, cron ====================================================

    private const EMAIL = 'lavolta-email';

    private function retryForm(): Form
    {
        return $this->form($this->admin, self::adminPath(self::EMAIL), 'lavolta_form', 'retry');
    }

    /** A confirmation whose e-mail could not leave because the server was off; the server is off until restart(). */
    private function failedWithTheServerOff(): int
    {
        $request = $this->quietRequest();
        $this->smtp->stop();
        $this->smtp = null;
        $this->follow($this->confirm($request['id']));
        self::assertSame(['failed', 'connection'], array_values($this->row('SELECT status, error_code FROM {{email_outbox}}')));
        return $request['id'];
    }

    private function restart(): void
    {
        $this->smtp = FakeSmtpServer::start('ok', 2525, '0.0.0.0');
    }

    public function testTheAdminCanRetryFromTheEmailPageOnceTheServerIsBack(): void
    {
        $request = $this->failedWithTheServerOff();
        $form = $this->retryForm();
        $list = $this->page(self::EMAIL, '&stato=failed')->body;
        self::assertStringContainsString('Conferma al cliente', $list);
        self::assertStringContainsString('Prossimo tentativo automatico', $list);
        // «Oggi» warns about it with a link to the failed ones (fase WP 9, block B).
        self::assertMatchesRegularExpression('#<a href="[^"]*page=lavolta-email&\#038;stato=failed">1 email non inviata</a>#', $this->page('lavolta')->body);

        // Still off: the retry fails again and says why, nothing else changes.
        self::assertStringContainsString('Email NON inviata', $this->follow($this->send($form))->body);
        self::assertSame(2, (int) $this->scalar('SELECT attempts FROM {{email_outbox}}'));

        $this->restart();
        self::assertStringContainsString('Email inviata.', $this->follow($this->send($form))->body);
        self::assertSame('sent', $this->scalar('SELECT status FROM {{email_outbox}}'));
        self::assertCount(1, $this->received());
        self::assertSame('smtp-user', $this->received()[0]['auth_user']);
        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$request]));

        // Sending the same form again does not send twice.
        self::assertStringContainsString('già stata inviata', $this->follow($this->send($form))->body);
        self::assertCount(1, $this->received());
    }

    public function testTheRetryButtonOfTheBookingPageWorksToo(): void
    {
        $this->failedWithTheServerOff();
        $booking = (int) $this->scalar('SELECT id FROM {{bookings}}');
        $form = $this->form($this->admin, self::adminPath(self::BOOKINGS, "&id=$booking"), 'lavolta_form', 'retry');
        $this->restart();

        self::assertStringContainsString('Email inviata.', $this->follow($this->send($form))->body);
        self::assertCount(1, $this->received());
    }

    public function testTheEmailPageListsFiltersAndCounts(): void
    {
        $this->smtp->setScenario('greeting_421');
        $a = $this->quietRequest('2027-06-10', '2027-06-15');
        $this->follow($this->confirm($a['id']));
        $this->smtp->setScenario('ok');
        $b = $this->quietRequest('2027-07-10', '2027-07-15');
        $this->follow($this->reject($b['id']));

        $all = $this->page(self::EMAIL);
        self::assertSame(200, $all->status);
        self::assertStringContainsString('Conferma al cliente', $all->body);
        self::assertStringContainsString('Rifiuto al cliente', $all->body);
        self::assertStringContainsString('Non inviata <span class="a-count">(1)</span>', $all->body, 'the view and its counter');
        self::assertStringContainsString('Inviata <span class="a-count">(1)</span>', $all->body);
        self::assertMatchesRegularExpression('#page=lavolta-email&\#038;stato=tutte" aria-current="page">Tutte#', $all->body, 'without a status: the view «Tutte»');
        self::assertStringNotContainsString('MAIL_TRANSPORT=log', $all->body);

        $failed = $this->page(self::EMAIL, '&stato=failed')->body;
        self::assertStringContainsString('Conferma al cliente', $failed);
        self::assertStringNotContainsString('Rifiuto al cliente', $failed);
    }

    public function testRetryOfAMessageThatIsGoneIs404(): void
    {
        $this->failedWithTheServerOff();
        $form = $this->retryForm();
        $this->db->exec('DELETE FROM {{email_outbox}}');

        self::assertSame(404, $this->send($form)->status);
    }

    /** @param list<string> $command */
    private function execute(array $command): string
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), $output);
        return $output;
    }

    /** A failed message whose next attempt is due, with the server back. */
    private function dueMessage(): void
    {
        $this->failedWithTheServerOff();
        $this->restart();
        $this->db->exec("UPDATE {{email_outbox}} SET next_attempt_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE status = 'failed'");
    }

    public function testTheWpCliCommandEmptiesTheQueue(): void
    {
        $this->dueMessage();
        $this->makeRequest('2027-07-10', '2027-07-15'); // and a new one, never tried
        $command = ['wp', '--path=/var/www/html', 'lavolta', 'mail:send', '--limit=10'];

        self::assertStringContainsString('Email elaborate: 2 (sent: 2)', $this->execute($command));
        self::assertSame(0, $this->countRows('email_outbox', "status <> 'sent'"));
        self::assertCount(2, $this->received());
        self::assertStringContainsString('Nessuna email da inviare.', $this->execute($command));
    }

    public function testTheCronScriptSendsWhatIsDue(): void
    {
        $this->dueMessage();
        $script = [PHP_BINARY, '/var/www/html/wp-content/plugins/lavolta-core/bin/send-queued-mail.php', '--limit=10'];

        self::assertStringContainsString('Email elaborate: 1 (sent: 1)', $this->execute($script));
        self::assertSame(['mario.rossi@example.com'], $this->received()[0]['rcpt_to']);
        self::assertStringContainsString('Nessuna email da inviare.', $this->execute($script), 'a second run finds nothing');
    }

    /**
     * The script with the CGI version of PHP, as a web server or a wrong cron line would run it.
     *
     * @param array<string, string> $environment
     * @return array{int, string, string} exit code, output, errors
     */
    private function runWithCgi(array $environment): array
    {
        $script = '/var/www/html/wp-content/plugins/lavolta-core/bin/send-queued-mail.php';
        $process = proc_open(
            ['php-cgi', $script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $environment + array_diff_key(getenv(), ['REQUEST_METHOD' => 1]),
        );
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        return [proc_close($process), $output, $errors];
    }

    public function testTheCronScriptDoesNothingWhenItIsAWebRequest(): void
    {
        $this->dueMessage();
        $script = '/var/www/html/wp-content/plugins/lavolta-core/bin/send-queued-mail.php';

        [, $output] = $this->runWithCgi(['REQUEST_METHOD' => 'GET', 'REDIRECT_STATUS' => '200', 'SCRIPT_FILENAME' => $script]);

        self::assertStringContainsString('Status: 404', $output);
        self::assertStringNotContainsString('Email', $output);
        self::assertSame(1, $this->countRows('email_outbox', "status = 'failed'"), 'still waiting');
        self::assertSame([], $this->received());
    }

    public function testTheCronScriptSaysWhyItCannotRunWithTheCgiBinary(): void
    {
        $this->dueMessage();

        [$code, $output, $errors] = $this->runWithCgi([]);

        self::assertNotSame(0, $code, $output . $errors);
        self::assertStringContainsString('php-cli', $errors);
        self::assertSame(1, $this->countRows('email_outbox', "status = 'failed'"), 'still waiting');
        self::assertSame([], $this->received());
    }

    public function testNoCronIsNeededToSendAfterTheConfirmation(): void
    {
        $request = $this->quietRequest(); // the test site runs with DISABLE_WP_CRON

        $this->follow($this->confirm($request['id']));

        self::assertCount(1, $this->received());
        self::assertStringNotContainsString('lavolta', (string) $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'cron'"), 'and no WP-Cron event is scheduled');
    }

    // === Logs ========================================================================

    public function testNoPersonalDataOrSecretReachesTheLogsOrThePages(): void
    {
        $customer = ['first_name' => 'ZxqNome', 'last_name' => 'ZxqCognome', 'email' => 'zxq.cliente@example.test', 'phone' => '+39 333 7770001', 'notes' => 'ZxqNota riservata'];
        $this->smtp->setScenario('rcpt_550'); // the server answers with the address of the guest in its text
        $request = $this->quietRequest('2027-06-10', '2027-06-15', $customer);
        $form = $this->requestForm($request['id']);
        $this->send($form, ['_lavolta_nonce' => 'ZxqFalso']);
        $confirmed = $this->follow($this->send($form))->body;
        $list = $this->page(self::EMAIL)->body;
        $this->smtp->setScenario('auth_535');
        $this->follow($this->send($this->retryForm()));
        $this->login($this->client(), 'ZxqUtente', 'ZxqPassword!42');

        $log = self::pluginLog();
        self::assertStringContainsString('Mail not delivered', $log);
        self::assertStringContainsString('CSRF check failed', $log);
        self::assertStringContainsString('Admin login failed', $log);
        foreach (['ZxqNome', 'ZxqCognome', 'zxq.cliente', '7770001', 'ZxqNota', 'ZxqFalso', 'ZxqUtente', 'ZxqPassword', 'fictitious-smtp-password', 'smtp-user', $this->accounts['ADMIN_PASSWORD'], '127.0.0.1'] as $secret) {
            self::assertStringNotContainsString($secret, $log . self::debugLog(), "the logs contain: $secret");
        }
        $stored = (string) json_encode($this->row('SELECT * FROM {{email_outbox}}'));
        foreach ([$confirmed, $list, $stored] as $text) {
            self::assertStringNotContainsString('fictitious-smtp-password', $text);
        }
        self::assertStringNotContainsString('zxq.cliente', $stored);
    }

    // === Cancellation: only an explicit, edited draft ================================

    private function confirmedBooking(): int
    {
        $request = $this->quietRequest();
        $this->follow($this->confirm($request['id']));
        return (int) $this->scalar('SELECT id FROM {{bookings}} WHERE booking_request_id = ?', [$request['id']]);
    }

    public function testCancellingNeverSendsAnythingByItself(): void
    {
        $booking = $this->confirmedBooking();
        $sent = count($this->received());
        $queued = $this->countRows('email_outbox');

        $response = $this->cancel($booking, 'prova');

        self::assertSame('cancelled', $this->scalar('SELECT status FROM {{bookings}} WHERE id = ?', [$booking]));
        self::assertCount($sent, $this->received());
        self::assertSame($queued, $this->countRows('email_outbox'), 'nothing is even queued');
        $page = $this->follow($response)->body;
        self::assertStringContainsString('Nessuna email è stata inviata', $page);
        self::assertStringContainsString('Prepara l&#039;email di cancellazione', $page);
    }

    public function testTheDraftIsEditableAndNotSentUntilTheAdminSendsTheEditedText(): void
    {
        $booking = $this->confirmedBooking();
        $this->follow($this->cancel($booking));
        $sent = count($this->received());

        $page = $this->page(self::BOOKINGS, "&id=$booking&view=bozza");
        self::assertSame(200, $page->status);
        self::assertStringContainsString('non viene inviata automaticamente', $page->body);
        self::assertStringContainsString('Cancellazione della prenotazione – Agriturismo La Volta', $page->body);
        self::assertStringContainsString('Gentile Mario Rossi', $page->body);
        self::assertStringContainsString('[Scrivi qui il motivo e le eventuali indicazioni]', $page->body);
        self::assertStringContainsString('href="mailto:mario.rossi%40example.com?subject=', $page->body);
        self::assertStringContainsString('lingua=en', $page->body);
        $form = $this->bookingForm('draft', $booking);
        self::assertCount($sent, $this->received(), 'opening the draft sends nothing');

        // Sending the draft untouched is refused: it still contains the placeholder.
        $unedited = $this->send($form);
        self::assertSame(422, $unedited->status);
        self::assertStringContainsString('Sostituisci o rimuovi il testo tra parentesi quadre', $unedited->body);
        self::assertStringContainsString('aria-describedby="err-body"', $unedited->body);
        self::assertCount($sent, $this->received());

        $edited = "Gentile Mario,\n\nci dispiace: la struttura resta chiusa per un imprevisto.\nÈ possibile spostare l'arrivo.\n\nCordiali saluti\nAgriturismo La Volta";
        $done = $this->send($form, ['subject' => 'Cancellazione prenotazione', 'body' => $edited]);

        self::assertStringEndsWith("page=lavolta-prenotazioni&id=$booking", (string) $done->location());
        self::assertStringContainsString('Email di cancellazione inviata.', $this->follow($done)->body);
        $messages = $this->received();
        self::assertCount($sent + 1, $messages);
        $last = end($messages);
        self::assertSame(['mario.rossi@example.com'], $last['rcpt_to']);
        self::assertStringContainsString('È possibile spostare l\'arrivo.', $this->bodyOf($last['data']));
        self::assertStringNotContainsString('[Scrivi qui', $this->bodyOf($last['data']));
        $row = $this->row("SELECT * FROM {{email_outbox}} WHERE type = 'cancellation'");
        self::assertSame(['sent', null, null], [$row['status'], $row['body'], $row['subject']], 'the text is cleared once sent');
        self::assertSame(1, $this->audit('booking', 'email_queued'));
    }

    public function testAFailedCancellationEmailKeepsTheTextForARetry(): void
    {
        $booking = $this->confirmedBooking();
        $this->follow($this->cancel($booking));
        $form = $this->bookingForm('draft', $booking);
        $this->smtp->setScenario('greeting_421');

        $done = $this->send($form, ['subject' => 'Cancellazione', 'body' => 'Testo definitivo della mail.']);

        self::assertStringContainsString('Email NON inviata', $this->follow($done)->body);
        $row = $this->row("SELECT * FROM {{email_outbox}} WHERE type = 'cancellation'");
        self::assertSame(['failed', 'Testo definitivo della mail.'], [$row['status'], $row['body']]);
        self::assertSame('cancelled', $this->scalar('SELECT status FROM {{bookings}} WHERE id = ?', [$booking]));
    }

    public function testTheDraftIsOnlyForCancelledBookingsAndValidatesTheText(): void
    {
        $booking = $this->confirmedBooking();
        self::assertStringContainsString('disponibile solo dopo aver cancellato', $this->follow($this->page(self::BOOKINGS, "&id=$booking&view=bozza"))->body);

        $this->follow($this->cancel($booking));
        $form = $this->bookingForm('draft', $booking);
        $before = count($this->received());
        foreach ([['', 'testo'], ['oggetto', ''], [str_repeat('x', 201), 'testo'], ['oggetto', str_repeat('y', 10001)]] as [$subject, $body]) {
            self::assertSame(422, $this->send($form, ['subject' => $subject, 'body' => $body])->status);
        }
        self::assertCount($before, $this->received());

        // A form left open while the booking is restored sends nothing.
        $this->service->restoreBooking($booking);
        self::assertStringContainsString('disponibile solo dopo aver cancellato', $this->follow($this->send($form, ['subject' => 'x', 'body' => 'y']))->body);
        self::assertSame(0, $this->countRows('email_outbox', "type = 'cancellation'"));
    }

    public function testABookingWithoutAnAddressCannotBeSentTheDraft(): void
    {
        $id = $this->book();
        $this->service->cancelBooking($id);

        $page = $this->page(self::BOOKINGS, "&id=$id&view=bozza")->body;
        self::assertStringContainsString('nessun indirizzo email', $page);
        self::assertStringNotContainsString('Invia email al cliente', $page);
        self::assertStringNotContainsString('mailto:', $page);

        $post = $this->send($this->bookingForm('draft', $id), ['subject' => 'Cancellazione', 'body' => 'Testo']);
        self::assertSame(422, $post->status);
        self::assertStringContainsString('non ha un indirizzo email', $post->body);
        self::assertSame(0, $this->countRows('email_outbox', "type = 'cancellation'"));
    }

    public function testTheDraftCanBeInEnglish(): void
    {
        $booking = $this->confirmedBooking();
        $this->follow($this->cancel($booking));

        $page = $this->page(self::BOOKINGS, "&id=$booking&view=bozza&lingua=en")->body;

        self::assertStringContainsString('Cancellation of your booking', $page);
        self::assertStringContainsString('from 10 June 2027 to 15 June 2027', $page);
        self::assertStringContainsString('[Write here the reason and any instructions]', $page);
    }

    // === WhatsApp ====================================================================

    private function whatsappHref(string $html): ?string
    {
        return preg_match('#href="(https://wa\.me/[^"]+)"#', $html, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : null;
    }

    public function testTheRequestPageHasAWhatsAppLinkWithAnEditableMessage(): void
    {
        $request = $this->quietRequest('2027-06-10', '2027-06-15', ['phone' => '+39 333 123 4567', 'children' => 1]);

        $page = $this->page(self::REQUESTS, '&id=' . $request['id'])->body;

        $href = $this->whatsappHref($page);
        self::assertNotNull($href);
        self::assertMatchesRegularExpression('#^https://wa\.me/393331234567\?text=[A-Za-z0-9\-_.~%]+$#', $href);
        parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
        self::assertSame(
            "Buongiorno Mario, la contatto in merito alla sua richiesta {$request['reference']} per l'appartamento Margherita dal 10/06 al 15/06 per 2 adulti e 1 bambino.",
            $query['text'],
        );
        self::assertStringContainsString('target="_blank" rel="noopener noreferrer"', $page);
        self::assertStringContainsString('modificabile prima dell&#039;invio', $page);
    }

    public function testNationalAndInternationalNumbersBothWork(): void
    {
        foreach (['333 1234567' => '393331234567', '0039 333 1234567' => '393331234567', '+44 7700 900123' => '447700900123', '0524 587057' => '390524587057'] as $typed => $digits) {
            $request = $this->quietRequest('2027-06-10', '2027-06-12', ['phone' => $typed]);
            self::assertStringStartsWith("https://wa.me/$digits?text=", (string) $this->whatsappHref($this->page(self::REQUESTS, '&id=' . $request['id'])->body), $typed);
        }
    }

    public function testNoLinkIsOfferedForAnUnusableNumber(): void
    {
        foreach (['12345', '+39 333 1234567 int. 5', '+39 333 123 <script>'] as $typed) {
            $request = $this->quietRequest('2027-06-10', '2027-06-12');
            $this->db->prepare('UPDATE {{booking_requests}} SET phone = ? WHERE id = ?')->execute([$typed, $request['id']]); // data from before the validation existed
            $page = $this->page(self::REQUESTS, '&id=' . $request['id'])->body;

            self::assertNull($this->whatsappHref($page), $typed);
            self::assertStringContainsString('numero non utilizzabile per WhatsApp', $page);
            self::assertStringNotContainsString('123 <script>', $page);
        }
    }

    public function testManualBookingsHaveAWhatsAppLinkToo(): void
    {
        $withPhone = $this->service->createManualBooking($this->manualInput('2027-06-10', '2027-06-15', ['guest_name' => 'Famiglia Bianchi', 'phone' => '333 1234567', 'adults' => 3]));
        $noPhone = $this->service->createManualBooking($this->manualInput('2027-07-10', '2027-07-15', ['guest_name' => 'Senza Telefono']));

        $href = $this->whatsappHref($this->page(self::BOOKINGS, "&id=$withPhone")->body);

        self::assertNotNull($href);
        self::assertStringStartsWith('https://wa.me/393331234567?text=', $href);
        parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
        self::assertSame("Buongiorno Famiglia, la contatto in merito alla sua richiesta per l'appartamento Margherita dal 10/06 al 15/06 per 3 adulti.", $query['text']);
        self::assertNull($this->whatsappHref($this->page(self::BOOKINGS, "&id=$noPhone")->body));
    }
}
