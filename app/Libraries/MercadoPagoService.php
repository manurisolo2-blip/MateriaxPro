<?php

namespace App\Libraries;

use Config\MercadoPago as MercadoPagoConfigApp;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;
use MercadoPago\Net\MPDefaultHttpClient;

class MercadoPagoService
{
    private MercadoPagoConfigApp $config;

    public function __construct(?MercadoPagoConfigApp $config = null)
    {
        $this->config = $config ?? new MercadoPagoConfigApp();
    }

    public function isConfigured(): bool
    {
        return trim($this->config->accessToken) !== '';
    }

    public function hasPublicKey(): bool
    {
        return trim($this->config->publicKey) !== '';
    }

    public function isSandbox(): bool
    {
        return $this->config->sandbox;
    }

    private function bootSdk(): void
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Falta configurar MP_ACCESS_TOKEN en el archivo .env.');
        }

        MercadoPagoConfig::setAccessToken(trim($this->config->accessToken));
        MercadoPagoConfig::setHttpClient(new MPDefaultHttpClient(new MercadoPagoCurlClient()));
    }

    /**
     * Crea una preferencia de Checkout Pro a partir de una transacción real.
     *
     * @return array{preference_id: string, checkout_url: string}
     */
    public function crearPreferencia(array $trx, array $backUrls, ?string $webhookUrl = null): array
    {
        $this->bootSdk();

        $subtotal = round((float) ($trx['subtotal'] ?? 0), 2);
        $flete    = round((float) ($trx['costo_flete'] ?? 0), 2);
        if ($subtotal <= 0 && (float) ($trx['monto_total'] ?? 0) > 0) {
            $subtotal = round((float) $trx['monto_total'], 2);
            $flete    = 0.0;
        }

        $tituloLote = trim((string) ($trx['producto_nombre'] ?? 'Lote de Polímero Industrial'));
        $kilosTxt   = number_format((float) ($trx['cantidad_kg'] ?? 0), 0, ',', '.') . ' kg';
        $items      = [
            [
                'id'          => (string) ($trx['producto_id'] ?? $trx['id']),
                'title'       => mb_strimwidth("{$tituloLote} ({$kilosTxt})", 0, 250, '...'),
                'description' => "Operación {$trx['codigo_operacion']} · " . ($trx['tipo_polimero'] ?? 'Polímero'),
                'category_id' => 'others',
                'quantity'    => 1,
                'currency_id' => 'ARS',
                'unit_price'  => $subtotal,
            ],
        ];

        if ($flete > 0) {
            $items[] = [
                'id'          => 'FLETE-' . ($trx['id'] ?? '0'),
                'title'       => 'Costo de Flete y Logística Convenido',
                'category_id' => 'others',
                'quantity'    => 1,
                'currency_id' => 'ARS',
                'unit_price'  => $flete,
            ];
        }

        $request = [
            'items'                => $items,
            'back_urls'            => $backUrls,
            'external_reference'   => (string) ($trx['codigo_operacion'] ?? ('TRX-' . ($trx['id'] ?? '0'))),
            'statement_descriptor' => 'MATERIAX',
        ];

        // En entorno de prueba (MP_SANDBOX=true) no forzamos payer.email para evitar errores COW00
        // cuando el comprador inicia sesión con una cuenta de prueba o paga como invitado con tarjeta de prueba.
        if (!$this->config->sandbox) {
            $payerEmail = trim($this->config->testPayerEmail) !== ''
                ? trim($this->config->testPayerEmail)
                : (string) ($trx['comprador_email'] ?? '');

            if ($payerEmail !== '') {
                $request['payer'] = [
                    'name'  => (string) ($trx['comprador_nombre'] ?? 'Empresa Compradora'),
                    'email' => $payerEmail,
                ];
            }
        }

        // Mercado Pago exige URLs HTTPS para auto_return y notification_url
        if (str_starts_with((string) ($backUrls['success'] ?? ''), 'https://')) {
            $request['auto_return'] = 'approved';
        }
        if ($webhookUrl !== null && str_starts_with($webhookUrl, 'https://')) {
            $request['notification_url'] = $webhookUrl;
        }

        $client     = new PreferenceClient();
        $preference = $client->create($request);

        // Con credenciales de prueba APP_USR- (SDK v3), Mercado Pago recomienda usar init_point
        // para mantener login y checkout en el mismo dominio y evitar errores COW00 de sandbox_init_point.
        $useLegacySandboxUrl = $this->config->sandbox
            && str_starts_with(trim($this->config->accessToken), 'TEST-')
            && !empty($preference->sandbox_init_point);

        $checkoutUrl = $useLegacySandboxUrl
            ? (string) $preference->sandbox_init_point
            : (string) ($preference->init_point ?: $preference->sandbox_init_point);

        if ($checkoutUrl === '') {
            throw new \RuntimeException('Mercado Pago no devolvió una URL de checkout válida.');
        }

        return [
            'preference_id' => (string) $preference->id,
            'checkout_url'  => $checkoutUrl,
        ];
    }

    /**
     * Consulta un pago en Mercado Pago para validar su estado real en servidor.
     */
    public function consultarPago(int|string $paymentId): ?array
    {
        if (!$this->isConfigured() || !is_numeric($paymentId) || (int) $paymentId <= 0) {
            return null;
        }

        try {
            $this->bootSdk();
            $client  = new PaymentClient();
            $payment = $client->get((int) $paymentId);

            return [
                'id'                 => (string) ($payment->id ?? $paymentId),
                'status'             => (string) ($payment->status ?? ''),
                'status_detail'      => (string) ($payment->status_detail ?? ''),
                'payment_method_id'  => (string) ($payment->payment_method_id ?? ($payment->payment_type_id ?? '')),
                'transaction_amount' => (float) ($payment->transaction_amount ?? 0),
                'external_reference' => (string) ($payment->external_reference ?? ''),
            ];
        } catch (MPApiException|\Throwable $e) {
            log_message('error', 'Error al consultar pago en Mercado Pago: ' . $e->getMessage());
            return null;
        }
    }

    public function hasWebhookSecret(): bool
    {
        return trim($this->config->webhookSecret) !== '';
    }

    public function verificarFirmaWebhook(?string $xSignature, ?string $xRequestId, string $dataId): bool
    {
        $secret = trim($this->config->webhookSecret);
        if ($secret === '') {
            return true;
        }
        if (empty($xSignature) || $dataId === '') {
            return false;
        }

        $ts = $v1 = '';
        foreach (explode(',', $xSignature) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) === 2) {
                if ($kv[0] === 'ts') {
                    $ts = trim($kv[1]);
                } elseif ($kv[0] === 'v1') {
                    $v1 = trim($kv[1]);
                }
            }
        }
        if ($ts === '' || $v1 === '') {
            return false;
        }

        $manifest = "id:{$dataId};request-id:" . ($xRequestId ?? '') . ";ts:{$ts};";
        $expected = hash_hmac('sha256', $manifest, $secret);
        return hash_equals($expected, strtolower($v1));
    }

    public static function mapearEstadoMP(?string $mpStatus, string $fallback = 'pendiente'): string
    {
        return match (strtolower(trim((string) $mpStatus))) {
            'approved', 'accredited'                         => 'aprobado',
            'rejected', 'cancelled', 'refunded', 'charged_back' => 'rechazado',
            'pending', 'in_process', 'in_mediation', 'authorized' => 'pendiente',
            default                                          => $fallback,
        };
    }
}
