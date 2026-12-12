<?php

namespace App\Services\Ekyc;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Terjemahan galat eKYC menjadi pesan yang bisa ditindaklanjuti nasabah.
 * Dipakai permintaan biasa (bootstrap/app.php) dan antrean AI (EkycAntrean).
 */
class EkycGalat
{
    /** @return array{status:int, code:string, message:string} */
    public static function untuk(\Throwable $e, bool $cocokWajah = false): array
    {
        if ($e instanceof RequestException && $e->response?->status() === 422) {
            $kode = (string) ($e->response->json('error') ?? 'invalid_image');

            return ['status' => 422, 'code' => $kode, 'message' => match ($kode) {
                'face_not_found' => $cocokWajah
                    ? 'Wajah tidak terdeteksi pada foto e-KTP atau swafoto. Gunakan e-KTP asli dengan pas foto yang terlihat jelas, dan swafoto dengan wajah menghadap kamera.'
                    : 'Wajah tidak terdeteksi pada swafoto. Pastikan wajah menghadap kamera, tidak tertutup, dan pencahayaan cukup.',
                'multiple_faces' => 'Terdeteksi lebih dari satu wajah. Pastikan hanya wajah Anda yang terlihat di foto.',
                default          => 'Foto tidak dapat dibaca. Gunakan foto JPG/PNG yang jelas dan tidak terpotong.',
            }];
        }

        // Sesi kedaluwarsa atau urutan langkah keliru: pesan aslinya sudah jelas
        if ($e::class === \RuntimeException::class) {
            return ['status' => 409, 'code' => 'session', 'message' => $e->getMessage()];
        }

        if ($e instanceof RequestException || $e instanceof ConnectionException) {
            return ['status' => 503, 'code' => 'ai_unavailable', 'message' => 'Layanan verifikasi AI (eKYC) sedang tidak terjangkau. Silakan coba lagi beberapa saat lagi.'];
        }

        return ['status' => 500, 'code' => 'error', 'message' => 'Pemeriksaan foto gagal. Silakan coba lagi.'];
    }
}
