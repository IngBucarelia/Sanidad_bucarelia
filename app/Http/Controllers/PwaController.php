<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

class PwaController extends Controller
{
    public function index(Request $request): Response
    {
        $indexPath = $this->pwaBuildPath('index.html');

        if (! File::exists($indexPath)) {
            return response(
                '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PWA no compilada</title></head><body style="font-family:system-ui,sans-serif;background:#EAF6EE;color:#10261A;display:grid;place-items:center;min-height:100vh;margin:0;padding:1.5rem"><main style="background:#fff;border:1px solid #D5E8DC;border-radius:1.25rem;padding:2rem;max-width:30rem;text-align:center"><h1 style="margin:0 0 .75rem;color:#1F5C33;font-size:1.25rem">La app aún no ha sido compilada</h1><p style="margin:0;font-size:.95rem;line-height:1.5">Ejecuta <code>npm run build</code> en tu equipo y sube la carpeta <code>public/build</code> al servidor.</p></main></body></html>',
                503,
                ['Content-Type' => 'text/html; charset=utf-8']
            );
        }

        $basePath = rtrim($request->getBasePath(), '/');
        $appPath = $basePath.'/app';
        $apiBase = $basePath.'/api/v1';

        $config = [
            'appName' => config('app.name', 'Sanidad Bucarelia'),
            'basePath' => $basePath,
            'appPath' => $appPath,
            'apiBase' => $apiBase,
            'swUrl' => $appPath.'/sw.js',
            'swScope' => $appPath.'/',
            'manifestUrl' => $appPath.'/manifest.webmanifest',
        ];

        $html = File::get($indexPath);
        $html = preg_replace('/<link\s+rel="manifest"\s+href="[^"]*manifest\.webmanifest"\s*\/?>\s*/i', '', $html) ?? $html;

        if ($basePath !== '') {
            $html = str_replace(
                ['"/build/pwa/', "'/build/pwa/", '"/app/manifest.webmanifest"'],
                ['"'.$basePath.'/build/pwa/', "'".$basePath.'/build/pwa/', '"'.$appPath.'/manifest.webmanifest"'],
                $html
            );
        }

        $configJson = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        $manifestLink = '<link rel="manifest" href="'.e($appPath).'/manifest.webmanifest">';
        $configScript = '<script>window.__PWA_CONFIG__='.$configJson.';</script>';
        $installPromptBridge = <<<'HTML'
<script>
window.__PWA_INSTALL_PROMPT__ = null;
window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    window.__PWA_INSTALL_PROMPT__ = event;
    window.dispatchEvent(new CustomEvent('pwa-install-prompt-ready'));
});
</script>
HTML;
        $headContent = $installPromptBridge."\n".$manifestLink."\n".$configScript."\n";

        $html = str_contains($html, '</head>')
            ? str_replace('</head>', $headContent.'</head>', $html)
            : $headContent.$html;

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    public function manifest(Request $request): Response
    {
        $manifestPath = $this->pwaBuildPath('manifest.webmanifest');

        if (! File::exists($manifestPath)) {
            abort(404, 'Manifiesto de la PWA no encontrado.');
        }

        $basePath = rtrim($request->getBasePath(), '/');
        $appPath = $basePath.'/app';

        $manifest = json_decode(File::get($manifestPath), true);

        if (! is_array($manifest)) {
            abort(500, 'El manifiesto de la PWA no es válido.');
        }

        $manifest['id'] = $appPath.'/';
        $manifest['start_url'] = $appPath.'/';
        $manifest['scope'] = $appPath.'/';

        if ($basePath !== '' && isset($manifest['icons']) && is_array($manifest['icons'])) {
            foreach ($manifest['icons'] as &$icon) {
                if (isset($icon['src']) && str_starts_with($icon['src'], '/build/pwa/')) {
                    $icon['src'] = $basePath.$icon['src'];
                }
            }
            unset($icon);
        }

        return response(
            json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            200,
            [
                'Content-Type' => 'application/manifest+json; charset=utf-8',
                'Cache-Control' => 'no-cache, must-revalidate',
            ]
        );
    }

    public function serviceWorker(Request $request): Response
    {
        $swPath = $this->pwaBuildPath('sw.js');

        if (! File::exists($swPath)) {
            abort(404, 'Service worker de la PWA no encontrado.');
        }

        $basePath = rtrim($request->getBasePath(), '/');
        $appPath = $basePath.'/app';

        $script = File::get($swPath);

        if ($basePath !== '') {
            $script = str_replace(
                ['/build/pwa/', '"url":"manifest.webmanifest"', '__PWA_APP_PATH__'],
                [$basePath.'/build/pwa/', '"url":"'.$appPath.'/manifest.webmanifest"', $appPath],
                $script
            );
        } else {
            $script = str_replace(
                ['"url":"manifest.webmanifest"', '__PWA_APP_PATH__'],
                ['"url":"/app/manifest.webmanifest"', '/app'],
                $script
            );
        }

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => $appPath.'/',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    private function pwaBuildPath(string $relative): string
    {
        return public_path('build/pwa/'.ltrim($relative, '/'));
    }
}
