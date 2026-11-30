<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InjectFaviconMiddleware
{
    /**
     * Inject NACOC favicon, PWA manifest, and service worker registration into HTML responses.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return $response;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');
        if ($contentType !== '' && !str_contains(strtolower($contentType), 'text/html')) {
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content) || $content === '' || stripos($content, '</head>') === false) {
            return $response;
        }

        $headTags = '';

        if (!preg_match('/rel=["\'](?:shortcut\s+)?icon["\']/i', $content)) {
            $iconUrl = e(asset('NACOC_LOGO.png'));
            $icoUrl = e(asset('favicon.ico'));
            $headTags .= "\n    <link rel=\"icon\" type=\"image/png\" href=\"{$iconUrl}\">"
                       . "\n    <link rel=\"shortcut icon\" href=\"{$icoUrl}\">"
                       . "\n    <link rel=\"apple-touch-icon\" href=\"{$iconUrl}\">";
        }

        if (!preg_match('/rel=["\']manifest["\']/i', $content)) {
            $manifestUrl = e(asset('manifest.webmanifest'));
            $headTags .= "\n    <link rel=\"manifest\" href=\"{$manifestUrl}\">"
                       . "\n    <meta name=\"theme-color\" content=\"#059669\">"
                       . "\n    <meta name=\"apple-mobile-web-app-capable\" content=\"yes\">"
                       . "\n    <meta name=\"apple-mobile-web-app-status-bar-style\" content=\"default\">"
                       . "\n    <meta name=\"apple-mobile-web-app-title\" content=\"NACOC Forensic\">";
        }

        if ($headTags !== '') {
            $updated = preg_replace('/<\/head>/i', $headTags . "\n</head>", $content, 1);
            if (is_string($updated)) {
                $content = $updated;
            }
        }

        $isPdfOrPrintRoute = str_contains(strtolower($request->path()), 'pdf');

        if (!$isPdfOrPrintRoute && stripos($content, '</body>') !== false && stripos($content, 'serviceWorker.register') === false) {
            $swUrl = e(asset('sw.js'));
            $swScript = "\n<script>\n"
                      . "if ('serviceWorker' in navigator) {\n"
                      . "    window.addEventListener('load', function () {\n"
                      . "        navigator.serviceWorker.register('{$swUrl}', { scope: '/' }).catch(function () {});\n"
                      . "    });\n"
                      . "}\n"
                      . "</script>\n";

            $updated = preg_replace('/<\/body>/i', $swScript . '</body>', $content, 1);
            if (is_string($updated)) {
                $content = $updated;
            }
        }

        $original = property_exists($response, 'original') ? $response->original : null;
        $response->setContent($content);
        if ($original !== null && property_exists($response, 'original')) {
            $response->original = $original;
        }

        return $response;
    }
}
