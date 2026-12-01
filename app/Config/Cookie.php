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

        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

        if ($isHttps) {
            $this->secure = true;
        }
    }
}
