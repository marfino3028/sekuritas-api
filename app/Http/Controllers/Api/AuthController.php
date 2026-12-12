<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\RegistrationMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * AuthController — Autentikasi via Phone + OTP + PIN (flow seperti Makmur.id)
 *
 * Flow registrasi:
 * 1. POST /auth/send-otp   → masukkan nomor HP, dapatkan OTP
 * 2. POST /auth/verify-otp → verifikasi OTP (validasi saja, belum login)
 * 3. POST /auth/register   → phone + otp + pin → buat akun, dapat token
 *
 * Flow login:
 * 1. POST /auth/send-otp   → masukkan nomor HP, dapatkan OTP
 * 2. POST /auth/login      → phone + pin → dapat token
 */
class AuthController extends Controller
{
    /**
     * Kirim OTP ke nomor HP.
     * Di demo: OTP dikembalikan langsung dalam response.
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string|min:9|max:15',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor HP tidak valid',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $phone = $this->normalizePhone($request->phone);

        // DEMO: OTP selalu 123456 agar mudah ditest
        // Di production: ganti dengan mt_rand dan kirim via SMS
        $otp = '123456';

        // Simpan di cache selama 10 menit (key by phone)
        Cache::put("otp_phone_{$phone}", $otp, now()->addMinutes(10));

        // Di production: kirim via SMS gateway
        // SmsService::send($phone, "Kode OTP Sekuritas: {$otp}");

        return response()->json([
            'success' => true,
            'message' => 'Kode OTP telah dikirim.',
            'data'    => [
                'phone'    => $phone,
                // DEMO ONLY: hapus di production
                'otp_demo' => $otp,
            ],
        ]);
    }

    /**
     * Verifikasi OTP (hanya validasi, belum membuat akun/login).
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string',
            'otp'   => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $phone = $this->normalizePhone($request->phone);
        $cachedOtp = Cache::get("otp_phone_{$phone}");

        if (!$cachedOtp) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP sudah expired. Minta kode baru.',
            ], 400);
        }

        if ($cachedOtp !== $request->otp) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP salah.',
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP berhasil diverifikasi.',
        ]);
    }

    /**
     * Registrasi akun baru via phone + OTP + PIN.
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string|min:9|max:15',
            'otp'   => 'required|string|size:6',
            'pin'   => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $phone = $this->normalizePhone($request->phone);

        // Cek apakah nomor sudah terdaftar dan aktif
        $existingUser = User::where('phone', $phone)->first();
        if ($existingUser && $existingUser->status === User::STATUS_ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor HP sudah terdaftar. Silakan login.',
            ], 409);
        }

        // Verifikasi OTP
        $cachedOtp = Cache::get("otp_phone_{$phone}");
        if (!$cachedOtp || $cachedOtp !== $request->otp) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP tidak valid atau sudah expired.',
            ], 400);
        }

        // Buat atau update user
        $user = User::updateOrCreate(
            ['phone' => $phone],
            [
                'password'           => Hash::make($request->pin),
                'role'               => User::ROLE_USER,
                'status'             => User::STATUS_ACTIVE,
                'phone_verified_at'  => Carbon::now(),
            ]
        );

        // Hapus OTP dari cache
        Cache::forget("otp_phone_{$phone}");

        // Generate JWT token
        $token = JWTAuth::fromUser($user);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dibuat!',
            'data'    => [
                'token' => $token,
                'user'  => $this->formatUser($user),
            ],
        ], 201);
    }

    /**
     * Registrasi via WEB (User ID + email + password), flow seperti CGS:
     * daftar → kirim email link aktivasi → aktivasi → login.
     *
     * POST /auth/register-email
     * body: { name?, email, password }
     */
    public function registerEmail(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $validator = Validator::make($request->all(), [
            'name'     => 'nullable|string|max:120',
            'email'    => 'required|email|max:190',
            'password' => 'required|string|min:8',
        ], [
            'email.email'      => 'Format email tidak valid.',
            'password.min'     => 'Password minimal 8 karakter.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false, 'message' => 'Validasi gagal', 'errors' => $validator->errors(),
            ], 422);
        }

