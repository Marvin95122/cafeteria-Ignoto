<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk()
            ->assertViewIs('profile.edit')
            ->assertSee(route('profile.update.admin'))
            ->assertSee(route('verification.notice'));
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('profile.update.admin'), [
                'name' => 'Test User',
                'email' => 'perfil@example.test',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('dashboard');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('perfil@example.test', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $verifiedAt = $user->email_verified_at;

        $response = $this
            ->actingAs($user)
            ->post(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('dashboard');

        $this->assertEquals($verifiedAt, $user->refresh()->email_verified_at);
    }

    public function test_current_profile_route_does_not_allow_self_deletion(): void
    {
        $password = Str::random(32);
        $user = User::factory()->create(['password' => $password]);

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.edit'), [
                'password' => $password,
            ]);

        $response->assertStatus(405);
        $this->assertAuthenticatedAs($user);
        $this->assertModelExists($user);
    }

    public function test_legacy_self_deletion_route_is_absent(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => Str::random(32),
            ]);

        $response->assertNotFound();
        $this->assertAuthenticatedAs($user);
        $this->assertModelExists($user);
    }
}
