<?= view('templates/header', ['pageTitle' => $pageTitle ?? 'Catálogo Técnico de Polímeros SPI | MateriaX']) ?>

<div class="container-lg stack-md">
    <nav aria-label="Migas de pan" class="breadcrumb">
        <span class="breadcrumb-item"><a href="<?= site_url('productos') ?>">Mercado</a></span>
        <span class="breadcrumb-separator" aria-hidden="true">&rsaquo;</span>
        <span class="breadcrumb-item" aria-current="page">Catálogo Técnico SPI</span>
    </nav>

    <div class="page-header flex-between">
        <div>
            <h1 class="page-title">Catálogo Técnico de Resinas (Norma SPI)</h1>
            <p class="page-sub">Parámetros físicos, temperatura de fusión y factor de ahorro de CO₂ utilizados en los certificados ISO 14044.</p>
        </div>
        <a href="<?= site_url('productos') ?>" class="btn btn-secondary">Volver al Inventario</a>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Código SPI</th>
                        <th>Sigla</th>
                        <th>Denominación Química</th>
                        <th>Densidad (g/cm³)</th>
                        <th>Fusión (°C)</th>
                        <th>Factor CO₂ (kg/kg)</th>
                        <th>Reciclabilidad</th>
                        <th>Aplicaciones Industriales</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($categorias)): ?>
                        <?php foreach ($categorias as $cat): ?>
                            <tr>
                                <td class="text-mono"><strong>#<?= esc($cat['codigo_spi']) ?></strong></td>
                                <td><span class="badge <?= esc(badge_polimero_class((string) $cat['sigla'])) ?>"><?= esc($cat['sigla']) ?></span></td>
                                <td><strong><?= esc($cat['nombre_tecnico']) ?></strong></td>
                                <td class="text-mono"><?= number_format((float) $cat['densidad_g_cm3'], 3, ',', '.') ?></td>
                                <td class="text-mono"><?= !empty($cat['temp_fusion_c']) ? esc($cat['temp_fusion_c']) . ' °C' : '—' ?></td>
                                <td class="text-mono"><strong><?= number_format((float) $cat['factor_co2_kg'], 2, ',', '.') ?> kg CO₂</strong></td>
                                <td><span class="badge badge-success"><?= esc(ucfirst((string) $cat['reciclabilidad'])) ?></span></td>
                                <td class="text-sec"><?= esc($cat['descripcion_tecnica'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="empty-state">No hay categorías técnicas registradas.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?= view('templates/footer') ?>
