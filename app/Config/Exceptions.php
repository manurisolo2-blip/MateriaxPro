<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Debug\ExceptionHandler;
use CodeIgniter\Debug\ExceptionHandlerInterface;
use Psr\Log\LogLevel;
use Throwable;

class Exceptions extends BaseConfig
{

    public bool $log = true;

    public array $ignoreCodes = [404];

    public string $errorViewPath = APPPATH . 'Views/errors';

    public array $sensitiveDataInTrace = [
        'password', 'pass_confirm', 'current_password', 'new_password', 'confirm_password',
        'MP_ACCESS_TOKEN', 'MERCADOPAGO_ACCESS_TOKEN', 'MP_WEBHOOK_SECRET',
        'POSTGRES_URL', 'POSTGRES_URL_NON_POOLING', 'SUPABASE_DB_URL', 'DATABASE_URL',
        'DB_PASSWORD', 'MYSQL_PASSWORD', 'TIDB_PASSWORD', 'APP_AUTH_SECRET', 'encryption.key',
    ];

    public bool $logDeprecations = true;

    public string $deprecationLogLevel = LogLevel::WARNING;

    public function handler(int $statusCode, Throwable $exception): ExceptionHandlerInterface
    {
        return new ExceptionHandler($this);
    }
}
