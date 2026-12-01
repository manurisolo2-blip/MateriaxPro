<?= view('templates/header', ['pageTitle' => 'Pago Rechazado | MateriaX']) ?>

<div class="container-md stack-md">
    <nav aria-label="Migas de pan" class="breadcrumb">
        <span class="breadcrumb-item"><a href="<?= site_url('pagos') ?>">Pagos</a></span>
        <span class="breadcrumb-separator" aria-hidden="true">&rsaquo;</span>
        <span class="breadcrumb-item" aria-current="page">Pago Rechazado</span>
    </nav>

    <div class="alert alert-danger">
        <strong>El pago no pudo completarse.</strong> Mercado Pago informó el rechazo o la cancelación del cobro para la operación <strong><?= esc($tx['codigo_operacion'] ?? '') ?></strong>. No se realizaron cargos.
    </div>

    <section class="card stack-md">
        <div class="card-header flex-between">
            <div>
                <h1 class="page-title">Pago Rechazado o Cancelado</h1>
                <p class="page-sub">Registro <?= esc($pago['codigo_pago'] ?? '') ?></p>
            </div>
            <span class="badge badge-danger">Rechazado</span>
        </div>
        <div class="card-body stack-md">
            <div class="stack-sm">
                <p><strong>Operación:</strong> <?= esc($tx['codigo_operacion'] ?? '') ?></p>
                <p><strong>Lote:</strong> <?= esc($tx['producto_nombre'] ?? '') ?></p>
                <p><strong>Monto Total:</strong> <span class="text-mono"><?= format_precio($pago['monto'] ?? ($tx['monto_total'] ?? 0)) ?></span></p>
                <p><strong>Estado reportado:</strong> <span class="text-mono"><?= esc($pago['mp_status'] ?? 'rejected') ?></span></p>
                <?php if (!empty($pago['mp_status_detail'])): ?>
                    <p><strong>Detalle técnico:</strong> <span class="text-mono"><?= esc($pago['mp_status_detail']) ?></span></p>
                <?php endif; ?>
            </div>

            <div class="flex-row">
                <?php if (!empty($esComprador) && in_array($tx['estado'] ?? '', ['solicitada', 'aprobada'], true)): ?>
                    <form action="<?= site_url('pagos/iniciar/' . ($tx['id'] ?? 0)) ?>" method="POST">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary">Reintentar Pago con Mercado Pago</button>
                    </form>
                <?php endif; ?>
                <a href="<?= site_url('solicitudes/ver/' . ($tx['id'] ?? 0)) ?>" class="btn btn-secondary">Volver a la Operación</a>
                <a href="<?= site_url('pagos') ?>" class="btn btn-secondary">Ir a Pagos</a>
            </div>
        </div>
    </section>
</div>

<?= view('templates/footer') ?>
