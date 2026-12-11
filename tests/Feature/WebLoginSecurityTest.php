<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebLoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_must_be_text(): void
    {
        foreach ([['not-text'], 123, true] as $password) {
            $this->postJson('/login', ['email' => 'staff@example.test', 'password' => $password])
                ->assertUnprocessable()
                ->assertJsonPath('errors.password.0', 'Kata sandi harus berupa teks.');
        }
    }

    public function test_failures_for_one_account_are_limited_across_ips_and_expire(): void
    {
        config(['cache.default' => 'database']);
        $employee = User::factory()->create(['role' => User::ROLE_KARYAWAN, 'is_active' => true]);
        $owner = User::factory()->create(['role' => User::ROLE_PEMILIK, 'is_active' => true]);

        for ($i = 1; $i <= 5; $i++) {
            $this->attempt($employee->email, 'wrong-password', "192.0.2.$i")->assertSessionHasErrors('email');
        }

        $this->attempt($employee->email, 'password', '192.0.2.6')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
        $this->assertGuest();
        $this->attempt($owner->email, 'password', '192.0.2.7')->assertRedirect(route('pemilik.dashboard'));
        $this->post('/logout')->assertRedirect(route('login'));

        $this->travel(61)->seconds();
        $this->attempt($employee->email, 'password', '192.0.2.8')->assertRedirect(route('karyawan.dashboard'));
        $this->assertAuthenticatedAs($employee);
    }

    public function test_successful_login_clears_the_account_failure_counter(): void
    {
        $employee = User::factory()->create(['role' => User::ROLE_KARYAWAN, 'is_active' => true]);
        for ($i = 1; $i <= 4; $i++) {
            $this->attempt($employee->email, 'wrong-password', "192.0.2.$i")->assertSessionHasErrors('email');
        }

        $this->attempt($employee->email, 'password', '192.0.2.5')->assertRedirect(route('karyawan.dashboard'));
        $this->post('/logout')->assertRedirect(route('login'));
        $this->attempt($employee->email, 'wrong-password', '192.0.2.6')->assertSessionHasErrors('email');
        $this->attempt($employee->email, 'password', '192.0.2.7')->assertRedirect(route('karyawan.dashboard'));
    }

    public function test_ip_limit_still_applies_to_different_addresses(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->attempt("user$i@example.test", 'wrong-password', '192.0.2.1')->assertSessionHasErrors('email');
        }

        $this->attempt('other@example.test', 'wrong-password', '192.0.2.1')->assertTooManyRequests();
    }

    public function test_inactive_and_customer_accounts_do_not_receive_a_web_session(): void
    {
        $inactive = User::factory()->create(['role' => User::ROLE_KARYAWAN, 'is_active' => false]);
        $customer = User::factory()->create(['role' => User::ROLE_PENGGUNA, 'is_active' => true]);

        $this->attempt($inactive->email, 'password', '192.0.2.1')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->attempt($customer->email, 'password', '192.0.2.2')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_csp_enforces_by_default_and_supports_report_only(): void
    {
        $response = $this->get('/login')->assertOk()->assertHeaderMissing('Content-Security-Policy-Report-Only');
        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringNotContainsString('unsafe-inline', $policy);
        $this->assertDoesNotMatchRegularExpression('/<script\b(?![^>]*\bsrc=)|\sonclick=/i', $response->getContent());
        $response->assertSee('name="_token"', false);

        config(['app.login_csp_report_only' => true]);
        $this->get('/login')->assertHeader('Content-Security-Policy-Report-Only', $policy)
            ->assertHeaderMissing('Content-Security-Policy');
    }

    private function attempt(string $email, string $password, string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', compact('email', 'password'));
    }
}
