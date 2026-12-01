<?php

namespace App\Models;

use CodeIgniter\Model;

class AuditoriaLoteModel extends Model
{
    protected $table         = 'auditoria_estados_lote';
    protected $allowedFields = [
        'producto_id', 'usuario_id', 'estado_anterior', 'estado_nuevo',
        'motivo', 'ip_address', 'created_at',
    ];
    protected $useTimestamps = false;

    public function registrarCambio(
        int $productoId,
        int $usuarioId,
        string $estadoAnterior,
        string $estadoNuevo,
        string $motivo = '',
        ?string $ip = null
    ): void {
        if ($productoId <= 0 || $usuarioId <= 0) {
            return;
        }

        try {
            if (!$this->db->tableExists($this->table)) {
                return;
            }
            $this->insert([
                'producto_id'     => $productoId,
                'usuario_id'      => $usuarioId,
                'estado_anterior' => substr(trim($estadoAnterior), 0, 30),
                'estado_nuevo'    => substr(trim($estadoNuevo), 0, 30),
                'motivo'          => substr(trim($motivo), 0, 255),
                'ip_address'      => $ip ? substr($ip, 0, 45) : null,
                'created_at'      => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            // No interrumpir operaciones comerciales si el log auxiliar no está disponible en pruebas aisladas
        }
    }

    public function getHistorialProducto(int $productoId): array
    {
        if ($productoId <= 0 || !$this->db->tableExists($this->table)) {
            return [];
        }

        return $this->select('auditoria_estados_lote.*, usuarios.nombre AS usuario_nombre')
            ->join('usuarios', 'usuarios.id = auditoria_estados_lote.usuario_id', 'left')
            ->where('auditoria_estados_lote.producto_id', $productoId)
            ->orderBy('auditoria_estados_lote.id', 'DESC')
            ->findAll();
    }
}
