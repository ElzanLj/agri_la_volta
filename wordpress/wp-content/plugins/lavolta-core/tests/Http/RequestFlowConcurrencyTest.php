<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\FakeSmtpServer;
use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** Sendings that arrive at the same moment (curl_multi: the site answers them in parallel processes). */
final class RequestFlowConcurrencyTest extends RequestFlowHttpTestCase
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

    /**
     * Posts all the forms to the sending step together.
     *
     * @param list<array<string, string>> $forms
     * @return list<array{status: int, location: string}>
     */
    private function sendTogether(array $forms): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($forms as $fields) {
            $curl = curl_init(self::BASE_URL . self::path('request.submit'));
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER => ['Expect:'],
                CURLOPT_TIMEOUT => 60,
                CURLOPT_CONNECT_TO => ['127.0.0.1:8082:wordpress-test:80'],
                CURLOPT_POSTFIELDS => http_build_query($fields),
            ]);
            curl_multi_add_handle($multi, $curl);
            $handles[] = $curl;
        }
        do {
            $state = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running > 0 && $state === CURLM_OK);

        $answers = [];
        foreach ($handles as $curl) {
            $raw = (string) curl_multi_getcontent($curl);
            preg_match('/^Location: (\S+)/mi', substr($raw, 0, (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE)), $m);
            $answers[] = ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'location' => $m[1] ?? ''];
            curl_multi_remove_handle($multi, $curl);
        }
        curl_multi_close($multi);
        return $answers;
    }

    /** @return array<string, string> a complete form of the sending step */
    private function formOf(string $name, int $tokenAge = 100): array
    {
        [$in, $out] = $this->stay();
        return ['_form' => self::formToken($tokenAge), 'privacy_accepted' => '1', 'apartment' => 'margherita', 'first_name' => $name]
            + $this->searchParams($in, $out) + self::CUSTOMER;
    }

    private function prepare(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
    }

    /** @param list<array{status: int, location: string}> $answers */
    private function assertOneRequestAndOneEmail(array $answers): void
    {
        self::assertSame(1, $this->requestCount(), (string) json_encode($answers));
        self::assertSame(1, $this->countRows('email_outbox', "type = 'new_request_admin'"));
        self::assertCount(1, $this->smtp->messages());
        $reference = (string) $this->scalar('SELECT reference FROM {{booking_requests}}');
        foreach ($answers as $answer) {
            if ($answer['status'] === 303) {
                self::assertSame(self::path('request.received') . '?rif=' . $reference, $answer['location']);
            }
        }
    }

    public function testTheSameFormSentSixTimesAtOnceIsOneRequestAndOneEmail(): void
    {
        $this->prepare();

        $answers = $this->sendTogether(array_fill(0, 6, $this->formOf('Mario'))); // within the limit: none is refused

        self::assertSame(array_fill(0, 6, 303), array_column($answers, 'status'), (string) json_encode($answers));
        $this->assertOneRequestAndOneEmail($answers);
    }

    public function testTheSameFormSentTenTimesAtOnceNeverStoresTwice(): void
    {
        $this->prepare();
        $form = $this->formOf('Mario');

        $answers = $this->sendTogether(array_fill(0, 10, $form));

        self::assertSame([], array_diff(array_column($answers, 'status'), [303, 429]), (string) json_encode($answers));
        self::assertLessThanOrEqual(1, $this->requestCount());
        // The limit counts every attempt before answering: in a burst this large all of them can be refused. The
        // refused ones are not counted, so the same form sent again is accepted.
        if ($this->requestCount() === 0) {
            $answers = $this->sendTogether([$form]);
        }
        $this->assertOneRequestAndOneEmail($answers);
    }

    public function testTwentyDifferentFormsFromOneAddressStoreAtMostSix(): void
    {
        $this->prepare();
        $forms = [];
        for ($i = 0; $i < 20; $i++) {
            $forms[] = $this->formOf("Ospite $i", 100 + $i);
        }

        $statuses = array_column($this->sendTogether($forms), 'status');

        $counts = array_count_values($statuses);
        $stored = $this->requestCount();
        self::assertSame([], array_diff($statuses, [303, 429]), (string) json_encode($counts));
        self::assertLessThanOrEqual(6, $stored);
        self::assertSame($stored, $counts[303] ?? 0);
        self::assertSame($stored, $this->countRows('rate_limit_hits', "bucket = 'public_request'"), 'refused attempts are not kept');
        self::assertSame($stored, $this->countRows('email_outbox', "type = 'new_request_admin'"));

        // One after the other, the places left (the burst may fill fewer than six) are taken and no more.
        for ($i = $stored; $i < 6; $i++) {
            self::assertSame(303, $this->sendTogether([$this->formOf("Dopo $i", 200 + $i)])[0]['status']);
        }
        self::assertSame(429, $this->sendTogether([$this->formOf('Uno di troppo', 300)])[0]['status']);
        self::assertSame(6, $this->requestCount());
    }

    public function testTwoVisitorsSendingTheSameDatesTogetherLeaveTwoPendingRequests(): void
    {
        $this->prepare();

        $answers = $this->sendTogether([$this->formOf('Mario'), $this->formOf('Anna', 101)]);

        self::assertSame([303, 303], array_column($answers, 'status'), (string) json_encode($answers));
        self::assertNotSame($answers[0]['location'], $answers[1]['location']);
        self::assertSame(2, $this->countRows('booking_requests', "status = 'pending'"));
        self::assertSame(0, $this->countRows('bookings'));
    }
}
