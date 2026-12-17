<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Exercises the real Filament login form, so a broken credential path fails here
 * rather than as a confusing "invalid password" in the browser.
 */
class AdminLoginTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_login_screen_is_reachable(): void
    {
        $this->get('/admin/login')->assertSuccessful();
    }

    public function test_valid_credentials_authenticate_the_user(): void
    {
        $user = User::factory()->create([
            'email' => 'panel-tester@example.test',
            'password' => 'password',
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'panel-tester@example.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_an_incorrect_password_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'panel-tester@example.test',
            'password' => 'password',
        ]);

        // Filament surfaces bad credentials as a failure notification rather
        // than a form error, so the assertion is that nothing is authenticated.
        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'panel-tester@example.test',
                'password' => 'not-the-password',
            ])
            ->call('authenticate')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_an_unknown_email_is_rejected(): void
    {
        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'nobody@example.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_passwords_are_stored_hashed(): void
    {
        User::factory()->create([
            'email' => 'panel-tester@example.test',
            'password' => 'password',
        ]);

        $stored = User::query()->where('email', 'panel-tester@example.test')->value('password');

        $this->assertNotSame('password', $stored);
        $this->assertTrue(password_verify('password', $stored));
    }
}
