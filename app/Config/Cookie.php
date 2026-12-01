<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use DateTimeInterface;

class Cookie extends BaseConfig
{

    public string $prefix = '';

    public $expires = 0;

    public string $path = '/';

    public string $domain = '';

    public bool $secure = false;

    public bool $httponly = true;

    public string $samesite = 'Lax';

    public bool $raw = false;

    public function __construct()
    {
        parent::__construct();

        // Solo marcar cookies Secure cuando PHP/CI4 reconoce la conexión como HTTPS
        // (evita SecurityException::forInsecureCookie por cabeceras X-Forwarded-Proto sin proxy de confianza).
        $https   = $_SERVER['HTTPS'] ?? null;
        $isHttps = ($https !== null && $https !== '' && strtolower((string) $https) !== 'off')
            || (getenv('VERCEL') && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        if ($isHttps) {
            $this->secure = true;
        }
    }
}
