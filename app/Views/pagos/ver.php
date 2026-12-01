<?= view('templates/header', ['pageTitle' => $pageTitle ?? 'Comprobante de Pago | MateriaX']) ?>

<div class="container-md stack-md">
    <nav aria-label="Migas de pan" class="breadcrumb">
        <span class="breadcrumb-item"><a href="<?= site_url('pagos') ?>">Pagos</a></span>
        <span class="breadcrumb-separator" aria-hidden="true">&rsaquo;</span>
        <span class="breadcrumb-item" aria-current="page"><?= esc($pago['codigo_pago']) ?></span>
    </nav>

    <div class="card flex-between">
        <div class="stack-sm">
            <div class="flex-row">
                <span class="badge <?= badge_pago_class($pago['estado'] ?? '') ?>"><?= esc(label_pago_estado($pago['estado'] ?? '')) ?></span>
                <span class="text-mono text-muted">Ref: <?= esc($pago['referencia_externa']) ?></span>
            </div>
            <h1 class="page-title">Comprobante <?= esc($pago['codigo_pago']) ?></h1>
        </div>
        <div class="flex-row">
            <a href="<?= site_url('solicitudes/ver/' . $pago['transaccion_id']) ?>" class="btn btn-secondary">Ver Operación</a>
            <?php if (!empty($certificado['codigo_certificado'])): ?>
                <a href="<?= site_url('certificados/ver/' . $certificado['codigo_certificado']) ?>" class="btn btn-primary">Certificado Ambiental</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid-3">
        <div class="metric-card">
            <span class="metric-card-label">Monto Total</span>
            <div class="metric-card-value text-mono"><?= format_precio($pago['monto']) ?></div>
            <span class="metric-card-sub"><?= esc($pago['moneda'] ?? 'ARS') ?></span>
        </div>
        <div class="metric-card">
            <span class="metric-card-label">ID Pago Mercado Pago</span>
            <div class="metric-card-value text-mono"><?= esc($pago['mp_payment_id'] ?: '—') ?></div>
            <span class="metric-card-sub">Estado MP: <?= esc($pago['mp_status'] ?: 'iniciado') ?></span>
        </div>
        <div class="metric-card">
            <span class="metric-card-label">Fecha de Acreditación</span>
            <div class="metric-card-value"><?= !empty($pago['fecha_pago']) ? date('d/m/Y H:i', strtotime($pago['fecha_pago'])) : 'Pendiente' ?></div>
            <span class="metric-card-sub">Creado: <?= !empty($pago['created_at']) ? date('d/m/Y H:i', strtotime($pago['created_at'])) : '—' ?></span>
        </div>
    </div>

    <div class="grid-2">
        <div class="card stack-sm">
            <h2>Empresa Pagadora (Comprador)</h2>
            <p><strong>Razón Social:</strong> <?= esc($pago['comprador_nombre'] ?? '—') ?></p>
            <p><strong>CUIT:</strong> <span class="text-mono"><?= esc($pago['comprador_cuit'] ?? '—') ?></span></p>
            <p><strong>Correo:</strong> <?= esc($pago['comprador_email'] ?? '—') ?></p>
        </div>
        <div class="card stack-sm">
            <h2>Empresa Receptora (Vendedor)</h2>
            <p><strong>Razón Social:</strong> <?= esc($pago['vendedor_nombre'] ?? '—') ?></p>
            <p><strong>CUIT:</strong> <span class="text-mono"><?= esc($pago['vendedor_cuit'] ?? '—') ?></span></p>
            <p><strong>Correo:</strong> <?= esc($pago['vendedor_email'] ?? '—') ?></p>
        </div>
    </div>

    <div class="card stack-sm">
        <h2>Trazabilidad Técnica Mercado Pago</h2>
        <p><strong>Lote Asociado:</strong> <?= esc($pago['producto_nombre'] ?? 'Lote Industrial') ?> (<?= esc($pago['tipo_polimero'] ?? '') ?>)</p>
        <p><strong>Preference ID:</strong> <span class="text-mono"><?= esc($pago['mp_preference_id'] ?: '—') ?></span></p>
        <p><strong>Merchant Order ID:</strong> <span class="text-mono"><?= esc($pago['mp_merchant_order_id'] ?: '—') ?></span></p>
        <p><strong>Medio de Pago:</strong> <?= esc($pago['metodo_pago'] ?: '—') ?></p>
        <p><strong>Detalle de Estado:</strong> <?= esc($pago['mp_status_detail'] ?: '—') ?></p>
    </div>

    <?php if (!empty($esComprador) && in_array($pago['estado'], ['iniciado', 'rechazado', 'pendiente'], true) && in_array($pago['transaccion_estado'] ?? '', ['solicitada', 'aprobada'], true)): ?>
        <div>
            <form action="<?= site_url('pagos/iniciar/' . $pago['transaccion_id']) ?>" method="POST">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">Reintentar / Completar Pago en Mercado Pago</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<?= view('templates/footer') ?>
