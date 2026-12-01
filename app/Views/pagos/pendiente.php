<?= view('templates/header', ['pageTitle' => 'Pago Pendiente | MateriaX']) ?>

<div class="container-md stack-md">
    <nav aria-label="Migas de pan" class="breadcrumb">
        <span class="breadcrumb-item"><a href="<?= site_url('pagos') ?>">Pagos</a></span>
        <span class="breadcrumb-separator" aria-hidden="true">&rsaquo;</span>
        <span class="breadcrumb-item" aria-current="page">Pago Pendiente</span>
    </nav>

    <div class="alert alert-warning">
        <strong>Pago pendiente de acreditación.</strong> Tu intento de pago para la operación <strong><?= esc($tx['codigo_operacion'] ?? '') ?></strong> quedó registrado y se confirmará automáticamente cuando Mercado Pago acredite los fondos.
    </div>

    <section class="card stack-md">
        <div class="card-header flex-between">
            <div>
                <h1 class="page-title">Pago en Proceso de Acreditación</h1>
                <p class="page-sub">Registro <?= esc($pago['codigo_pago'] ?? '') ?></p>
            </div>
            <span class="badge badge-warning">Pendiente</span>
        </div>
        <div class="card-body stack-md">
            <div class="stack-sm">
                <p><strong>Operación:</strong> <?= esc($tx['codigo_operacion'] ?? '') ?></p>
                <p><strong>Lote:</strong> <?= esc($tx['producto_nombre'] ?? '') ?></p>
                <p><strong>Monto:</strong> <span class="text-mono"><?= format_precio($pago['monto'] ?? ($tx['monto_total'] ?? 0)) ?></span></p>
                <p><strong>ID Pago Mercado Pago:</strong> <span class="text-mono"><?= esc($pago['mp_payment_id'] ?: 'Pendiente de asignación') ?></span></p>
                <p><strong>Estado reportado:</strong> <span class="text-mono"><?= esc($pago['mp_status'] ?? 'pending') ?></span></p>
            </div>

            <div class="flex-row">
                <a href="<?= site_url('pagos/ver/' . ($pago['id'] ?? 0)) ?>" class="btn btn-primary">Ver Detalle del Pago</a>
                <a href="<?= site_url('solicitudes/ver/' . ($tx['id'] ?? 0)) ?>" class="btn btn-secondary">Volver a la Operación</a>
                <a href="<?= site_url('pagos') ?>" class="btn btn-secondary">Historial de Pagos</a>
            </div>
        </div>
    </section>
</div>

<?= view('templates/footer') ?>
