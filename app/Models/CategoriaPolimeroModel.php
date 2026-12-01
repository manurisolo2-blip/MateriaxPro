<?php

namespace App\Models;

use CodeIgniter\Model;

class CategoriaPolimeroModel extends Model
{
    protected $table         = 'categorias_polimero';
    protected $allowedFields = [
        'codigo_spi', 'sigla', 'nombre_tecnico', 'densidad_g_cm3',
        'temp_fusion_c', 'factor_co2_kg', 'reciclabilidad', 'descripcion_tecnica', 'activo',
    ];
    protected $useTimestamps = false;

    public function getActivas(): array
    {
        if (!$this->db->tableExists($this->table)) {
            return [];
        }

        return $this->where('activo', 1)
            ->orderBy('codigo_spi', 'ASC')
            ->findAll();
    }

    public function resolverCategoriaId(string $tipoPolimero): ?int
    {
        $categorias = $this->getActivas();
        if (empty($categorias)) {
            return null;
        }

        $tipo = strtoupper(trim($tipoPolimero));
        $siglaObjetivo = match (true) {
            str_contains($tipo, 'PET')                                     => 'PET',
            str_contains($tipo, 'PEAD') || str_contains($tipo, 'HDPE')     => 'PEAD',
            str_contains($tipo, 'PEBD') || str_contains($tipo, 'LDPE')     => 'PEBD',
            str_contains($tipo, 'PE') || str_contains($tipo, 'POLIETILENO') => 'PEAD',
            str_contains($tipo, 'PVC')                                     => 'PVC',
            str_contains($tipo, 'PP') || str_contains($tipo, 'POLIPROPILENO') => 'PP',
            str_contains($tipo, 'PS')                                      => 'PS',
            str_contains($tipo, 'ABS')                                     => 'ABS',
            str_contains($tipo, 'PA') || str_contains($tipo, 'NYLON')      => 'PA',
            default                                                        => null,
        };

        if ($siglaObjetivo === null) {
            return null;
        }

        foreach ($categorias as $cat) {
            if (strtoupper((string) ($cat['sigla'] ?? '')) === $siglaObjetivo) {
                return (int) $cat['id'];
            }
        }
        return null;
    }

    public function buscarFactorCO2(string $tipoPolimero, ?int $categoriaId = null): ?float
    {
        if (!$this->db->tableExists($this->table)) {
            return null;
        }

        if ($categoriaId !== null && $categoriaId > 0) {
            $row = $this->find($categoriaId);
            if ($row && isset($row['factor_co2_kg'])) {
                return (float) $row['factor_co2_kg'];
            }
        }

        $resolvedId = $this->resolverCategoriaId($tipoPolimero);
        if ($resolvedId !== null) {
            $row = $this->find($resolvedId);
            if ($row && isset($row['factor_co2_kg'])) {
                return (float) $row['factor_co2_kg'];
            }
        }

        return null;
    }
}
