<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class MercadoPago extends BaseConfig
{
    public string $accessToken = '';
    public string $publicKey = '';
    public bool $sandbox = false;
    public string $testPayerEmail = '';
    public string $webhookSecret = '';

    public function __construct()
    {
        parent::__construct();

        $this->accessToken    = (string) (Database::resolveEnv(['MP_ACCESS_TOKEN', 'MERCADOPAGO_ACCESS_TOKEN', 'mercadopago.accessToken']) ?? '');
        $this->publicKey      = (string) (Database::resolveEnv(['MP_PUBLIC_KEY', 'MERCADOPAGO_PUBLIC_KEY', 'mercadopago.publicKey']) ?? '');
        $this->testPayerEmail = (string) (Database::resolveEnv(['MP_TEST_PAYER_EMAIL', 'MERCADOPAGO_TEST_PAYER_EMAIL']) ?? '');
        $this->webhookSecret  = (string) (Database::resolveEnv(['MP_WEBHOOK_SECRET', 'MERCADOPAGO_WEBHOOK_SECRET']) ?? '');

        $sandboxVal    = strtolower((string) (Database::resolveEnv(['MP_SANDBOX', 'MERCADOPAGO_SANDBOX']) ?? 'false'));
        $this->sandbox = in_array($sandboxVal, ['1', 'true', 'yes', 'on'], true);
    }
}
