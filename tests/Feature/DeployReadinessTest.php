<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Services\AttendanceSpreadsheet;
use App\Services\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Review 7, security batch G: what the app must get right once it is served behind a TLS proxy
 * (mini-hris-notes/code-reviews/review7-security.md B1 and M2).
 */
class DeployReadinessTest extends TestCase
{
    use RefreshDatabase;

    /** A request as Railway or nginx would forward it: plain http to PHP, https to the visitor. */
    private function behindProxy(string $url = 'http://demo.example.com/login')
    {
        return app()->handle(Request::create($url, server: [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
            'HTTP_X_FORWARDED_HOST' => 'demo.example.com',
        ]));
    }

    public function test_behind_a_tls_proxy_the_pages_build_https_urls(): void
    {
        $html = $this->behindProxy()->getContent();

        // Asset, form and Livewire URLs: on an https page the browser blocks anything http
        // (unstyled page, dead buttons). Not asserted on /build/: a running `npm run dev` serves
        // the assets from the Vite dev server instead.
        $this->assertStringContainsString('action="https://demo.example.com/login"', $html);
        $this->assertStringContainsString('data-update-uri="https://demo.example.com/livewire/update"', $html);
        $this->assertStringNotContainsString('action="http://demo.example.com', $html);
    }

    public function test_behind_a_tls_proxy_the_visitor_ip_is_not_the_proxy(): void
    {
        $this->behindProxy();

        // The login limiter is keyed by email|ip: on the proxy's IP, five wrong passwords would
        // lock the demo login for everybody.
        $this->assertSame('203.0.113.9', request()->ip());
    }

    public function test_every_page_carries_the_security_headers(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->assertHeaderMissing('Strict-Transport-Security');   // plain http: pointless, and it would pin .test
    }

    public function test_hsts_is_sent_once_the_request_really_is_https(): void
    {
        $this->assertSame('max-age=31536000; includeSubDomains',
            $this->behindProxy()->headers->get('Strict-Transport-Security'));
    }

    /** On a VPS only the local nginx should be trusted, so the list must really be read. */
    public function test_the_trusted_proxy_list_can_be_narrowed(): void
    {
        config(['hris.trusted_proxies' => '127.0.0.1']);

        $html = $this->behindProxy()->getContent();   // the request comes from 10.0.0.1

        // Scoped to the URLs the app itself builds: Laravel's Vite helper keeps a static cache
        // of the asset tags, so in one test process they can still carry the other test's scheme.
        $this->assertStringContainsString('action="http://demo.example.com/login"', $html);
        $this->assertStringContainsString('data-update-uri="http://demo.example.com/livewire/update"', $html);
        $this->assertStringNotContainsString('action="https://demo.example.com', $html);
    }

    /** A 5 MB .xlsx can hold millions of cells; reading them all is a free way to kill the server. */
    public function test_an_upload_with_too_many_rows_is_refused_before_it_is_read(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rows').'.csv';
        $csv = "Employee number,Date,Clock in\n";
        for ($i = 0; $i < SpreadsheetReader::MAX_ROWS + 10; $i++) {
            $csv .= "EMP-0001,2026-11-02,08:00\n";
        }
        file_put_contents($path, $csv);

        try {
            $result = app(AttendanceSpreadsheet::class)->analyze($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame([['row' => 1, 'message' => 'The file has more than 50.000 rows. Split it, for example one month at a time.']], $result['errors']);
        $this->assertSame([], $result['rows']);
    }

    /** The whole problem list travels in the Livewire snapshot, so it is cut off with a count. */
    public function test_only_the_first_problems_of_a_bad_file_are_kept(): void
    {
        Employee::factory()->create(['employee_number' => 'EMP-0001', 'join_date' => '2020-01-01']);
        $path = tempnam(sys_get_temp_dir(), 'bad').'.csv';
        $csv = "Employee number,Date,Clock in\n";
        for ($i = 0; $i < AttendanceSpreadsheet::MAX_ERRORS + 25; $i++) {
            $csv .= "EMP-9999,2026-11-02,08:00\n";   // nobody has that number
        }
        file_put_contents($path, $csv);

        try {
            $result = app(AttendanceSpreadsheet::class)->analyze($path);
        } finally {
            @unlink($path);
        }

        $this->assertCount(AttendanceSpreadsheet::MAX_ERRORS + 1, $result['errors']);
        $this->assertSame('and 25 more problems: fix these first, then upload the file again.', end($result['errors'])['message']);
    }

    /**
     * The container and the Render blueprint are part of the app: an edit that turns the debug
     * screen on, or drops the database or the proxy setting, would ship a broken or leaky demo.
     */
    public function test_the_deploy_files_say_what_production_needs(): void
    {
        $blueprint = file_get_contents(base_path('render.yaml'));

        foreach ([
            'APP_ENV' => 'production',
            'APP_DEBUG' => '"false"',
            'DB_CONNECTION' => 'pgsql',
            'SESSION_SECURE_COOKIE' => '"true"',
            'LOG_LEVEL' => 'warning',
        ] as $key => $value) {
            $this->assertMatchesRegularExpression("/key: {$key}\s+value: ".preg_quote($value, '/').'/', $blueprint, "render.yaml: {$key}");
        }

        $this->assertStringContainsString('property: connectionString', $blueprint);   // DB_URL
        $this->assertStringContainsString('HRIS_TRUSTED_PROXIES', $blueprint);         // https behind the proxy
        $this->assertStringContainsString('healthCheckPath: /up', $blueprint);

        // The demo seeds itself on the first boot, so faker has to be a real dependency and not
        // a dev one: `composer install --no-dev` runs in the image.
        $composer = json_decode(file_get_contents(base_path('composer.json')), true);
        $this->assertArrayHasKey('fakerphp/faker', $composer['require']);

        $entrypoint = file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertStringContainsString('migrate --force', $entrypoint);
        $this->assertStringContainsString('schedule:work', $entrypoint);   // no cron on a free plan
    }
}
