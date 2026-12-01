<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateHitoFinalSchema extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('usuarios') && !$this->db->fieldExists('localidad_id', 'usuarios')) {
            $this->forge->addColumn('usuarios', [
                'localidad_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
        }

        if (!$this->db->tableExists('plantas_industriales')) {
            $this->forge->addField([
                'id'                       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'empresa_id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'localidad_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'nombre_planta'            => ['type' => 'VARCHAR', 'constraint' => 100],
                'direccion'                => ['type' => 'VARCHAR', 'constraint' => 150],
                'localidad'                => ['type' => 'VARCHAR', 'constraint' => 100],
                'provincia'                => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => 'Córdoba'],
                'coordenadas_gps'          => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
                'posee_bascula'            => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'capacidad_carga_camiones' => ['type' => 'VARCHAR', 'constraint' => 50, 'default' => 'Hasta 45 Ton'],
                'contacto_responsable'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'telefono_planta'          => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'activa'                   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'created_at'               => ['type' => 'DATETIME', 'null' => true],
                'updated_at'               => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('empresa_id');
            $this->forge->createTable('plantas_industriales', true);
        } elseif (!$this->db->fieldExists('localidad_id', 'plantas_industriales')) {
            $this->forge->addColumn('plantas_industriales', [
                'localidad_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
        }

        if (!$this->db->tableExists('categorias_polimero')) {
            $this->forge->addField([
                'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'codigo_spi'          => ['type' => 'INT', 'constraint' => 3],
                'sigla'               => ['type' => 'VARCHAR', 'constraint' => 10, 'unique' => true],
                'nombre_tecnico'      => ['type' => 'VARCHAR', 'constraint' => 100],
                'densidad_g_cm3'      => ['type' => 'DECIMAL', 'constraint' => '5,3'],
                'temp_fusion_c'       => ['type' => 'INT', 'constraint' => 6, 'null' => true],
                'factor_co2_kg'       => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 1.85],
                'reciclabilidad'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'alta'],
                'descripcion_tecnica' => ['type' => 'TEXT', 'null' => true],
                'activo'              => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->createTable('categorias_polimero', true);
        }

        if ($this->db->tableExists('productos')) {
            if (!$this->db->fieldExists('planta_id', 'productos')) {
                $this->forge->addColumn('productos', [
                    'planta_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                ]);
            }
            if (!$this->db->fieldExists('categoria_id', 'productos')) {
                $this->forge->addColumn('productos', [
                    'categoria_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                ]);
            }
        }

        if (!$this->db->tableExists('transacciones')) {
            $this->forge->addField([
                'id'                      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'codigo_operacion'        => ['type' => 'VARCHAR', 'constraint' => 20, 'unique' => true],
                'producto_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'comprador_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'vendedor_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'planta_origen_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'cantidad_kg'             => ['type' => 'DECIMAL', 'constraint' => '10,2'],
                'precio_unitario_pactado' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
                'subtotal'                => ['type' => 'DECIMAL', 'constraint' => '12,2'],
                'costo_flete'             => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
                'monto_total'             => ['type' => 'DECIMAL', 'constraint' => '12,2'],
                'modalidad_retiro'        => ['type' => 'VARCHAR', 'constraint' => 50, 'default' => 'retiro_comprador_planta'],
                'estado'                  => ['type' => 'VARCHAR', 'constraint' => 50, 'default' => 'solicitada'],
                'ticket_balanza_kg'       => ['type' => 'DECIMAL', 'constraint' => '10,2', 'null' => true],
                'numero_remito'           => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
                'observaciones'           => ['type' => 'TEXT', 'null' => true],
                'fecha_solicitud'         => ['type' => 'DATETIME', 'null' => true],
                'fecha_acuerdo'           => ['type' => 'DATETIME', 'null' => true],
                'fecha_despacho'          => ['type' => 'DATETIME', 'null' => true],
                'fecha_cierre'            => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->createTable('transacciones', true);
        }

        if (!$this->db->tableExists('certificados_ambientales')) {
            $this->forge->addField([
                'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'codigo_certificado'   => ['type' => 'VARCHAR', 'constraint' => 40, 'unique' => true],
                'transaccion_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'unique' => true],
                'generadora_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'revalorizadora_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'kg_recuperados'       => ['type' => 'DECIMAL', 'constraint' => '10,2'],
                'co2_evitado_kg'       => ['type' => 'DECIMAL', 'constraint' => '10,2'],
                'mwh_ahorrado'         => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
                'norma_referencia'     => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => 'ISO 14044 / GHG Protocol Alcance 3'],
                'fecha_emision'        => ['type' => 'DATETIME', 'null' => true],
                'firmado_digitalmente' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->createTable('certificados_ambientales', true);
        }

        if (!$this->db->tableExists('mensajes_negociacion')) {
            $this->forge->addField([
                'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'producto_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'transaccion_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'emisor_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'receptor_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'mensaje'        => ['type' => 'TEXT'],
                'leido'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'fecha_lectura'  => ['type' => 'DATETIME', 'null' => true],
                'created_at'     => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->createTable('mensajes_negociacion', true);
        }

        if (!$this->db->tableExists('auditoria_estados_lote')) {
            $this->forge->addField([
                'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'producto_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'usuario_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'estado_anterior' => ['type' => 'VARCHAR', 'constraint' => 30],
                'estado_nuevo'    => ['type' => 'VARCHAR', 'constraint' => 30],
                'motivo'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'ip_address'      => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('producto_id');
            $this->forge->createTable('auditoria_estados_lote', true);
        }

        if (!$this->db->tableExists('pagos')) {
            $this->forge->addField([
                'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'codigo_pago'          => ['type' => 'VARCHAR', 'constraint' => 30, 'unique' => true],
                'transaccion_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'comprador_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'vendedor_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'mp_preference_id'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'mp_payment_id'        => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
                'mp_merchant_order_id' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
                'referencia_externa'   => ['type' => 'VARCHAR', 'constraint' => 40],
                'monto'                => ['type' => 'DECIMAL', 'constraint' => '12,2'],
                'moneda'               => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'ARS'],
                'estado'               => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'iniciado'],
                'mp_status'            => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'mp_status_detail'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'metodo_pago'          => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'fecha_pago'           => ['type' => 'DATETIME', 'null' => true],
                'created_at'           => ['type' => 'DATETIME', 'null' => true],
                'updated_at'           => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('transaccion_id');
            $this->forge->addKey('comprador_id');
            $this->forge->addKey('vendedor_id');
            $this->forge->addKey('mp_payment_id');
            $this->forge->addKey('estado');
            $this->forge->createTable('pagos', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('pagos', true);
        $this->forge->dropTable('auditoria_estados_lote', true);
    }
}