        $existing = User::whereRaw('lower(email) = ?', [$request->email])->first();
        if ($existing && $existing->status === User::STATUS_ACTIVE) {
            return response()->json([
                'success' => false, 'message' => 'Email sudah terdaftar. Silakan login.',
            ], 409);
        }

        // Server demo tanpa SMTP (MAIL_MAILER=log): email aktivasi tidak pernah sampai ke pendaftar,
        // jadi akun langsung aktif. Bisa dipaksa lewat REGISTER_AUTO_ACTIVATE=true/false.
        // Nilai kosong (docker compose meneruskan "") dianggap tidak diatur.
        $flag = env('REGISTER_AUTO_ACTIVATE');
        $autoActivate = ($flag === null || $flag === '')
            ? config('mail.default') === 'log'
            : filter_var($flag, FILTER_VALIDATE_BOOLEAN);

        $token = Str::random(64);

        $user = User::updateOrCreate(
            ['email' => $request->email],
            [
                'name'             => $request->name ?? explode('@', $request->email)[0],
                'password'         => Hash::make($request->password),
                'role'             => User::ROLE_USER,
                'status'           => $autoActivate ? User::STATUS_ACTIVE : User::STATUS_PENDING,
                'activation_token' => $autoActivate ? null : $token,
                'email_verified_at' => $autoActivate ? Carbon::now() : null,
                'activated_at'     => $autoActivate ? Carbon::now() : null,
            ]
        );

        if ($autoActivate) {
            \App\Support\Notify::welcome($user);

            return response()->json([
                'success' => true,
                'message' => 'Registrasi berhasil. Akun Anda sudah aktif, silakan login.',
                'data'    => ['email' => $user->email, 'auto_activated' => true],
            ], 201);
        }

