<?= view('templates/header', ['pageTitle' => $pageTitle ?? 'Pagos y Cobros Mercado Pago | MateriaX']) ?>

<div class="container-lg stack-md">
    <nav aria-label="Migas de pan" class="breadcrumb">
        <span class="breadcrumb-item"><a href="<?= site_url('panel') ?>">Mi Panel</a></span>
        <span class="breadcrumb-separator" aria-hidden="true">&rsaquo;</span>
        <span class="breadcrumb-item" aria-current="page">Pagos Mercado Pago</span>
    </nav>

    <div class="page-header flex-between">
        <div>
            <h1 class="page-title">Pagos y Cobros con Mercado Pago</h1>
            <p class="page-sub">Seguimiento de liquidaciones comerciales asociadas a tus operaciones de polímeros.</p>
        </div>
        <div class="flex-row">
            <a href="<?= site_url('solicitudes/enviadas') ?>" class="btn btn-secondary">Mis Compras</a>
            <a href="<?= site_url('solicitudes/recibidas') ?>" class="btn btn-secondary">Solicitudes Recibidas</a>
        </div>
    </div>

    <?php if (empty($mpConfigurado)): ?>
        <div class="alert alert-warning">
            <strong>Integración pendiente de credenciales:</strong> Definí <code>MP_ACCESS_TOKEN</code> con tu token de prueba de Mercado Pago Developers en el archivo <code>.env</code> para habilitar el checkout real.
        </div>
    <?php endif; ?>

    <div class="grid-3">
        <div class="metric-card">
            <span class="metric-card-label">Operaciones Registradas</span>
            <div class="metric-card-value text-mono"><?= (int) ($totalPagos ?? 0) ?></div>
            <span class="metric-card-sub">Intentos de pago vinculados</span>
        </div>
        <div class="metric-card">
            <span class="metric-card-label">Pagos Aprobados</span>
            <div class="metric-card-value text-mono"><?= (int) ($totalAprobados ?? 0) ?></div>
            <span class="metric-card-sub"><?= (int) ($totalPendientes ?? 0) ?> en curso o pendientes</span>
        </div>
        <div class="metric-card">
            <span class="metric-card-label">Monto Liquidado</span>
            <div class="metric-card-value text-mono"><?= format_precio($montoAprobado ?? 0) ?></div>
            <span class="metric-card-sub">Confirmado por Mercado Pago</span>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <h2 class="card-title">Historial de Pagos y Cobros</h2>
            <span class="badge <?= !empty($mpConfigurado) ? 'badge-success' : 'badge-warning' ?>">
                <?= !empty($mpConfigurado) ? 'SDK Mercado Pago Activo' : 'Sin Access Token' ?>
            </span>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Código Pago</th>
                        <th>Operación</th>
                        <th>Lote / Material</th>
                        <th>Rol</th>
                        <th>Contraparte</th>
                        <th>Monto</th>
                        <th>Estado</th>
                        <th>ID Mercado Pago</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($pagos)): ?>
                        <?php foreach ($pagos as $p): ?>
                            <?php
                            $esComprador = ((int) ($p['comprador_id'] ?? 0) === (int) ($userId ?? 0));
                            $contraparte = $esComprador ? ($p['vendedor_nombre'] ?? 'Vendedor') : ($p['comprador_nombre'] ?? 'Comprador');
                            ?>
                            <tr>
                                <td class="text-mono"><strong><?= esc($p['codigo_pago']) ?></strong></td>
                                <td>
                                    <a href="<?= site_url('solicitudes/ver/' . $p['transaccion_id']) ?>">
                                        <strong><?= esc($p['codigo_operacion'] ?? $p['referencia_externa']) ?></strong>
                                    </a>
                                </td>
                                <td>
                                    <?= esc($p['producto_nombre'] ?? 'Lote Industrial') ?>
                                    <?php if (!empty($p['tipo_polimero'])): ?>
                                        <div class="text-muted"><?= esc($p['tipo_polimero']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge badge-secondary"><?= $esComprador ? 'Pago Enviado' : 'Cobro Recibido' ?></span></td>
                                <td><?= esc($contraparte) ?></td>
                                <td class="text-mono"><strong><?= format_precio($p['monto']) ?></strong></td>
                                <td><span class="badge <?= badge_pago_class($p['estado'] ?? '') ?>"><?= esc(label_pago_estado($p['estado'] ?? '')) ?></span></td>
                                <td class="text-mono text-muted"><?= esc($p['mp_payment_id'] ?: ($p['mp_preference_id'] ?: '—')) ?></td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <a href="<?= site_url('pagos/ver/' . $p['id']) ?>" class="btn btn-secondary btn-sm">Comprobante</a>
                                    <?php if ($esComprador && in_array($p['estado'], ['iniciado', 'rechazado', 'pendiente'], true) && in_array($p['transaccion_estado'] ?? '', ['solicitada', 'aprobada'], true)): ?>
                                        <form action="<?= site_url('pagos/iniciar/' . $p['transaccion_id']) ?>" method="POST" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary btn-sm">Pagar</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="empty-state">
                                <p class="empty-state-title">Todavía no hay pagos registrados</p>
                                <p class="empty-state-desc">Cuando inicies el pago de una solicitud de compra desde su detalle, verás aquí el comprobante y el estado reportado por Mercado Pago.</p>
                                <a href="<?= site_url('solicitudes/enviadas') ?>" class="btn btn-primary">Ir a Mis Compras</a>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?= view('templates/footer') ?>
