<?= view('templates/header', ['pageTitle' => 'Pago Aprobado | MateriaX']) ?>

<div class="container-md stack-md">
    <nav aria-label="Migas de pan" class="breadcrumb">
        <span class="breadcrumb-item"><a href="<?= site_url('pagos') ?>">Pagos</a></span>
        <span class="breadcrumb-separator" aria-hidden="true">&rsaquo;</span>
        <span class="breadcrumb-item" aria-current="page">Pago Aprobado</span>
    </nav>

    <div class="alert alert-success">
        <strong>Pago aprobado y registrado correctamente.</strong> La operación <strong><?= esc($tx['codigo_operacion'] ?? '') ?></strong> quedó completada y el lote pasó a estado Vendido.
    </div>

    <section class="card stack-md">
        <div class="card-header flex-between">
            <div>
                <h1 class="page-title">Confirmación de Pago</h1>
                <p class="page-sub">Comprobante <?= esc($pago['codigo_pago'] ?? '') ?></p>
            </div>
            <span class="badge badge-success">Aprobado</span>
        </div>
        <div class="card-body stack-md">
            <div class="grid-3">
                <div class="metric-card">
                    <span class="metric-card-label">Monto Pagado</span>
                    <div class="metric-card-value text-mono"><?= format_precio($pago['monto'] ?? ($tx['monto_total'] ?? 0)) ?></div>
                </div>
                <div class="metric-card">
                    <span class="metric-card-label">ID Mercado Pago</span>
                    <div class="metric-card-value text-mono"><?= esc($pago['mp_payment_id'] ?: 'Sandbox') ?></div>
                </div>
                <div class="metric-card">
                    <span class="metric-card-label">Medio de Pago</span>
                    <div class="metric-card-value"><?= esc(strtoupper((string) ($pago['metodo_pago'] ?: 'Mercado Pago'))) ?></div>
                </div>
            </div>

            <div class="stack-sm">
                <p><strong>Operación:</strong> <?= esc($tx['codigo_operacion'] ?? '') ?></p>
                <p><strong>Lote Adquirido:</strong> <?= esc($tx['producto_nombre'] ?? '') ?> (<?= format_kg($tx['cantidad_kg'] ?? 0) ?>)</p>
                <p><strong>Empresa Vendedora:</strong> <?= esc($tx['vendedor_nombre'] ?? '') ?></p>
                <p><strong>Estado Mercado Pago:</strong> <span class="text-mono"><?= esc($pago['mp_status'] ?? 'approved') ?></span></p>
            </div>

            <div class="flex-row">
                <a href="<?= site_url('pagos/ver/' . ($pago['id'] ?? 0)) ?>" class="btn btn-primary">Ver Comprobante Completo</a>
                <?php if (!empty($certificado['codigo_certificado'])): ?>
                    <a href="<?= site_url('certificados/ver/' . $certificado['codigo_certificado']) ?>" class="btn btn-secondary">Ver Certificado Ambiental</a>
                <?php endif; ?>
                <a href="<?= site_url('solicitudes/ver/' . ($tx['id'] ?? 0)) ?>" class="btn btn-secondary">Volver a la Operación</a>
            </div>
        </div>
    </section>
</div>

<?= view('templates/footer') ?>
