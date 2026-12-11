<?php

namespace Tests\Feature;

use App\Mail\ContactFormSubmission;
use App\Models\Contact;
use App\Support\LeadSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Lead source tracking: https://aibrainl.ink/?s=<src> is remembered for 30 days and stored
 * on the lead, and the notification email says where the lead came from.
 */
class LeadSourceTest extends TestCase
{
    use RefreshDatabase;

    private function lead(): array
    {
        return [
            'name' => 'Ana Pop',
            'email' => 'ana@example.com',
            'company' => 'Pop SRL',
            'message' => 'We need invoice automation.',
        ];
    }

    /** The cookie value a landing response set (decrypted), or null. */
    private function sourceCookie(TestResponse $response): ?string
    {
        return $response->getCookie(LeadSource::COOKIE)?->getValue();
    }

    private function submitWith(?string $cookie): TestResponse
    {
        $request = $cookie === null ? $this : $this->withCookie(LeadSource::COOKIE, $cookie);

        return $request->post('/contact', $this->lead());
    }

    private function assertEmailSays(string ...$texts): void
    {
        Mail::assertSent(ContactFormSubmission::class, function (ContactFormSubmission $mail) use ($texts) {
            foreach ($texts as $text) {
                $mail->assertSeeInHtml($text, false);
            }

            return true;
        });
    }

    public function test_tagged_landing_is_stored_on_the_lead_and_shown_in_the_email(): void
    {
        Mail::fake();

        $landing = $this->withHeader('referer', 'https://www.google.com/maps')->get('/portfolio?s=gbp');
        $landing->assertOk();
        $cookie = $this->sourceCookie($landing);
        $this->assertNotNull($cookie, 'landing with ?s= must set the lead source cookie');

        $this->submitWith($cookie)->assertRedirect(route('welcome'));

        $contact = Contact::sole();
        $this->assertSame('gbp', $contact->source_first);
        $this->assertSame('gbp', $contact->source_last);
        $this->assertSame('/portfolio', $contact->landing_path);
        $this->assertSame('www.google.com', $contact->referrer_host);

        $this->assertEmailSays('Source:', '<div class="value">gbp</div>', 'www.google.com', '/portfolio');
    }

    public function test_cookie_lasts_thirty_days(): void
    {
        $cookie = $this->get('/?s=clutch')->getCookie(LeadSource::COOKIE);

        $this->assertNotNull($cookie);
        $days = ($cookie->getExpiresTime() - time()) / 86400;
        $this->assertEqualsWithDelta(30, $days, 0.01);
    }

    public function test_first_touch_wins_and_latest_is_kept(): void
    {
        Mail::fake();

        $first = $this->sourceCookie($this->get('/?s=gbp'));
        $second = $this->sourceCookie($this->withCookie(LeadSource::COOKIE, $first)->get('/?s=li'));

        $this->submitWith($second);

        $contact = Contact::sole();
        $this->assertSame('gbp', $contact->source_first);
        $this->assertSame('li', $contact->source_last);
        $this->assertSame('/', $contact->landing_path);
        $this->assertEmailSays('gbp (latest: li)');
    }

    public function test_utm_source_is_a_fallback(): void
    {
        Mail::fake();

        $this->submitWith($this->sourceCookie($this->get('/?utm_source=Newsletter')));

        $this->assertSame('newsletter', Contact::sole()->source_first);
    }

    public function test_lead_without_source_is_direct(): void
    {
        Mail::fake();

        $landing = $this->get('/');
        $this->assertNull($this->sourceCookie($landing), 'untagged visit with no referrer sets no cookie');

        $this->submitWith(null)->assertRedirect(route('welcome'));

        $contact = Contact::sole();
        $this->assertNull($contact->source_first);
        $this->assertNull($contact->source_last);
        $this->assertNull($contact->referrer_host);
        $this->assertEmailSays('Source:', '<div class="value">direct</div>');
    }

    public function test_untagged_visit_from_another_site_records_the_referrer_only(): void
    {
        Mail::fake();

        $cookie = $this->sourceCookie(
            $this->withHeader('referer', 'https://news.ycombinator.com/item?id=1')->get('/solutions/customer-service')
        );
        $this->submitWith($cookie);

        $contact = Contact::sole();
        $this->assertNull($contact->source_first);
        $this->assertSame('news.ycombinator.com', $contact->referrer_host);
        $this->assertSame('/solutions/customer-service', $contact->landing_path);
        $this->assertEmailSays('<div class="value">direct</div>', 'news.ycombinator.com');
    }

    public function test_own_site_referrer_is_ignored(): void
    {
        $response = $this->withHeader('referer', url('/portfolio'))->get('/');

        $this->assertNull($this->sourceCookie($response));
    }

    public function test_malicious_source_is_sanitized(): void
    {
        Mail::fake();

        $evil = '<script>alert(1)</script>GBP'.str_repeat('x', 100);
        $this->submitWith($this->sourceCookie($this->get('/?s='.urlencode($evil))));

        $source = Contact::sole()->source_first;
        $this->assertSame(40, strlen($source));
        $this->assertSame(substr('scriptalert1scriptgbp'.str_repeat('x', 100), 0, 40), $source);
        Mail::assertSent(ContactFormSubmission::class, function (ContactFormSubmission $mail) {
            $mail->assertDontSeeInHtml('<script>', false);

            return true;
        });
    }

    public function test_source_with_nothing_valid_left_is_ignored(): void
    {
        $this->assertNull($this->sourceCookie($this->get('/?s='.urlencode('<>!@#'))));
    }

    public function test_sanitize_rules(): void
    {
        $this->assertSame('gbp', LeadSource::sanitize('GBP'));
        $this->assertSame('my_src-2', LeadSource::sanitize(' my_src-2 '));
        $this->assertSame('dropusers--', LeadSource::sanitize("'; DROP users; --"));
        $this->assertNull(LeadSource::sanitize(''));
        $this->assertNull(LeadSource::sanitize(['gbp']));
        $this->assertNull(LeadSource::sanitize(null));
        $this->assertSame(40, strlen(LeadSource::sanitize(str_repeat('a', 99))));
    }
}
