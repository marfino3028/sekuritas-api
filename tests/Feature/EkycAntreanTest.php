<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ekyc\EkycAntrean;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Antrean AI: jawaban 202 langsung, hasil/galat dibaca lewat /ekyc/status. */
class EkycAntreanTest extends TestCase
{
    use RefreshDatabase;

    private string $sesi;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ekyc.provider' => 'fastapi', 'ekyc.fastapi.base_url' => 'https://ai.example.test', 'ekyc.storage_disk' => 'public']);
        Storage::fake('public');
        Cache::put('ekyc_ai_hangat', true, 600);
        $this->withHeaders(['Authorization' => 'Bearer ' . JWTAuth::fromUser(User::factory()->create())]);
        $this->sesi = $this->postJson('/api/ekyc/session')->json('data.id');
    }

    private function kirim(string $langkah = 'ocr')
    {
        return $this->post("/api/ekyc/{$langkah}", [
            'session_id' => $this->sesi, 'async' => '1',
            'file'       => UploadedFile::fake()->createWithContent('a.jpg', str_repeat('K', 60 * 1024)),
        ], ['Accept' => 'application/json']);
    }

    public function test_ocr_dijawab_202_dan_hasilnya_terbaca_di_status(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'ok']), '*/ocr' => Http::response(['nik' => '3171051204900011', 'name' => 'CONTOH', 'confidence' => 100])]);

        $this->kirim()->assertStatus(202)->assertJsonPath('data.ai.ocr.status', 'antre');
        $this->getJson("/api/ekyc/status/{$this->sesi}")->assertOk()
            ->assertJsonPath('data.ai.ocr.status', 'selesai')
            ->assertJsonPath('data.document.nik', '3171051204900011');
    }

    public function test_ai_sibuk_dianggap_antre_bukan_galat(): void
    {
        $kali = 0;
        Http::fake(function ($r) use (&$kali) {
            if (str_ends_with($r->url(), '/health')) {
                if ($kali++ < 2) throw new ConnectionException('cURL error 28: Operation timed out after 4001 milliseconds');

                return Http::response(['status' => 'ok']);
            }

            return Http::response(['nik' => '3171051204900011', 'confidence' => 100]);
        });

        $this->kirim()->assertStatus(202);
        $this->getJson("/api/ekyc/status/{$this->sesi}")->assertJsonPath('data.ai.ocr.status', 'selesai');
        $this->assertGreaterThanOrEqual(3, $kali);
    }

    public function test_swafoto_tanpa_wajah_memberi_pesan_jelas(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'ok']), '*/liveness' => Http::response(['error' => 'face_not_found'], 422)]);

        $this->kirim('liveness')->assertStatus(202);
        $ai = $this->getJson("/api/ekyc/status/{$this->sesi}")->json('data.ai.liveness');
        $this->assertSame('gagal', $ai['status']);
        $this->assertSame('face_not_found', $ai['code']);
        $this->assertStringContainsString('Wajah tidak terdeteksi', $ai['message']);
    }

    public function test_jawaban_model_yang_bukan_nik_tidak_merusak_penyimpanan(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'ok']), '*/ocr' => Http::response([
            'nik' => 'The NIK is not visible in this image, it seems to be a shopping list', 'name' => ['a', 'b'], 'address' => str_repeat('x', 900), 'confidence' => 20,
        ])]);

        $this->kirim()->assertStatus(202);
        $r = $this->getJson("/api/ekyc/status/{$this->sesi}")->assertJsonPath('data.ai.ocr.status', 'selesai');
        $this->assertNull($r->json('data.document.nik'));
        $this->assertNull($r->json('data.document.name'));
    }

    public function test_foto_diganti_membatalkan_pekerjaan_lama(): void
    {
        $sesi = \App\Models\EkycSession::find($this->sesi);
        $lama = EkycAntrean::daftar($sesi, 'ocr');
        EkycAntrean::daftar($sesi, 'ocr');
        $jalan = false;
        EkycAntrean::jalankan($sesi, 'ocr', $lama, function () use (&$jalan) { $jalan = true; });
        $this->assertFalse($jalan);
        $this->assertSame('antre', EkycAntrean::baca($this->sesi)['ocr']['status']);
    }

    public function test_posisi_sesuai_urutan_datang_dan_pekerjaan_mati_dilewati(): void
    {
        $sesi = \App\Models\EkycSession::find($this->sesi);
        EkycAntrean::daftar($sesi, 'ocr');
        EkycAntrean::daftar($sesi, 'liveness');
        $this->assertSame(0, EkycAntrean::baca($this->sesi)['ocr']['posisi']);
        $this->assertSame(1, EkycAntrean::baca($this->sesi)['liveness']['posisi']);

        $this->travel(20)->seconds(); // proses pertama berhenti memberi kabar
        $this->assertSame(0, EkycAntrean::baca($this->sesi)['liveness']['posisi']);
    }

    public function test_email_tidak_peka_huruf_besar(): void
    {
        config(['mail.default' => 'log']);
        $this->postJson('/api/auth/register-email', ['email' => 'Uji.Besar@Mail.test', 'password' => 'Rahasia123'])->assertCreated();
        $this->postJson('/api/auth/login-email', ['email' => 'uji.besar@mail.test', 'password' => 'Rahasia123'])->assertOk();
        $this->postJson('/api/auth/login-email', ['email' => 'UJI.BESAR@mail.test', 'password' => 'Rahasia123'])->assertOk();
    }
}
