<?php

namespace App\Controllers;

use App\Models\{AuditoriaLoteModel, CategoriaPolimeroModel, MensajeModel, PlantaModel, ProductoModel};
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class Productos extends BaseController
{
    protected ?ProductoModel $productoModel = null;
    protected ?PlantaModel $plantaModel = null;

    protected array $rules = [
        'nombre'          => 'required|min_length[3]|max_length[150]',
        'tipo_polimero'   => 'required|max_length[50]',
        'cantidad_kg'     => 'required|numeric|greater_than[0]|less_than_equal_to[10000000]',
        'precio_unitario' => 'required|numeric|greater_than_equal_to[0]|less_than_equal_to[100000000]',
        'ubicacion'       => 'required|min_length[2]|max_length[100]',
        'estado'          => 'required|in_list[Disponible,Reservado,Vendido]',
        'planta_id'       => 'permit_empty|is_natural_no_zero',
    ];

    protected function getProductoModel(): ProductoModel
    {
        return $this->productoModel ??= new ProductoModel();
    }

    protected function getPlantaModel(): PlantaModel
    {
        return $this->plantaModel ??= new PlantaModel();
    }

    public function index()
    {
        $tipoPolimero = mb_substr(trim((string) $this->request->getGet('polimero')), 0, 50);
        $busqueda     = mb_substr(trim((string) $this->request->getGet('q')), 0, 100);

        $b = $this->getProductoModel()->select(
            'productos.*, usuarios.nombre as empresa_nombre, usuarios.email as empresa_email,
             usuarios.telefono as empresa_telefono, plantas_industriales.nombre_planta'
        )
            ->join('usuarios', 'usuarios.id = productos.user_id', 'left')
            ->join('plantas_industriales', 'plantas_industriales.id = productos.planta_id', 'left');

        if ($tipoPolimero !== '') {
            $b->where('productos.tipo_polimero', $tipoPolimero);
        }
        if ($busqueda !== '') {
            $b->groupStart()
                ->like('productos.nombre', $busqueda)
                ->orLike('productos.descripcion', $busqueda)
                ->orLike('productos.ubicacion', $busqueda)
              ->groupEnd();
        }

        return view('productos/index', [
            'pageTitle'    => 'Inventario de Polímeros Industriales | MateriaX',
            'productos'    => $b->orderBy('productos.created_at', 'DESC')->findAll(200),
            'filtroActual' => $tipoPolimero,
            'busqueda'     => $busqueda,
        ]);
    }

    public function categorias()
    {
        return view('productos/categorias', [
            'pageTitle'  => 'Catálogo Técnico de Polímeros SPI | MateriaX',
            'categorias' => (new CategoriaPolimeroModel())->getActivas(),
        ]);
    }

    public function crear()
    {
        return view('productos/crear', [
            'pageTitle' => 'Publicar Excedente Industrial | MateriaX',
            'plantas'   => $this->getPlantaModel()->getPlantasPorEmpresa($this->userId(), true),
        ]);
    }

    public function guardar()
    {
        if (!$this->validate($this->rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data            = $this->getFormData();
        $data['user_id'] = $this->userId();

        if ($data['planta_id'] !== null && !$this->isAdmin() && !$this->getPlantaModel()->perteneceAEmpresa((int) $data['planta_id'], $this->userId())) {
            return redirect()->back()->withInput()->with('error', 'La planta industrial seleccionada no pertenece a tu empresa.');
        }

        $nuevoId = $this->getProductoModel()->insert($data);
        if (!$nuevoId) {
            return redirect()->back()->withInput()->with('error', 'Ocurrió un error al registrar el lote de material.');
        }

        (new AuditoriaLoteModel())->registrarCambio(
            (int) $nuevoId,
            $this->userId(),
            'Nuevo',
            (string) $data['estado'],
            'Publicación inicial del lote',
            $this->request->getIPAddress()
        );

        return redirect()->to(site_url('productos'))->with('success', '¡El lote de material fue publicado exitosamente en la red!');
    }

    public function ver($id = null)
    {
        if (empty($id) || !is_numeric($id) || (int) $id <= 0 || !($producto = $this->getProductoModel()->getProductosConUsuario((int) $id))) {
            throw PageNotFoundException::forPageNotFound('El producto solicitado no existe o fue eliminado.');
        }

        $userId             = $this->userId();
        $isLogged           = $userId > 0;
        $esPropio           = $isLogged && ((int) $producto['user_id'] === $userId);
        $esAdmin            = $this->isAdmin();
        $consultas          = [];
        $consultasRecibidas = [];

        if ($isLogged) {
            $mensajeModel = new MensajeModel();
            if (!$esPropio) {
                // Marcar como leídas las respuestas del vendedor al entrar a la ficha del lote
                $mensajeModel->marcarLeidosProducto((int) $id, (int) $producto['user_id'], $userId);
                $consultas = $mensajeModel->getMensajesPorProducto((int) $id, $userId, (int) $producto['user_id']);
            } else {
                foreach ($mensajeModel->getMensajesPorProducto((int) $id) as $cr) {
                    $esMioCr      = ((int) $cr['emisor_id'] === $userId);
                    $interesadoId = $esMioCr ? (int) $cr['receptor_id'] : (int) $cr['emisor_id'];
                    if ($interesadoId <= 0) {
                        continue;
                    }
                    if (!isset($consultasRecibidas[$interesadoId])) {
                        $consultasRecibidas[$interesadoId] = [
                            'interesado_id'     => $interesadoId,
                            'interesado_nombre' => $esMioCr
                                ? ($cr['receptor_nombre'] ?? 'Empresa Interesada')
                                : ($cr['emisor_nombre'] ?? 'Empresa Interesada'),
                            'ultimo_mensaje'    => $cr['mensaje'] ?? '',
                            'total'             => 0,
                        ];
                    }
                    $consultasRecibidas[$interesadoId]['total']++;
                }
                $consultasRecibidas = array_values($consultasRecibidas);
            }
        }

        return view('productos/ver', [
            'pageTitle'          => esc($producto['nombre']) . ' | MateriaX',
            'producto'           => $producto,
            'userId'             => $userId,
            'isLogged'           => $isLogged,
            'esPropio'           => $esPropio,
            'esAdmin'            => $esAdmin,
            'mensajes'           => $consultas,
            'consultas'          => $consultas,
            'consultasRecibidas' => $consultasRecibidas,
            'historialEstados'   => (new AuditoriaLoteModel())->getHistorialProducto((int) $id),
        ]);
    }

    public function editar($id = null)
    {
        if (empty($id) || !is_numeric($id) || (int) $id <= 0 || !($producto = $this->getProductoModel()->find((int) $id))) {
            throw PageNotFoundException::forPageNotFound('El producto solicitado no existe.');
        }
        if ($r = $this->checkOwnership($producto, 'editar')) {
            return $r;
        }

        return view('productos/editar', [
            'pageTitle' => 'Editar: ' . esc($producto['nombre']) . ' | MateriaX',
            'producto'  => $producto,
            'plantas'   => $this->getPlantaModel()->getPlantasPorEmpresa((int) $producto['user_id']),
        ]);
    }

    public function actualizar($id = null)
    {
        $productoModel = $this->getProductoModel();
        if (empty($id) || !is_numeric($id) || (int) $id <= 0 || !($producto = $productoModel->find((int) $id))) {
            return redirect()->to(site_url('productos'))->with('error', 'El producto solicitado no existe.');
        }
        if ($r = $this->checkOwnership($producto, 'modificar')) {
            return $r;
        }
        if (!$this->validate($this->rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data = $this->getFormData();
        if ($data['planta_id'] !== null && !$this->isAdmin() && !$this->getPlantaModel()->perteneceAEmpresa((int) $data['planta_id'], (int) $producto['user_id'])) {
            return redirect()->back()->withInput()->with('error', 'La planta industrial seleccionada no pertenece a la empresa titular del lote.');
        }
        $productoModel->update((int) $id, $data);

        if (($producto['estado'] ?? '') !== $data['estado']) {
            (new AuditoriaLoteModel())->registrarCambio(
                (int) $id,
                $this->userId(),
                (string) ($producto['estado'] ?? 'Disponible'),
                (string) $data['estado'],
                'Actualización manual desde edición de lote',
                $this->request->getIPAddress()
            );
        }

        return redirect()->to(site_url('productos'))->with('success', '¡Los datos técnicos y comerciales del lote fueron actualizados con éxito!');
    }

    public function confirmarEliminar($id = null)
    {
        $producto = (!empty($id) && is_numeric($id) && (int) $id > 0)
            ? $this->getProductoModel()->select('productos.*, usuarios.nombre as empresa_nombre')->join('usuarios', 'usuarios.id = productos.user_id', 'left')->find((int) $id)
            : null;
        if (!$producto) {
            return redirect()->to(site_url('productos'))->with('error', 'El lote de material no existe o ya fue eliminado.');
        }
        if ($r = $this->checkOwnership($producto, 'dar de baja')) {
            return $r;
        }

        return view('productos/confirmar_eliminar', [
            'pageTitle' => 'Confirmar Eliminación de Lote #' . (int) $id . ' | MateriaX',
            'producto'  => $producto,
        ]);
    }

    public function eliminar($id = null)
    {
        $productoModel = $this->getProductoModel();
        if (empty($id) || !is_numeric($id) || (int) $id <= 0 || !($producto = $productoModel->find((int) $id))) {
            return redirect()->to(site_url('productos'))->with('error', 'El lote no existe o ya fue eliminado previamente.');
        }
        if ($r = $this->checkOwnership($producto, 'eliminar')) {
            return $r;
        }

        $productoModel->delete((int) $id);
        return redirect()->to(site_url('productos'))->with('success', 'El lote de material #' . (int) $id . ' fue retirado y eliminado definitivamente de la red.');
    }

    protected function checkOwnership(array $producto, string $verb): ?RedirectResponse
    {
        if ((int) $producto['user_id'] !== $this->userId() && !$this->isAdmin()) {
            return redirect()->to(site_url('productos'))
                ->with('error', "Acceso denegado: El lote #{$producto['id']} pertenece a otra empresa. Sólo puedes {$verb} publicaciones de tu propia autoría.");
        }
        return null;
    }

    protected function getFormData(): array
    {
        $plantaId     = $this->request->getPost('planta_id');
        $tipoPolimero = trim((string) $this->request->getPost('tipo_polimero'));
        return [
            'nombre'          => trim((string) $this->request->getPost('nombre')),
            'tipo_polimero'   => $tipoPolimero,
            'categoria_id'    => (new CategoriaPolimeroModel())->resolverCategoriaId($tipoPolimero),
            'cantidad_kg'     => (float) $this->request->getPost('cantidad_kg'),
            'precio_unitario' => (float) $this->request->getPost('precio_unitario'),
            'ubicacion'       => trim((string) $this->request->getPost('ubicacion')),
            'planta_id'       => (!empty($plantaId) && is_numeric($plantaId)) ? (int) $plantaId : null,
            'descripcion'     => trim((string) ($this->request->getPost('descripcion') ?? '')),
            'estado'          => trim((string) $this->request->getPost('estado')),
        ];
    }
}
