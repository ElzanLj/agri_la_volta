<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\FakeSmtpServer;
use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** The e-mail of a request sent from the public form, received by a fake SMTP server. */
final class RequestFlowMailTest extends RequestFlowHttpTestCase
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

    public function testNoAcknowledgementIsEverSentToTheGuestOnSubmission(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();

        self::assertSame(303, $this->sendFromSummary($client, $this->toSummary($client, 'margherita', $in, $out))->status);

        $messages = $this->smtp->messages();
        self::assertCount(1, $messages, 'sent at once, to the manager only');
        self::assertSame(['admin@lavolta.test'], $messages[0]['rcpt_to']);
        self::assertMatchesRegularExpression('/^Reply-To:.*mario\.rossi@example\.test/mi', $messages[0]['data']);
        self::assertSame(['new_request_admin'], array_column($this->db->query('SELECT type FROM {{email_outbox}}')->fetchAll(), 'type'));
        self::assertSame('sent', $this->scalar('SELECT status FROM {{email_outbox}}'));
    }

    public function testAnSmtpOutageDoesNotLoseTheRequest(): void
    {
        $this->smtp->setScenario('greeting_421');
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();

        self::assertSame(303, $this->sendFromSummary($client, $this->toSummary($client, 'margherita', $in, $out))->status);

        self::assertSame(1, $this->requestCount());
        self::assertSame('failed', $this->scalar('SELECT status FROM {{email_outbox}}'));
    }
}
