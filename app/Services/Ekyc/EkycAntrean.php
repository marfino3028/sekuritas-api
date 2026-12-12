<?php

namespace App\Services\Ekyc;

use App\Models\EkycLog;
use App\Models\EkycSession;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * EkycAntrean: pekerjaan AI berjalan SETELAH jawaban HTTP terkirim, web memantau lewat GET /ekyc/status/{id}.
 *
 * Alasannya: layanan AI mengerjakan satu foto pada satu waktu dan dipakai bersama beberapa situs. Bila browser
 * menunggu di permintaan yang sama, orang kedua kena batas waktu 180 detik dan foto pertamanya ikut mengantre
 * percuma. Di sini yang menunggu hanya proses di server, dan keadaannya terlihat:
 *
 *   antre     : menunggu giliran (posisi > 0 = jumlah foto di depan dari situs ini; 0 = AI dipakai situs lain)
 *   memproses : AI sedang memeriksa foto ini
 *   selesai   : hasil ada di document/selfie
 *   gagal     : message + code siap ditampilkan
 */
class EkycAntrean
{
    /** Lama maksimal satu pekerjaan, termasuk menunggu giliran (detik). */
    public const BATAS = 900;

    private const DAFTAR = 'ekyc_antrean';

    /** Pekerjaan menunggu yang tidak memberi denyut selama ini dianggap mati dan dilewati (detik). */
    private const DENYUT = 15;

    private static function kunci(string $sessionId, string $langkah): string
    {
        return "ekyc_ai_{$sessionId}_{$langkah}";
    }

    /** Catat pekerjaan baru. Pekerjaan lama untuk langkah yang sama otomatis batal (foto diganti). */
    public static function daftar(EkycSession $session, string $langkah): string
    {
        $tiket = (string) Str::uuid();
        self::tulis($session->id, $langkah, ['tiket' => $tiket, 'status' => 'antre', 'mulai' => now()->timestamp, 'giliran' => null]);
        self::ubahDaftar(fn (array $d) => $d + [$tiket => ['sejak' => now()->timestamp, 'denyut' => now()->timestamp, 'kerja' => false]]);

        return $tiket;
    }

    /** Jalankan pekerjaan terdaftar: tunggu giliran, lalu panggil $kerja. Tidak pernah melempar galat. */
    public static function jalankan(EkycSession $session, string $langkah, string $tiket, callable $kerja): void
    {
        ignore_user_abort(true);
        set_time_limit(0);
        $batas = now()->timestamp + self::BATAS;
        $lock  = Cache::lock('ekyc_ai_lock', self::BATAS);
        $pegang = false;

        try {
            // Giliran sesuai urutan datang, supaya angka "n foto di depan Anda" benar
            while (self::posisi($tiket) > 0 || ! ($pegang = $lock->get())) {
                if (! self::masihBerlaku($session->id, $langkah, $tiket)) {
                    return;
                }
                if (now()->timestamp >= $batas) {
                    throw new ConnectionException('Antrean AI eKYC melewati batas tunggu');
                }
                self::denyut($tiket);
                usleep(1_000_000);
            }
            self::denyut($tiket, true);
            self::tungguAi($batas);
            if (! self::masihBerlaku($session->id, $langkah, $tiket)) {
                return;
            }
            self::perbarui($session->id, $langkah, $tiket, ['status' => 'memproses', 'giliran' => now()->timestamp]);
            config(['ekyc.fastapi.timeout' => max(60, $batas - now()->timestamp)]);
            $kerja();
            Cache::put('ekyc_ai_hangat', true, now()->addHour());
            self::perbarui($session->id, $langkah, $tiket, ['status' => 'selesai']);
        } catch (\Throwable $e) {
            Log::warning('Pekerjaan AI eKYC gagal: ' . $e->getMessage(), ['session' => $session->id, 'langkah' => $langkah]);
            self::perbarui($session->id, $langkah, $tiket, ['status' => 'gagal'] + EkycGalat::untuk($e, $langkah === 'face_match'));
        } finally {
            if ($pegang) {
                $lock->release();
            }
            self::ubahDaftar(function (array $d) use ($tiket) {
                unset($d[$tiket]);

                return $d;
            });
        }
    }

    /** Keadaan semua langkah untuk web. */
    public static function baca(string $sessionId): array
    {
        $hasil = [];
        foreach (['ocr', 'liveness', 'face_match'] as $langkah) {
            $k = Cache::get(self::kunci($sessionId, $langkah));
            if (! $k) {
                continue;
            }
            // Server dimuat ulang di tengah pekerjaan: jangan biarkan web menunggu selamanya
            if (in_array($k['status'], ['antre', 'memproses'], true) && now()->timestamp - $k['mulai'] > self::BATAS + 30) {
                $k = ['status' => 'gagal', 'code' => 'ai_unavailable', 'message' => 'Pemeriksaan terhenti. Silakan coba lagi.'] + $k;
            }
            $hasil[$langkah] = [
                'status'    => $k['status'],
                'posisi'    => $k['status'] === 'antre' ? self::posisi($k['tiket']) : null,
                'berjalan'  => now()->timestamp - ($k['giliran'] ?? $k['mulai']),
                'perkiraan' => self::perkiraan($langkah),
                'code'      => $k['code'] ?? null,
                'message'   => $k['message'] ?? null,
            ];
        }

        return $hasil;
    }

