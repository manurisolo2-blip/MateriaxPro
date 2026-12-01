<?php

namespace App\Controllers;

use App\Libraries\MercadoPagoService;
use App\Models\{AuditoriaLoteModel, CertificadoModel, PagoModel, ProductoModel, TransaccionModel};
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use MercadoPago\Exceptions\MPApiException;

class Pagos extends BaseController
{
    protected PagoModel $pagoModel;
    protected TransaccionModel $transaccionModel;
    protected ProductoModel $productoModel;
    protected CertificadoModel $certificadoModel;
    protected AuditoriaLoteModel $auditoriaModel;
    protected MercadoPagoService $mpService;

    public function __construct()
    {
        $this->pagoModel        = new PagoModel();
        $this->transaccionModel = new TransaccionModel();
        $this->productoModel    = new ProductoModel();
        $this->certificadoModel = new CertificadoModel();
        $this->auditoriaModel   = new AuditoriaLoteModel();
        $this->mpService        = new MercadoPagoService();
    }

    public function index()
    {
        $userId = $this->userId();
        $pagos  = $this->isAdmin()
            ? $this->pagoModel->getTodosLosPagos()
            : $this->pagoModel->getPagosPorUsuario($userId);

        $aprobados    = array_filter($pagos, static fn ($p) => ($p['estado'] ?? '') === 'aprobado');
        $pendientes   = array_filter($pagos, static fn ($p) => in_array($p['estado'] ?? '', ['iniciado', 'pendiente'], true));
        $montoTotalOk = array_sum(array_map(static fn ($p) => (float) ($p['monto'] ?? 0), $aprobados));

        return view('pagos/index', [
            'pageTitle'     => 'Pagos y Cobros Mercado Pago | MateriaX',
            'pagos'         => $pagos,
            'userId'        => $userId,
            'totalPagos'    => count($pagos),
            'totalAprobados'=> count($aprobados),
            'totalPendientes'=> count($pendientes),
            'montoAprobado' => $montoTotalOk,
            'mpConfigurado' => $this->mpService->isConfigured(),
        ]);
    }

    public function iniciar($transaccionId = null): RedirectResponse
    {
        $trx = $this->validarTransaccion($transaccionId);
        if ($trx instanceof RedirectResponse) {
            return $trx;
        }

        $userId = $this->userId();
        if ((int) $trx['comprador_id'] !== $userId) {
            return redirect()->to(site_url("solicitudes/ver/{$trx['id']}"))
                ->with('error', 'Solo la empresa compradora titular de la operación puede iniciar el pago.');
        }

        if ($trx['estado'] !== 'aprobada') {
            $mensajeEstado = $trx['estado'] === 'solicitada'
                ? 'El vendedor debe confirmar y aprobar la solicitud antes de habilitar el pago.'
                : "Esta operación no admite pagos en su estado actual ({$trx['estado']}).";
            return redirect()->to(site_url("solicitudes/ver/{$trx['id']}"))
                ->with('error', $mensajeEstado);
        }

        if ($this->pagoModel->tienePagoAprobado((int) $trx['id'])) {
            return redirect()->to(site_url("solicitudes/ver/{$trx['id']}"))
                ->with('success', 'Esta operación ya cuenta con un pago aprobado registrado.');
        }

        $monto = round((float) ($trx['monto_total'] ?? 0), 2);
        if ($monto <= 0) {
            return redirect()->to(site_url("solicitudes/ver/{$trx['id']}"))
                ->with('error', 'El monto total de la operación debe ser mayor a $0 para procesar el cobro.');
        }

        if (!$this->mpService->isConfigured()) {
            return redirect()->to(site_url("solicitudes/ver/{$trx['id']}"))
                ->with('error', 'Falta configurar MP_ACCESS_TOKEN en el archivo .env para conectar con Mercado Pago.');
        }

        $backUrls = [
            'success' => site_url("pagos/aprobado/{$trx['id']}"),
            'failure' => site_url("pagos/rechazado/{$trx['id']}"),
            'pending' => site_url("pagos/pendiente/{$trx['id']}"),
        ];
        $webhookUrl = site_url('pagos/webhook');

        try {
            $pref = $this->mpService->crearPreferencia($trx, $backUrls, $webhookUrl);
        } catch (MPApiException $e) {
            $apiBody = $e->getApiResponse()->getContent();
            log_message('error', 'Error API Mercado Pago al crear preferencia: ' . json_encode($apiBody));
            return redirect()->to(site_url("solicitudes/ver/{$trx['id']}"))
                ->with('error', 'Mercado Pago rechazó la creación del checkout. Verifica las credenciales de prueba en .env y los datos de la operación.');
        } catch (\Throwable $e) {
            log_message('error', 'Error al iniciar pago en Mercado Pago: ' . $e->getMessage());
            return redirect()->to(site_url("solicitudes/ver/{$trx['id']}"))
                ->with('error', 'No se pudo conectar con Mercado Pago en este momento. Intentá nuevamente.');
        }

        $this->pagoModel->insert([
            'codigo_pago'        => $this->pagoModel->generarCodigoPago(),
            'transaccion_id'     => (int) $trx['id'],
            'comprador_id'       => (int) $trx['comprador_id'],
            'vendedor_id'        => (int) $trx['vendedor_id'],
            'mp_preference_id'   => $pref['preference_id'],
            'referencia_externa' => (string) $trx['codigo_operacion'],
            'monto'              => $monto,
            'moneda'             => 'ARS',
            'estado'             => 'iniciado',
            'mp_status'          => 'iniciado',
        ]);

        return redirect()->to($pref['checkout_url']);
    }

