<?php

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

class Tema extends BaseController
{
    public function cambiar(): RedirectResponse
    {
        $tema = strtolower(trim((string) $this->request->getPost('tema')));
        if ($tema !== 'dark' && $tema !== 'light') {
            $tema = current_theme() === 'dark' ? 'light' : 'dark';
        }

        $https   = $_SERVER['HTTPS'] ?? null;
        $isHttps = ($https !== null && $https !== '' && strtolower((string) $https) !== 'off')
            || (getenv('VERCEL') && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
            || $this->request->isSecure();

        $_COOKIE['mx_theme'] = $tema;

        $targetUrl = $this->resolveSafeRedirectUrl((string) $this->request->getPost('return_to'));

        return redirect()->to($targetUrl)->setCookie([
            'name'     => 'mx_theme',
            'value'    => $tema,
            'expire'   => 31536000,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function resolveSafeRedirectUrl(string $rawReturn): string
    {
        $raw = trim($rawReturn);
        if (
            $raw === ''
            || preg_match('/[\r\n\0]/', $raw)
            || str_contains($raw, '\\')
            || str_contains($raw, '://')
            || str_starts_with($raw, '//')
            || str_contains($raw, '..')
        ) {
            return site_url('/');
        }

        $qPos      = strpos($raw, '?');
        $pathRaw   = $qPos === false ? $raw : substr($raw, 0, $qPos);
        $queryPart = $qPos === false ? '' : substr($raw, $qPos + 1);
        $pathPart  = ltrim($pathRaw, '/');

        if ($pathPart === 'tema' || str_starts_with($pathPart, 'tema/')) {
            return site_url('/');
        }

        if ($pathPart !== '' && !preg_match('/^[A-Za-z0-9\-_.\/]+$/', $pathPart)) {
            return site_url('/');
        }

        $url = site_url($pathPart);
        if ($queryPart !== '') {
            $url .= '?' . $queryPart;
        }

        return $url;
    }
}