        // Kirim email aktivasi (gagal email tidak menggagalkan registrasi)
        $activationUrl = rtrim(config('app.frontend_url', env('FRONTEND_URL', config('app.url'))), '/')
            . '/aktivasi?token=' . $token;
        try {
            Mail::to($user->email)->send(new RegistrationMail($user->email, $activationUrl, $user->name));
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim email aktivasi: ' . $e->getMessage(), ['email' => $user->email]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil. Silakan cek email untuk link aktivasi.',
            'data'    => ['email' => $user->email],
        ], 201);
    }

    /**
     * Aktivasi akun via token dari email.
     * POST /auth/activate  body: { token }
     */
    public function activate(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['token' => 'required|string']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Token wajib diisi.'], 422);
        }

        $user = User::where('activation_token', $request->token)->first();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Token aktivasi tidak valid atau sudah digunakan.'], 400);
        }

        $user->update([
            'status'            => User::STATUS_ACTIVE,
            'email_verified_at' => Carbon::now(),
            'activated_at'      => Carbon::now(),
            'activation_token'  => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil diaktivasi. Silakan login.',
        ]);
    }

    /**
     * Login via phone + PIN.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string',
            'pin'   => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $phone = $this->normalizePhone($request->phone);

        $user = User::where('phone', $phone)->first();

        if (!$user || !Hash::check($request->pin, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor HP atau PIN salah.',
            ], 401);
        }

        if ($user->status === User::STATUS_SUSPENDED) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda telah disuspend. Hubungi customer service.',
            ], 403);
        }

        $token = JWTAuth::fromUser($user);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil!',
            'data'    => [
                'token' => $token,
                'user'  => $this->formatUser($user),
            ],
        ]);
    }

    /**
     * Profil user yang sedang login.
     */
    public function me(): JsonResponse
    {
        $user = JWTAuth::user()->load(['kyc', 'riskProfile', 'sidData']);

        return response()->json([
            'success' => true,
            'data'    => $this->formatUser($user, true),
        ]);
    }

    /**
     * Logout — invalidate JWT token.
     */
    public function logout(): JsonResponse
    {
        try {
            JWTAuth::invalidate(JWTAuth::getToken());
        } catch (\Exception $e) {
            // Token sudah expired/invalid
        }

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * Normalisasi nomor HP ke format 628xxx.
     */
    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        } elseif (!str_starts_with($phone, '62')) {
            $phone = '62' . $phone;
        }
        return $phone;
    }

    /**
     * Format data user untuk response API.
     */
    /**
     * Login via email + password (flow WEB, setelah aktivasi).
     * POST /auth/login-email  body: { email, password }
     */
    public function loginEmail(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false, 'message' => 'Validasi gagal', 'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::whereRaw('lower(email) = ?', [$request->email])->first();
        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json(['success' => false, 'message' => 'Email atau password salah.'], 401);
        }

        if ($user->status === User::STATUS_SUSPENDED) {
            return response()->json(['success' => false, 'message' => 'Akun Anda disuspend. Hubungi CS.'], 403);
        }

        // Belum aktivasi (klik link email) → tolak
        if ($user->status === User::STATUS_PENDING && ! $user->email_verified_at) {
            return response()->json([
                'success' => false,
                'message' => 'Akun belum diaktivasi. Silakan cek email aktivasi Anda.',
                'need_activation' => true,
            ], 403);
        }

        $token = JWTAuth::fromUser($user);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil!',
            'data'    => ['token' => $token, 'user' => $this->formatUser($user)],
        ]);
    }

    /**
     * Lupa password (web): kirim tautan atur ulang ke email.
     * POST /auth/forgot-password  body: { email }
     *
     * Jawaban selalu sama, terdaftar atau tidak, supaya daftar email nasabah tidak bisa ditebak.
     * Token disimpan sebagai hash di cache selama 60 menit dan hanya bisa dipakai sekali.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $validator = Validator::make($request->all(), ['email' => 'required|email'], ['email.email' => 'Format email tidak valid.']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $user = User::whereRaw('lower(email) = ?', [$request->email])->first();
        if ($user && $user->role === User::ROLE_USER && $user->status !== User::STATUS_SUSPENDED) {
            $token = Str::random(64);
            Cache::put(self::resetKey($token), $user->id, now()->addMinutes(60));
            // Dikirim setelah jawaban terkirim, supaya lama jawaban tidak membocorkan email mana yang terdaftar
            dispatch(fn () => \App\Support\Notify::passwordReset($user, $token))->afterResponse();
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika email itu terdaftar, tautan untuk membuat password baru sudah kami kirim. Tautannya berlaku 60 menit.',
        ]);
    }

    /**
     * Simpan password baru memakai token dari email.
     * POST /auth/reset-password  body: { token, password }
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token'    => 'required|string',
            'password' => 'required|string|min:8',
        ], ['password.min' => 'Password minimal 8 karakter.']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        // pull: token langsung hangus, tidak bisa dipakai dua kali
        $userId = Cache::pull(self::resetKey($request->token));
        $user   = $userId ? User::find($userId) : null;
        if (! $user || $user->status === User::STATUS_SUSPENDED) {
            return response()->json(['success' => false, 'message' => 'Tautan tidak berlaku atau sudah dipakai. Minta tautan baru.'], 400);
        }

        $user->update(['password' => Hash::make($request->password)]);
        // Akun yang belum diaktivasi ikut aktif: membuka tautan ini membuktikan kepemilikan email
        if ($user->status === User::STATUS_PENDING) {
            $user->update(['status' => User::STATUS_ACTIVE, 'email_verified_at' => Carbon::now(), 'activated_at' => Carbon::now(), 'activation_token' => null]);
        }

        return response()->json(['success' => true, 'message' => 'Password baru tersimpan. Silakan masuk.']);
    }

    private static function resetKey(string $token): string
    {
        return 'reset_password_' . hash('sha256', $token);
    }

    private function formatUser(User $user, bool $withDetails = false): array
    {
        $data = [
            'id'                  => $user->id,
            'name'                => $user->name,
            'phone'               => $user->phone,
            'email'               => $user->email,
            'role'                => $user->role,
            'status'              => $user->status,
            'sid_status'          => $user->sid_status,
            'sid_number'          => $user->sid_number,
            'ifua_number'         => $user->ifua_number,
            'risk_profile_result' => $user->risk_profile_result,
            'kyc_status'          => $user->kyc?->status ?? null,
            'can_transact'        => $user->canTransact(),
            'created_at'          => $user->created_at,
        ];

        if ($withDetails) {
            $data['kyc']          = $user->kyc;
            $data['risk_profile'] = $user->riskProfile;
        }

        return $data;
    }
}
