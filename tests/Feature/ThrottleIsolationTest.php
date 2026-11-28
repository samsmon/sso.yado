<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ThrottleIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_numeric_throttle_has_its_own_prefix(): void
    {
        $prefixes = [];

        foreach (Route::getRoutes() as $route) {
            // Vendor routes (Passport etc.) are outside our control.
            if (! str_starts_with($route->getActionName(), 'App') && ! str_starts_with($route->uri(), 'health')) {
                continue;
            }

            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^throttle:\d/', $middleware)) {
                    $this->assertCount(3, explode(',', $middleware), "{$route->uri()} shares a throttle bucket: {$middleware}");
                }
            }
        }
    }

    public function test_browsing_the_dashboard_does_not_use_up_the_test_email_limit(): void
    {
        Mail::fake();
        $role = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin']);
        $user = User::factory()->create(['is_active' => true, 'username' => 'boss', 'role_id' => $role->id, 'email_verified_at' => now()]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->get('/account')->assertOk();
        }

        $this->actingAs($user)
            ->post('/dashboard/settings/test-email', ['test_email' => 'someone@example.com'])
            ->assertRedirect();
    }
}
