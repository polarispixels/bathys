<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_is_displayed()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('canManagePasskeys', true)
                ->where('passkeys', []),
            );
    }

    public function test_security_page_requires_confirmation()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('security.edit'))
            ->assertRedirect(route('password.confirm'));
    }

    public function test_deleting_a_passkey_ends_other_sessions_and_changes_the_remember_token()
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $passkeyId = DB::table('passkeys')->insertGetId([
            'user_id' => $user->id, 'name' => 'Old phone', 'credential_id' => 'abc',
            'credential' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table(config('session.table'))->insert([
            'id' => 'lost-device', 'user_id' => $user->id, 'ip_address' => '203.0.113.9',
            'user_agent' => 'lost', 'payload' => '', 'last_activity' => time(),
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/user/passkeys/'.$passkeyId)
            ->assertRedirect();

        $this->assertDatabaseMissing('passkeys', ['id' => $passkeyId]);
        $this->assertDatabaseMissing(config('session.table'), ['id' => 'lost-device']);
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
    }
}