    /**
     * Model AI yang lama menganggur keluar dari RAM dan foto pertama bisa memakan 3 menit.
     * Dipanggil saat sesi dibuat, supaya model sudah siap ketika nasabah selesai memotret.
     */
    public static function hangatkan(): void
    {
        if (config('ekyc.provider') !== 'fastapi' || Cache::has('ekyc_ai_hangat') || ! function_exists('imagecreatetruecolor')) {
            return;
        }
        Cache::put('ekyc_ai_hangat', true, now()->addHour());
        $lock = Cache::lock('ekyc_ai_lock', 300);
        if (! $lock->get()) {
            return; // AI sudah bekerja
        }
        try {
            ignore_user_abort(true);
            set_time_limit(0);
            $gambar = imagecreatetruecolor(224, 140);
            imagefill($gambar, 0, 0, imagecolorallocate($gambar, 180, 219, 233));
            ob_start();
            imagejpeg($gambar);
            self::klien(240)->attach('file', ob_get_clean(), 'hangat.jpg')->post('/ocr');
        } catch (\Throwable $e) {
            Cache::forget('ekyc_ai_hangat');
            Log::info('Pemanasan AI eKYC gagal: ' . $e->getMessage());
        } finally {
            $lock->release();
        }
    }

    // ================= Bagian dalam =================

    /** /health ikut tertahan selama AI bekerja, jadi habis waktu = sedang dipakai, bukan mati. */
    private static function tungguAi(int $batas): void
    {
        if (config('ekyc.provider') !== 'fastapi') {
            return;
        }
        $mati = 0;
        while (now()->timestamp < $batas) {
            try {
                if (self::klien(4)->get('/health')->successful()) {
                    return;
                }
                $mati++;
            } catch (ConnectionException $e) {
                $mati = str_contains($e->getMessage(), 'timed out') ? 0 : $mati + 1;
            }
            if ($mati >= 5) {
                throw new ConnectionException('Layanan AI eKYC tidak menjawab /health');
            }
            usleep(1_000_000);
        }
        throw new ConnectionException('Layanan AI eKYC sibuk melewati batas tunggu');
    }

    private static function klien(int $detik)
    {
        return Http::baseUrl(rtrim(config('ekyc.fastapi.base_url'), '/'))->timeout($detik)->connectTimeout(4)
            ->withHeaders(['X-Api-Key' => config('ekyc.fastapi.api_key')]);
    }

    private static function perkiraan(string $langkah): int
    {
        return Cache::remember("ekyc_perkiraan_{$langkah}", 300, function () use ($langkah) {
            $ms = EkycLog::where('step', $langkah)->where('status', 'success')->latest('id')->limit(5)->pluck('latency_ms');

            return max(3, (int) round(($ms->avg() ?: ($langkah === 'ocr' ? 60_000 : 10_000)) / 1000));
        });
    }

    /** Jumlah pekerjaan hidup yang datang lebih dulu. */
    private static function posisi(string $tiket): int
    {
        $depan = 0;
        foreach (Cache::get(self::DAFTAR, []) as $t => $k) {
            if ($t === $tiket) {
                return $depan;
            }
            $depan += (int) ($k['kerja'] || now()->timestamp - $k['denyut'] < self::DENYUT);
        }

        return 0;
    }

    private static function denyut(string $tiket, bool $kerja = false): void
    {
        self::ubahDaftar(fn (array $d) => isset($d[$tiket]) ? [...$d, $tiket => ['denyut' => now()->timestamp, 'kerja' => $kerja] + $d[$tiket]] : $d);
    }

    private static function masihBerlaku(string $sessionId, string $langkah, string $tiket): bool
    {
        return (Cache::get(self::kunci($sessionId, $langkah))['tiket'] ?? null) === $tiket;
    }

    private static function perbarui(string $sessionId, string $langkah, string $tiket, array $ubah): void
    {
        $k = Cache::get(self::kunci($sessionId, $langkah));
        if (($k['tiket'] ?? null) === $tiket) {
            self::tulis($sessionId, $langkah, $ubah + $k);
        }
    }

    private static function tulis(string $sessionId, string $langkah, array $isi): void
    {
        Cache::put(self::kunci($sessionId, $langkah), $isi, now()->addHours(2));
    }

    private static function ubahDaftar(callable $ubah): void
    {
        Cache::lock(self::DAFTAR . '_lock', 5)->block(5, function () use ($ubah) {
            $segar = array_filter(Cache::get(self::DAFTAR, []), fn ($k) => now()->timestamp - $k['sejak'] < self::BATAS + 60);
            Cache::put(self::DAFTAR, $ubah($segar), now()->addHours(2));
        });
    }
}
