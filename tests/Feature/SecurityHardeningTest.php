<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Dashboard\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $slug = 'user', string $name = 'someone'): User
    {
        $role = Role::firstOrCreate(['slug' => $slug], ['name' => $slug]);

        return User::factory()->create(['username' => $name, 'role_id' => $role->id, 'is_active' => true]);
    }

    public function test_saved_secrets_are_not_returned_and_blank_keeps_them(): void
    {
        Setting::set('resend_api_key', Crypt::encryptString('secret-value'));
        $settings = app(SettingsService::class);

        $this->assertSame('', $settings->all()['resend_api_key']);
        $this->assertTrue($settings->all()['resend_api_key_set']);

        $settings->saveMail(['mail_driver' => 'resend', 'mail_from_address' => 'a@example.com', 'mail_from_name' => 'A', 'resend_api_key' => null]);

        $this->assertSame('secret-value', $settings->get('resend_api_key'));
    }

    public function test_mail_failure_on_test_email_is_not_a_500(): void
    {
        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('API key is invalid'));

        $this->actingAs($this->user('superadmin'))
            ->post('/dashboard/settings/test-email', ['test_email' => 'a@example.com'])
            ->assertSessionHasErrors('test_email');
    }

    public function test_deactivated_user_is_logged_out_of_web_routes(): void
    {
        $user = $this->user();
        $user->update(['is_active' => false]);

        $this->actingAs($user)->get('/account')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_password_change_ends_the_users_sessions(): void
    {
        $admin = $this->user('superadmin', 'boss');
        $user = $this->user();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)->patch("/dashboard/users/{$user->id}/password", [
            'new_password' => 'another-password', 'new_password_confirmation' => 'another-password',
        ])->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => 'abc']);
    }

    public function test_other_sites_cannot_force_a_logout(): void
    {
        $this->actingAs($this->user())
            ->get('/logout', ['Sec-Fetch-Site' => 'cross-site'])
            ->assertForbidden();
        $this->assertAuthenticated();
    }
}
