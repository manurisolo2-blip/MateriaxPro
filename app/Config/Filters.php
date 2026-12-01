<?php

namespace Config;

use CodeIgniter\Config\Filters as BaseFilters;
use CodeIgniter\Filters\{Cors, CSRF, DebugToolbar, ForceHTTPS, Honeypot, InvalidChars, PageCache, PerformanceMetrics, SecureHeaders};

class Filters extends BaseFilters
{
    public array $aliases = [
        'csrf'          => CSRF::class,
        'toolbar'       => DebugToolbar::class,
        'honeypot'      => Honeypot::class,
        'invalidchars'  => InvalidChars::class,
        'secureheaders' => SecureHeaders::class,
        'cors'          => Cors::class,
        'forcehttps'    => ForceHTTPS::class,
        'pagecache'     => PageCache::class,
        'performance'   => PerformanceMetrics::class,
        'keepalive'     => \App\Filters\SessionKeepAliveFilter::class,
        'auth'          => \App\Filters\AuthFilter::class,
        'admin'         => \App\Filters\AdminFilter::class,
        'ratelimit'     => \App\Filters\RateLimitFilter::class,
        'secheaders'    => \App\Filters\SecurityHeadersFilter::class,
    ];

    public array $required = [
        'before' => ['forcehttps', 'pagecache'],
        'after'  => ['pagecache', 'performance'], // toolbar desactivada para evitar JS inyectado
    ];

    public array $globals = [
        'before' => ['keepalive'],
        'after'  => ['secheaders'],
    ];

    public array $methods = [];
    public array $filters = [];

    public function __construct()
    {
        parent::__construct();
        if (ENVIRONMENT !== 'testing') {
            $this->globals['before'] = [
                'invalidchars',
                'ratelimit',
                'keepalive',
                'csrf' => ['except' => ['pagos/webhook', 'pagos/webhook/*']],
            ];
        }
    }
}