    public function aprobado($transaccionId = null)
    {
        return $this->procesarRetorno($transaccionId, 'aprobado');
    }

    public function rechazado($transaccionId = null)
    {
        return $this->procesarRetorno($transaccionId, 'rechazado');
    }

    public function pendiente($transaccionId = null)
    {
        return $this->procesarRetorno($transaccionId, 'pendiente');
    }

    public function ver($id = null)
    {
        if (empty($id) || !is_numeric($id) || !($pago = $this->pagoModel->getDetallePago((int) $id))) {
            throw PageNotFoundException::forPageNotFound('Comprobante de pago no encontrado.');
        }

        $userId = $this->userId();
        if ((int) $pago['comprador_id'] !== $userId && (int) $pago['vendedor_id'] !== $userId && !$this->isAdmin()) {
            return redirect()->to(site_url('pagos'))
                ->with('error', 'Acceso denegado: no formas parte de este pago.');
        }

        $cert = $this->certificadoModel->where('transaccion_id', (int) $pago['transaccion_id'])->first();

        return view('pagos/ver', [
            'pageTitle'   => "Comprobante {$pago['codigo_pago']} | MateriaX",
            'pago'        => $pago,
            'certificado' => $cert,
            'esComprador' => ((int) $pago['comprador_id'] === $userId),
        ]);
    }

    public function webhook()
    {
        $payload   = $this->request->getJSON(true) ?: [];
        $paymentId = $payload['data']['id']
            ?? $payload['id']
            ?? $this->request->getGet('data_id')
            ?? $this->request->getGet('id');

        if (empty($paymentId) || !is_numeric($paymentId)) {
            return $this->noStoreJson(['status' => 'ignored', 'reason' => 'missing_payment_id'], 200);
        }

        if (!$this->mpService->verificarFirmaWebhook(
            $this->request->getHeaderLine('x-signature'),
            $this->request->getHeaderLine('x-request-id'),
            (string) $paymentId
        )) {
            return $this->noStoreJson(['status' => 'error', 'reason' => 'invalid_signature'], 401);
        }

        $info = $this->mpService->consultarPago($paymentId);
        if (!$info) {
            return $this->noStoreJson(['status' => 'ignored', 'reason' => 'payment_unavailable'], 200);
        }

        $pago = null;
        if (!empty($info['external_reference'])) {
            $pago = $this->pagoModel->where('referencia_externa', $info['external_reference'])->orderBy('id', 'DESC')->first();
        }
        if (!$pago) {
            $pago = $this->pagoModel->where('mp_payment_id', (string) $paymentId)->orderBy('id', 'DESC')->first();
        }
        if (!$pago) {
            return $this->noStoreJson(['status' => 'ignored', 'reason' => 'pago_not_found'], 200);
        }

        $trx = $this->transaccionModel->find((int) $pago['transaccion_id']);
        $estado = MercadoPagoService::mapearEstadoMP($info['status'] ?? null, (string) ($pago['estado'] ?? 'pendiente'));
        $extraUpdate = [
            'mp_payment_id'    => (string) $paymentId,
            'mp_status'        => $info['status'] ?? $estado,
            'mp_status_detail' => $info['status_detail'] ?? '',
            'metodo_pago'      => $info['payment_method_id'] ?? '',
        ];

        if ($estado === 'aprobado' && (!$trx || !$this->pagoVerificadoContraTransaccion($info, $trx))) {
            $estado                          = 'rechazado';
            $extraUpdate['mp_status']        = 'verification_mismatch';
            $extraUpdate['mp_status_detail'] = 'Los datos verificados en Mercado Pago no coinciden con la operación.';
        }

        $this->actualizarRegistroPago((int) $pago['id'], $estado, $extraUpdate);

        if ($estado === 'aprobado' && $trx) {
            $this->aplicarCierrePorPagoAprobado($trx, (int) $pago['comprador_id']);
        }

        return $this->noStoreJson(['status' => 'ok', 'estado' => $estado], 200);
    }

