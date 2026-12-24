<?php

namespace Tests\Feature;

use App\Models\Inquiry;
use App\Models\OnboardingFormConfig;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityCacheIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_route_requires_auth_and_every_public_api_write_is_throttled(): void
    {
        $adminCount = 0;
        $writeCount = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();

            if ($uri === 'admin' || str_starts_with($uri, 'admin/')) {
                $adminCount++;
                $this->assertContains('auth', $middleware, $uri);
            }

            if (str_starts_with($uri, 'api/') && in_array('POST', $route->methods(), true)) {
                $writeCount++;
                $this->assertNotEmpty(array_filter(
                    $middleware,
                    fn (string $name): bool => str_starts_with($name, 'throttle:')
                ), $uri);
            }
        }

        $this->assertGreaterThan(0, $adminCount);
        $this->assertGreaterThan(0, $writeCount);
    }

    public function test_public_request_cannot_spoof_its_ip_or_host_with_forwarded_headers(): void
    {
        config([
            'trustedproxy.proxies' => '10.0.0.1',
            'inquiries.notifications.enabled' => false,
            'inquiries.captcha.enabled' => false,
            'mail_outbox.enabled' => false,
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->withHeaders([
                'X-Forwarded-For' => '198.51.100.99',
                'X-Forwarded-Host' => 'evil.example',
                'CF-Connecting-IP' => '198.51.100.98',
            ])
            ->postJson('/api/inquiries', $this->inquiryPayload())
            ->assertCreated();

        $this->assertSame('203.0.113.20', Inquiry::query()->firstOrFail()->ip);
    }

    public function test_configured_proxy_can_supply_client_ip_but_cannot_replace_host(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.1']);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->withHeaders([
                'X-Forwarded-For' => '198.51.100.44',
                'X-Forwarded-Host' => 'evil.example',
            ])
            ->get('/login');

        $response->assertOk();
        $this->assertSame('198.51.100.44', request()->ip());
        $this->assertNotSame('evil.example', request()->getHost());
    }

    public function test_disabled_admin_session_is_revoked_and_logout_requires_post(): void
    {
        $user = User::factory()->create(['status' => true]);
        $this->actingAs($user)->get('/admin')->assertOk();

        $user->update(['status' => false]);
        $this->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/logout')->assertStatus(405);

        $this->actingAs(User::factory()->create(['status' => true]))
            ->post('/logout')
            ->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_horizon_requires_admin_authentication_and_root_permission_even_locally(): void
    {
        $this->get('/horizon/api/stats')->assertRedirect('/login');

        $user = User::factory()->create(['status' => true, 'is_root' => false]);
        $this->actingAs($user)->get('/horizon/api/stats')->assertForbidden();
    }

    public function test_onboarding_config_cache_is_invalidated_when_active_config_changes(): void
    {
        config([
            'frontend.cache.enabled' => true,
            'frontend.cache.store' => 'array',
            'frontend.cache.prefix' => 'onboarding_test',
        ]);
        SiteSetting::put('onboarding_enabled', '1');
        $form = OnboardingFormConfig::create([
            'name' => 'Application',
            'form_config' => ['title' => 'First title', 'steps' => []],
            'is_active' => true,
        ]);

        $this->getJson('/api/onboarding/config')->assertOk()->assertJsonPath('data.title', 'First title');
        $this->getJson('/api/onboarding/config')->assertOk()->assertJsonPath('data.title', 'First title');

        $form->update(['form_config' => ['title' => 'Updated title', 'steps' => []]]);
        $this->getJson('/api/onboarding/config')->assertOk()->assertJsonPath('data.title', 'Updated title');
    }

    public function test_multi_panel_settings_save_invalidates_public_cache_once(): void
    {
        config([
            'frontend.cache.enabled' => true,
            'frontend.cache.store' => 'array',
            'frontend.revalidation.url' => 'https://frontend.test/api/revalidate',
            'frontend.revalidation.secret' => 'test-secret',
        ]);
        Http::fake(['https://frontend.test/api/revalidate' => Http::response(['revalidated' => true])]);

        SiteSetting::bulkPutGroups([
            'general' => ['site_name' => 'Bridgeway'],
            'contact' => ['contact_email' => 'hello@example.com'],
        ]);

        $this->assertSame('Bridgeway', SiteSetting::get('site_name'));
        $this->assertSame('hello@example.com', SiteSetting::get('contact_email'));
        Http::assertSentCount(1);
    }

    private function inquiryPayload(): array
    {
        return [
            'name' => 'Jane Client',
            'email' => 'jane@example.com',
            'type_of_service_required' => 'Web development',
            'message' => 'Please contact me about a new website project.',
        ];
    }
}
