<?php

namespace App\Filters;

use CodeIgniter\Config\Services;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\{IncomingRequest, RequestInterface, ResponseInterface};

class RateLimitFilter implements FilterInterface
{
    private const MAX_BODY_BYTES = 1048576; // 1 MB
    private const MAX_URI_LENGTH = 2048;

    public function before(RequestInterface $request, $arguments = null)
    {
        if (is_cli()) {
            return null;
        }

        $contentLength = (int) $request->getHeaderLine('Content-Length');
        $rawBody       = ($request instanceof IncomingRequest) ? (string) $request->getBody() : '';
        if ($contentLength > self::MAX_BODY_BYTES || strlen($rawBody) > self::MAX_BODY_BYTES) {
            return $this->reject(
                $request,
                413,
                'payload_too_large',
                'La solicitud supera el tamaño máximo permitido (1 MB).'
            );
        }

        $uri      = $request->getUri();
        $fullPath = $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');
        if (strlen($fullPath) > self::MAX_URI_LENGTH) {
            return $this->reject(
                $request,
                414,
                'uri_too_long',
                'La dirección solicitada supera la longitud máxima permitida.'
            );
        }

        $path   = trim(strtolower($uri->getPath()), '/');
        $method = strtoupper($request->getMethod());
        $ip     = trim((string) $request->getIPAddress()) ?: '0.0.0.0';

        [$bucket, $capacity, $seconds] = $this->resolveRule($method, $path);
        $key                           = 'rl_' . md5($bucket . '|' . $ip);

        $throttler = Services::throttler();
        if (!$throttler->check($key, $capacity, $seconds)) {
            $retryAfter = max(1, (int) $throttler->getTokenTime());
            return $this->reject(
                $request,
                429,
                'rate_limited',
                "Demasiadas solicitudes en poco tiempo. Esperá {$retryAfter} segundo(s) e intentá nuevamente.",
                $retryAfter
            );
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null) {}

    /**
     * @return array{0: string, 1: int, 2: int}
     */
    private function resolveRule(string $method, string $path): array
    {
        $cleanPath = (string) preg_replace('#^index\.php/?#', '', $path);

        if ($method === 'POST' && ($cleanPath === 'login' || str_ends_with($cleanPath, '/login'))) {
            return ['auth_login', 10, 60];
        }
        if ($method === 'POST' && ($cleanPath === 'register' || str_ends_with($cleanPath, '/register'))) {
            return ['auth_register', 5, 600];
        }
        if ($method === 'POST' && str_contains($cleanPath, 'mensajes/enviar')) {
            return ['chat_send', 30, 60];
        }
        if ($method === 'GET' && preg_match('#mensajes/(nuevos|bandeja|conteo)$#', $cleanPath)) {
            return ['chat_poll', 120, 60];
        }
        if ($method === 'POST' && str_contains($cleanPath, 'pagos/iniciar')) {
            return ['pagos_init', 10, 60];
        }
        if ($method === 'POST' && str_contains($cleanPath, 'pagos/webhook')) {
            return ['pagos_webhook', 60, 60];
        }
        if ($method === 'GET' && str_contains($cleanPath, 'api/localidades')) {
            return ['api_geo', 60, 60];
        }
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return ['write_global', 40, 60];
        }

        return ['read_global', 180, 60];
    }

    private function reject(
        RequestInterface $request,
        int $statusCode,
        string $errorCode,
        string $message,
        ?int $retryAfter = null
    ): ResponseInterface {
        $response = service('response')->setStatusCode($statusCode);
        if ($retryAfter !== null) {
            $response->setHeader('Retry-After', (string) $retryAfter);
        }

        $path   = strtolower($request->getUri()->getPath());
        $isJson = ($request instanceof IncomingRequest && $request->isAJAX())
            || str_contains($request->getHeaderLine('Accept'), 'application/json')
            || $request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest'
            || str_contains($path, 'api/')
            || str_contains($path, 'pagos/webhook')
            || str_contains($path, 'mensajes/nuevos')
            || str_contains($path, 'mensajes/bandeja')
            || str_contains($path, 'mensajes/conteo');

        if ($isJson) {
            $payload = [
                'status'  => 'error',
                'code'    => $errorCode,
                'message' => $message,
            ];
            if ($retryAfter !== null) {
                $payload['retry_after'] = $retryAfter;
            }
            return $response->setJSON($payload);
        }

        $cssBase = esc(rtrim(base_url(), '/'));
        $mxTheme = (($_COOKIE['mx_theme'] ?? '') === 'dark') ? 'dark' : 'light';
        $html    = '<!doctype html><html lang="es" data-theme="' . $mxTheme . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Solicitud limitada (' . $statusCode . ') | MateriaX</title>'
            . '<link rel="stylesheet" href="' . $cssBase . '/css/tokens.css?v=3">'
            . '<link rel="stylesheet" href="' . $cssBase . '/css/materiax.css?v=4">'
            . '</head><body>'
            . '<header class="site-header"><div class="nav-container"><a href="' . esc(site_url('/')) . '" class="brand-link">Materia<span class="brand-accent">X</span></a></div></header>'
            . '<main class="main-wrapper"><div class="container-sm"><div class="card stack-md"><div class="card-body stack-md">'
            . '<span class="badge badge-warning">HTTP ' . $statusCode . '</span>'
            . '<h1 class="page-title">Acceso temporalmente limitado</h1>'
            . '<p class="text-sec">' . esc($message) . '</p>'
            . '<div><a href="' . esc(site_url('/')) . '" class="btn btn-primary">Volver al inicio</a></div>'
            . '</div></div></div></main></body></html>';

        return $response->setHeader('Content-Type', 'text/html; charset=UTF-8')->setBody($html);
    }
}
