<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Lupa password nasabah: tautan lewat email, sekali pakai, jawaban sama untuk email yang tidak terdaftar. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function nasabah(array $x = []): User
    {
        return User::create($x + ['name' => 'Rina', 'email' => 'rina@mail.test', 'phone' => '081200000002',
            'password' => Hash::make('PasswordLama1'), 'role' => User::ROLE_USER, 'status' => User::STATUS_ACTIVE, 'email_verified_at' => now()]);
    }

    private function token(): string
    {
        $url = '';
        Mail::assertSent(NotificationMail::class, function ($m) use (&$url) { $url = $m->cta['url'] ?? ''; return str_contains($m->subjectLine, 'Password Baru'); });
        $this->assertStringContainsString('/lupa-sandi?token=', $url);

        return explode('token=', $url)[1];
    }

    public function test_member_can_reset_password_once(): void
    {
        Mail::fake();
        $this->nasabah();
        $this->postJson('/api/auth/forgot-password', ['email' => 'rina@mail.test'])->assertOk();
        $token = $this->token();

        $this->postJson('/api/auth/reset-password', ['token' => $token, 'password' => 'PasswordBaru1'])->assertOk();
        $this->postJson('/api/auth/login-email', ['email' => 'rina@mail.test', 'password' => 'PasswordLama1'])->assertUnauthorized();
        $this->postJson('/api/auth/login-email', ['email' => 'rina@mail.test', 'password' => 'PasswordBaru1'])->assertOk();
        $this->postJson('/api/auth/reset-password', ['token' => $token, 'password' => 'PasswordLain1'])->assertStatus(400);
    }

    public function test_unknown_and_staff_emails_get_the_same_answer_without_mail(): void
    {
        Mail::fake();
        $this->nasabah(['email' => 'ops@mail.test', 'role' => User::ROLE_ADMIN_OPS]);
        $a = $this->postJson('/api/auth/forgot-password', ['email' => 'tidak.ada@mail.test'])->assertOk()->json('message');
        $b = $this->postJson('/api/auth/forgot-password', ['email' => 'ops@mail.test'])->assertOk()->json('message');
        $this->assertSame($a, $b);
        Mail::assertNothingSent();
    }
}
