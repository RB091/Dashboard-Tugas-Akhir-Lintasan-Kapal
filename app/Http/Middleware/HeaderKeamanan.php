<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua halaman.
 *
 * Content-Security-Policy hanya dipasang saat APP_DEBUG=false, karena halaman galat
 * mode debug Laravel memakai skrip inline. Dashboard sendiri tidak memakai skrip inline:
 * data dikirim lewat <script type="application/json"> dan dibaca berkas di public/js.
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        $respons = $next($request);

        $respons->headers->set('X-Content-Type-Options', 'nosniff');
        $respons->headers->set('X-Frame-Options', 'DENY');
        $respons->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if (! config('app.debug')) {
            $respons->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self'",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
                "img-src 'self' data: blob: https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://server.arcgisonline.com",
                "font-src 'self' https://fonts.gstatic.com",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]));
        }

        return $respons;
    }
}