    protected function procesarRetorno($transaccionId, string $rutaEsperada)
    {
        $trx = $this->validarTransaccion($transaccionId);
        if ($trx instanceof RedirectResponse) {
            return $trx;
        }

        $userId = $this->userId();
        if ((int) $trx['comprador_id'] !== $userId && (int) $trx['vendedor_id'] !== $userId && !$this->isAdmin()) {
            return redirect()->to(site_url('pagos'))
                ->with('error', 'Acceso denegado: no formas parte de esta operación.');
        }

        $paymentId       = trim((string) ($this->request->getGet('payment_id') ?? $this->request->getGet('collection_id') ?? ''));
        $rawStatus       = trim((string) ($this->request->getGet('status') ?? $this->request->getGet('collection_status') ?? ''));
        $preferenceId    = trim((string) ($this->request->getGet('preference_id') ?? ''));
        $merchantOrderId = trim((string) ($this->request->getGet('merchant_order_id') ?? ''));
        $paymentType     = trim((string) ($this->request->getGet('payment_type') ?? ''));

        $mpInfo = null;
        if ($paymentId !== '' && is_numeric($paymentId) && $this->mpService->isConfigured()) {
            $mpInfo = $this->mpService->consultarPago($paymentId);
        }

        $mpStatus     = (string) ($mpInfo['status'] ?? ($rawStatus !== '' ? $rawStatus : $rutaEsperada));
        $statusDetail = (string) ($mpInfo['status_detail'] ?? '');
        $metodoPago   = (string) ($mpInfo['payment_method_id'] ?? $paymentType);
        $estadoFinal  = MercadoPagoService::mapearEstadoMP($mpStatus, $rutaEsperada);

        // Blindaje anti-spoofing: si el SDK está activo y se intenta aprobar, exigir verificación real de Mercado Pago
        if ($this->mpService->isConfigured() && $estadoFinal === 'aprobado') {
            if ($mpInfo === null) {
                $estadoFinal  = 'pendiente';
                $mpStatus     = 'unverified';
                $statusDetail = 'No se pudo verificar el pago contra la API de Mercado Pago.';
            } elseif (!$this->pagoVerificadoContraTransaccion($mpInfo, $trx)) {
                $estadoFinal  = 'rechazado';
                $mpStatus     = 'verification_mismatch';
                $statusDetail = 'Los datos verificados en Mercado Pago no coinciden con la operación.';
            }
        }

        $pagoExistente = null;
        if ($preferenceId !== '') {
            $pagoExistente = $this->pagoModel
                ->where(['transaccion_id' => (int) $trx['id'], 'mp_preference_id' => $preferenceId])
                ->orderBy('id', 'DESC')
                ->first();
        }
        if (!$pagoExistente) {
            $pagoExistente = $this->pagoModel->getUltimoPagoTransaccion((int) $trx['id']);
        }

        $datosUpdate = [
            'mp_preference_id'     => $preferenceId !== '' ? $preferenceId : ($pagoExistente['mp_preference_id'] ?? null),
            'mp_payment_id'        => $paymentId !== '' ? $paymentId : ($pagoExistente['mp_payment_id'] ?? null),
            'mp_merchant_order_id' => $merchantOrderId !== '' ? $merchantOrderId : ($pagoExistente['mp_merchant_order_id'] ?? null),
            'mp_status'            => $mpStatus,
            'mp_status_detail'     => $statusDetail,
            'metodo_pago'          => $metodoPago,
        ];

        if ($pagoExistente) {
            // No degradar un pago ya aprobado si el usuario vuelve a abrir una URL de retorno vieja
            if ($pagoExistente['estado'] === 'aprobado' && $estadoFinal !== 'aprobado') {
                $estadoFinal = 'aprobado';
            } else {
                $this->actualizarRegistroPago((int) $pagoExistente['id'], $estadoFinal, $datosUpdate);
            }
            $pagoId = (int) $pagoExistente['id'];
        } else {
            $pagoId = (int) $this->pagoModel->insert(array_merge($datosUpdate, [
                'codigo_pago'        => $this->pagoModel->generarCodigoPago(),
                'transaccion_id'     => (int) $trx['id'],
                'comprador_id'       => (int) $trx['comprador_id'],
                'vendedor_id'        => (int) $trx['vendedor_id'],
                'referencia_externa' => (string) $trx['codigo_operacion'],
                'monto'              => round((float) ($trx['monto_total'] ?? 0), 2),
                'moneda'             => 'ARS',
                'estado'             => $estadoFinal,
                'fecha_pago'         => $estadoFinal === 'aprobado' ? date('Y-m-d H:i:s') : null,
            ]));
        }

        if ($estadoFinal === 'aprobado') {
            $this->aplicarCierrePorPagoAprobado($trx, (int) $trx['comprador_id']);
        }

        $pago        = $this->pagoModel->getDetallePago($pagoId) ?? $this->pagoModel->find($pagoId);
        $certificado = $this->certificadoModel->where('transaccion_id', (int) $trx['id'])->first();
        $vista       = in_array($estadoFinal, ['aprobado', 'rechazado', 'pendiente'], true) ? $estadoFinal : $rutaEsperada;

        return view("pagos/{$vista}", [
            'pageTitle'     => 'Resultado de Pago Mercado Pago | MateriaX',
            'pago'          => $pago,
            'tx'            => $this->transaccionModel->getDetalleTransaccion((int) $trx['id']) ?? $trx,
            'certificado'   => $certificado,
            'esComprador'   => ((int) $trx['comprador_id'] === $userId),
            'mpConfigurado' => $this->mpService->isConfigured(),
        ]);
    }

