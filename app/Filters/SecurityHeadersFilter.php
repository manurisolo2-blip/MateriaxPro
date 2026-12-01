<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\{IncomingRequest, RequestInterface, ResponseInterface};

class SecurityHeadersFilter implements FilterInterface
{
    private const AUTH_PREFIXES = [
        'panel', 'perfil', 'pagos', 'solicitudes', 'mensajes',
        'admin', 'plantas', 'certificados', 'productos',
    ];

    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->removeHeader('X-Powered-By');
        if (!headers_sent()) {
            @header_remove('X-Powered-By');
        }

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
            "form-action 'self' https://www.mercadopago.com.ar https://sandbox.mercadopago.com.ar https://www.mercadopago.com",
        ]);

        $response
            ->setHeader('X-Frame-Options', 'DENY')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->setHeader('Permissions-Policy', 'geolocation=(), microphone=(), camera=(), payment=(self)')
            ->setHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->setHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->setHeader('X-Permitted-Cross-Domain-Policies', 'none')
            ->setHeader('X-XSS-Protection', '0')
            ->setHeader('Content-Security-Policy', $csp);

        $isHttps = ($request instanceof IncomingRequest && $request->isSecure())
            || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https';

        if ($isHttps) {
            $response->setHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $cleanPath = trim(strtolower((string) preg_replace('#^index\.php/?#', '', ltrim($request->getUri()->getPath(), '/'))), '/');
        foreach (self::AUTH_PREFIXES as $prefix) {
            if ($cleanPath === $prefix || str_starts_with($cleanPath, $prefix . '/')) {
                if (!$response->hasHeader('Cache-Control')) {
                    $response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, private');
                }
                break;
            }
        }

        return $response;
    }
}
