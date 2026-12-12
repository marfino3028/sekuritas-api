<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'auth'  => \App\Http\Middleware\Authenticate::class,
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
        ]);
    })
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
        // Hitung ulang AUM semua produk setiap hari kerja pukul 16:30 WIB
        // (setelah cut-off redemption jam 13:00, sebelum settlement T+1)
        $schedule->command('nav:update-daily --all')
                 ->weekdays()
                 ->at('16:30')
                 ->timezone('Asia/Jakarta')
                 ->withoutOverlapping()
                 ->runInBackground();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Galat eKYC (AI mati, foto ditolak, sesi kedaluwarsa) → pesan yang jelas, bukan "Server Error" 500.
        $ekyc = function (\Throwable $e, \Illuminate\Http\Request $request) {
            if (! $request->is('api/ekyc/*')) {
                return null;
            }
            $galat = \App\Services\Ekyc\EkycGalat::untuk($e, $request->is('api/ekyc/face-match'));
            \Illuminate\Support\Facades\Log::warning('eKYC gagal: ' . $e->getMessage(), ['path' => $request->path(), 'code' => $galat['code']]);

            return response()->json(['success' => false, 'code' => $galat['code'], 'message' => $galat['message']], $galat['status']);
        };
        $exceptions->render(fn (\Illuminate\Http\Client\ConnectionException $e, $request) => $ekyc($e, $request));
        $exceptions->render(fn (\Illuminate\Http\Client\RequestException $e, $request) => $ekyc($e, $request));
        $exceptions->render(fn (\RuntimeException $e, $request) => $e::class === \RuntimeException::class ? $ekyc($e, $request) : null);
    })->create();