    protected function actualizarRegistroPago(int $pagoId, string $estado, array $extra): void
    {
        $payload = array_merge($extra, ['estado' => $estado]);
        if ($estado === 'aprobado') {
            $payload['fecha_pago'] = date('Y-m-d H:i:s');
        }
        $this->pagoModel->update($pagoId, $payload);
    }

    protected function aplicarCierrePorPagoAprobado(array $trx, int $actorUserId): void
    {
        $now               = date('Y-m-d H:i:s');
        $teniaFechaAcuerdo = !empty($trx['fecha_acuerdo']);
        $trxUpdate         = ['estado' => 'completada', 'fecha_cierre' => $now];
        if (!$teniaFechaAcuerdo) {
            $trxUpdate['fecha_acuerdo'] = $now;
        }
        $this->transaccionModel->update((int) $trx['id'], $trxUpdate);

        $producto = $this->productoModel->find((int) $trx['producto_id']);
        if ($producto && ($producto['estado'] ?? '') !== 'Vendido') {
            $estadoAnterior = (string) ($producto['estado'] ?? 'Disponible');
            $hasDispCol     = $this->productoModel->db->fieldExists('cantidad_disp_kg', 'productos');
            $otrasAprobadas = $this->transaccionModel
                ->where('producto_id', (int) $producto['id'])
                ->where('estado', 'aprobada')
                ->where('id !=', (int) $trx['id'])
                ->countAllResults();

            if ($estadoAnterior === 'Reservado') {
                if ($otrasAprobadas === 0) {
                    $prodUpdate = ['estado' => 'Vendido'];
                    if ($hasDispCol) {
                        $prodUpdate['cantidad_disp_kg'] = 0;
                    }
                    $this->productoModel->update((int) $producto['id'], $prodUpdate);
                    $this->auditoriaModel->registrarCambio(
                        (int) $producto['id'],
                        $actorUserId,
                        $estadoAnterior,
                        'Vendido',
                        "Pago aprobado en Mercado Pago para operación {$trx['codigo_operacion']}",
                        $this->request?->getIPAddress()
                    );
                } else {
                    $this->auditoriaModel->registrarCambio(
                        (int) $producto['id'],
                        $actorUserId,
                        $estadoAnterior,
                        'Reservado',
                        "Pago aprobado en Mercado Pago para {$trx['codigo_operacion']}; restan operaciones aprobadas pendientes de pago",
                        $this->request?->getIPAddress()
                    );
                }
            } elseif ($estadoAnterior === 'Disponible' && $teniaFechaAcuerdo) {
                $this->auditoriaModel->registrarCambio(
                    (int) $producto['id'],
                    $actorUserId,
                    'Disponible',
                    'Disponible',
                    'Pago aprobado en Mercado Pago por ' . format_kg($trx['cantidad_kg'] ?? 0) . " ({$trx['codigo_operacion']}). Remanente disponible: " . format_kg($producto['cantidad_kg'] ?? 0),
                    $this->request?->getIPAddress()
                );
            } else {
                $stockActual = round((float) ($producto['cantidad_kg'] ?? 0), 2);
                $vendidoKg   = round((float) ($trx['cantidad_kg'] ?? 0), 2);
                $restante    = round($stockActual - $vendidoKg, 2);

                if ($restante > 0.009) {
                    $prodUpdate = ['cantidad_kg' => $restante, 'estado' => 'Disponible'];
                    if ($hasDispCol) {
                        $prodUpdate['cantidad_disp_kg'] = $restante;
                    }
                    $this->productoModel->update((int) $producto['id'], $prodUpdate);
                    $this->auditoriaModel->registrarCambio(
                        (int) $producto['id'],
                        $actorUserId,
                        $estadoAnterior,
                        'Disponible',
                        'Pago aprobado en Mercado Pago por ' . format_kg($vendidoKg) . " ({$trx['codigo_operacion']}). Remanente disponible: " . format_kg($restante),
                        $this->request?->getIPAddress()
                    );
                } else {
                    $prodUpdate = ['estado' => 'Vendido'];
                    if ($hasDispCol) {
                        $prodUpdate['cantidad_disp_kg'] = 0;
                    }
                    $this->productoModel->update((int) $producto['id'], $prodUpdate);
                    $this->auditoriaModel->registrarCambio(
                        (int) $producto['id'],
                        $actorUserId,
                        $estadoAnterior,
                        'Vendido',
                        "Pago aprobado en Mercado Pago para operación {$trx['codigo_operacion']}",
                        $this->request?->getIPAddress()
                    );
                }
            }
        }

        $this->certificadoModel->emitirParaTransaccion(
            array_merge($trx, ['estado' => 'completada']),
            $producto ?? []
        );
    }

    protected function pagoVerificadoContraTransaccion(array $mpInfo, array $trx): bool
    {
        if (MercadoPagoService::mapearEstadoMP($mpInfo['status'] ?? null, 'rechazado') !== 'aprobado') {
            return false;
        }
        $extRef = (string) ($mpInfo['external_reference'] ?? '');
        if ($extRef === '' || $extRef !== (string) ($trx['codigo_operacion'] ?? '')) {
            return false;
        }
        $montoPago  = (float) ($mpInfo['transaction_amount'] ?? 0);
        $montoTotal = (float) ($trx['monto_total'] ?? 0);

        return $montoPago > 0 && abs($montoPago - $montoTotal) <= 1.0;
    }

    protected function validarTransaccion($id): array|RedirectResponse
    {
        if (empty($id) || !is_numeric($id)) {
            throw PageNotFoundException::forPageNotFound('Identificador de operación inválido.');
        }
        $trx = $this->transaccionModel->getDetalleTransaccion((int) $id);
        if (!$trx) {
            throw PageNotFoundException::forPageNotFound('Operación comercial no encontrada.');
        }
        return $trx;
    }
}
