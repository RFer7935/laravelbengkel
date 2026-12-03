<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function ($middleware) {
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\TrackUserActivity::class,
        ]);
        $middleware->redirectGuestsTo('/login');

        $middleware->redirectUsersTo(function (Request $request) {
            $user = $request->user();
            if ($user && $user->role) {
                $peran = $request->query('peran');
                if ($peran) {
                    if ($peran === 'admin' && $user->hasRole('super_admin')) {
                        return route('dashboard.admin');
                    }
                    if ($peran === 'kasir' && $user->hasRole(['super_admin', 'kasir'])) {
                        return route('dashboard.cashier');
                    }
                    if ($peran === 'gudang' && $user->hasRole(['super_admin', 'gudang'])) {
                        return route('dashboard.warehouse');
                    }
                    if ($peran === 'pegawai' && $user->hasRole(['super_admin', 'pegawai'])) {
                        return route('dashboard.pegawai');
                    }
                }

                return match($user->role->name) {
                    'super_admin' => route('dashboard.admin'),
                    'kasir'       => route('dashboard.cashier'),
                    'gudang'      => route('dashboard.warehouse'),
                    'pegawai'      => route('dashboard.pegawai'),
                };
            }
            return route('choose-role');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // K97a: periode ditutup -> 422 dengan pesan jelas (bila tidak sudah ditangkap pemanggil sebagai kegagalan jurnal)
        $exceptions->render(function (\App\Exceptions\PeriodClosedException $e, Request $request) {
            return response()->json(['message' => $e->getMessage(), 'error_code' => 'period_closed'], 422);
        });
    })->create();
