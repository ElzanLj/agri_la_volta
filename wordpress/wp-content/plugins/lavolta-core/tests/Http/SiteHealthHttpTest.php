<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/** Site Health "La Volta: produzione" and "Coerenza dei dati", on the test site. */
final class SiteHealthHttpTest extends HttpTestCase
{
    protected function tearDown(): void
    {
        $this->db->exec("DELETE FROM {{_}}options WHERE option_name = 'lavolta_mail_cron_last'");
        parent::tearDown();
    }

    /** @return array<string, array{status: string, text: string}> the tests of the group, by name */
    private function health(): array
    {
        $output = $this->wp('eval', 'require_once ABSPATH . "wp-admin/includes/admin.php";
            $all = [];
            foreach (apply_filters("site_status_tests", ["direct" => [], "async" => []])["direct"] as $name => $test) {
                if (str_starts_with($name, "lavolta_prod_")) {
                    $result = call_user_func($test["test"]);
                    $all[substr($name, 13)] = ["status" => $result["status"], "text" => html_entity_decode(wp_strip_all_tags($result["description"]), ENT_QUOTES)];
                }
            }
            echo "JSON:", wp_json_encode($all);');
        return json_decode(substr($output, (int) strpos($output, 'JSON:') + 5), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testEveryCheckAnswersAndNoneShowsAValueOfTheSettings(): void
    {
        $health = $this->health();

        self::assertCount(20, $health);
        foreach ($health as $name => $result) {
            self::assertNotSame('', $result['text'], $name);
            self::assertContains($result['status'], ['good', 'recommended'], "$name: nothing is critical on a test site");
        }
        $text = implode(' ', array_column($health, 'text'));
        foreach (['fictitious-public-form-secret', 'fictitious-smtp-password', 'smtp-user', 'admin@lavolta.test', 'sito@lavolta.test'] as $secret) {
            self::assertStringNotContainsString($secret, $text);
        }
        foreach (['php', 'extensions', 'database', 'secret', 'mail_addresses', 'queue', 'file_edit', 'consistency'] as $name) {
            self::assertSame('good', $health[$name]['status'], $name . ': ' . $health[$name]['text']);
        }
        // What the test site really lacks.
        self::assertStringContainsString('non è cifrata', $health['smtp']['text']);
        self::assertStringContainsString('"testing"', $health['environment']['text']);
        self::assertStringContainsString('spenti', $health['updates']['text']);
        self::assertStringContainsString('https://', $health['https']['text']);
    }

    public function testAStalledQueueAndAStoppedCronAreSaid(): void
    {
        $this->seedRequest();
        $request = (int) $this->scalar('SELECT id FROM {{booking_requests}} LIMIT 1');
        $this->db->prepare("INSERT INTO {{email_outbox}} (type, booking_request_id, created_at) VALUES ('new_request_admin', ?, UTC_TIMESTAMP() - INTERVAL 31 MINUTE)")->execute([$request]);
        $this->db->prepare("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_mail_cron_last', ?, 'no')")->execute([(string) (time() - 7300)]);

        $health = $this->health();

        self::assertSame('recommended', $health['queue']['status']);
        self::assertStringContainsString('1 email sono ferme', $health['queue']['text']);
        self::assertStringContainsString('da 2 ore', $health['mail_cron']['text']);
    }

    public function testRunningTheQueueRecordsTheTimeOfTheCron(): void
    {
        $this->wp('lavolta', 'mail:send');

        self::assertEqualsWithDelta(time(), (int) $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'lavolta_mail_cron_last'"), 60);
        self::assertSame('good', $this->health()['mail_cron']['status']);
    }

    public function testOverlappingBookingsAreCriticalAndNameNobody(): void
    {
        $apartment = (int) $this->scalar("SELECT id FROM {{apartments}} WHERE slug = 'rosa'");
        $insert = $this->db->prepare("INSERT INTO {{bookings}} (apartment_id, origin, status, check_in, check_out, adults, guest_name, email) VALUES (?, 'phone', 'confirmed', ?, ?, 2, 'Ospite Segreto', 'segreto@example.com')");
        $insert->execute([$apartment, '2027-07-01', '2027-07-08']);
        $insert->execute([$apartment, '2027-07-05', '2027-07-10']);

        $result = $this->health()['consistency'];

        self::assertSame('critical', $result['status']);
        self::assertStringContainsString('sovrapposte', $result['text']);
        self::assertStringNotContainsString('Segreto', $result['text']);
        self::assertStringNotContainsString('segreto@', $result['text']);
    }

    public function testTheScreenOfSiteHealthShowsTheGroup(): void
    {
        $response = $this->loggedInClient()->get('/wp-admin/site-health.php');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('site-health', $response->body);
    }
}
