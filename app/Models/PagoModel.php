<?php

namespace App\Models;

use CodeIgniter\Model;

class PagoModel extends Model
{
    protected $table         = 'pagos';
    protected $allowedFields = [
        'codigo_pago', 'transaccion_id', 'comprador_id', 'vendedor_id',
        'mp_preference_id', 'mp_payment_id', 'mp_merchant_order_id',
        'referencia_externa', 'monto', 'moneda', 'estado',
        'mp_status', 'mp_status_detail', 'metodo_pago', 'fecha_pago',
    ];
    protected $useTimestamps = true;

    protected $validationRules = [
        'codigo_pago'        => 'required|max_length[30]',
        'transaccion_id'     => 'required|is_natural_no_zero',
        'comprador_id'       => 'required|is_natural_no_zero',
        'vendedor_id'        => 'required|is_natural_no_zero',
        'referencia_externa' => 'required|max_length[40]',
        'monto'              => 'required|numeric|greater_than[0]',
        'estado'             => 'required|in_list[iniciado,aprobado,pendiente,rechazado,cancelado]',
    ];

    public function generarCodigoPago(): string
    {
        $anio = date('Y');
        do {
            $codigo = "PAY-{$anio}-" . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        } while ($this->where('codigo_pago', $codigo)->first() !== null);

        return $codigo;
    }

    private function baseJoinQuery()
    {
        return $this->select(
            'pagos.*, t.codigo_operacion, t.cantidad_kg, t.modalidad_retiro, t.estado AS transaccion_estado,
             p.id AS producto_id, p.nombre AS producto_nombre, p.tipo_polimero,
             c.nombre AS comprador_nombre, c.email AS comprador_email, c.cuit AS comprador_cuit,
             v.nombre AS vendedor_nombre, v.email AS vendedor_email, v.cuit AS vendedor_cuit'
        )
            ->join('transacciones t', 't.id = pagos.transaccion_id', 'left')
            ->join('productos p', 'p.id = t.producto_id', 'left')
            ->join('usuarios c', 'c.id = pagos.comprador_id', 'left')
            ->join('usuarios v', 'v.id = pagos.vendedor_id', 'left');
    }

    public function getPagosPorUsuario(int $userId): array
    {
        if (!$this->db->tableExists($this->table)) {
            return [];
        }

        return $this->baseJoinQuery()
            ->groupStart()
                ->where('pagos.comprador_id', $userId)
                ->orWhere('pagos.vendedor_id', $userId)
            ->groupEnd()
            ->orderBy('pagos.id', 'DESC')
            ->findAll();
    }

    public function getTodosLosPagos(): array
    {
        if (!$this->db->tableExists($this->table)) {
            return [];
        }

        return $this->baseJoinQuery()
            ->orderBy('pagos.id', 'DESC')
            ->findAll();
    }

    public function getDetallePago(int $id): ?array
    {
        if (!$this->db->tableExists($this->table)) {
            return null;
        }

        return $this->baseJoinQuery()
            ->where('pagos.id', $id)
            ->first();
    }

    public function getUltimoPagoTransaccion(int $transaccionId): ?array
    {
        if (!$this->db->tableExists($this->table)) {
            return null;
        }

        return $this->where('transaccion_id', $transaccionId)
            ->orderBy('id', 'DESC')
            ->first();
    }

    public function tienePagoAprobado(int $transaccionId): bool
    {
        if (!$this->db->tableExists($this->table)) {
            return false;
        }

        return $this->where(['transaccion_id' => $transaccionId, 'estado' => 'aprobado'])->first() !== null;
    }

    public function getMapaPagosPorTransacciones(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($v) => $v > 0)));
        if (empty($ids) || !$this->db->tableExists($this->table)) {
            return [];
        }

        $rows = $this->whereIn('transaccion_id', $ids)
            ->orderBy('id', 'DESC')
            ->findAll();

        $mapa = [];
        foreach ($rows as $row) {
            $tid = (int) $row['transaccion_id'];
            if (!isset($mapa[$tid]) || ($row['estado'] === 'aprobado' && $mapa[$tid]['estado'] !== 'aprobado')) {
                $mapa[$tid] = $row;
            }
        }
        return $mapa;
    }
}
