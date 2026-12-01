<?php

namespace Tests\Unit;

use App\Controllers\{Pagos, Solicitudes};
use App\Filters\{AdminFilter, AuthFilter};
use App\Libraries\MercadoPagoService;
use App\Models\{AuditoriaLoteModel, CategoriaPolimeroModel, CertificadoModel, PagoModel, ProductoModel, TransaccionModel};
use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\{IncomingRequest, RedirectResponse, URI, UserAgent};
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Pruebas integrales para el Hito Final:
 * SDK Mercado Pago, flujo de preferencia/retornos, persistencia en BD,
 * seguridad (.env, AuthFilter, AdminFilter) y conexión de modelos.
 *
 * @internal
 */
final class HitoFinalMercadoPagoTest extends CIUnitTestCase
{
    protected $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = Database::connect('tests');
        $p        = $this->db->DBPrefix;

        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}usuarios (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nombre TEXT, email TEXT, password TEXT, cuit TEXT, telefono TEXT,
            rubro TEXT, ciudad TEXT, provincia TEXT, direccion TEXT,
            rol TEXT DEFAULT 'empresa', estado TEXT DEFAULT 'activo',
            created_at DATETIME, updated_at DATETIME, ultimo_login DATETIME
        )");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}plantas_industriales (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            empresa_id INTEGER, nombre_planta TEXT, direccion TEXT, localidad TEXT,
            provincia TEXT, coordenadas_gps TEXT, posee_bascula INTEGER DEFAULT 1,
            capacidad_carga_camiones TEXT, contacto_responsable TEXT, telefono_planta TEXT,
            activa INTEGER DEFAULT 1, created_at DATETIME, updated_at DATETIME
        )");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}categorias_polimero (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            codigo_spi INTEGER, sigla TEXT, nombre_tecnico TEXT,
            densidad_g_cm3 REAL, temp_fusion_c INTEGER, factor_co2_kg REAL,
            reciclabilidad TEXT, descripcion_tecnica TEXT, activo INTEGER DEFAULT 1
        )");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}productos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER, planta_id INTEGER, categoria_id INTEGER, nombre TEXT, tipo_polimero TEXT,
            cantidad_kg REAL, precio_unitario REAL, ubicacion TEXT, descripcion TEXT,
            estado TEXT DEFAULT 'Disponible', created_at DATETIME, updated_at DATETIME
        )");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}auditoria_estados_lote (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            producto_id INTEGER, usuario_id INTEGER, estado_anterior TEXT,
            estado_nuevo TEXT, motivo TEXT, ip_address TEXT, created_at DATETIME
        )");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}transacciones (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            codigo_operacion TEXT, producto_id INTEGER, comprador_id INTEGER, vendedor_id INTEGER,
            planta_origen_id INTEGER, cantidad_kg REAL, precio_unitario_pactado REAL,
            subtotal REAL, costo_flete REAL DEFAULT 0, monto_total REAL, modalidad_retiro TEXT,
            estado TEXT DEFAULT 'solicitada', ticket_balanza_kg REAL, numero_remito TEXT,
            observaciones TEXT, fecha_solicitud DATETIME, fecha_acuerdo DATETIME,
            fecha_despacho DATETIME, fecha_cierre DATETIME
        )");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}certificados_ambientales (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            codigo_certificado TEXT, transaccion_id INTEGER, generadora_id INTEGER,
            revalorizadora_id INTEGER, kg_recuperados REAL, co2_evitado_kg REAL,
            mwh_ahorrado REAL, norma_referencia TEXT, fecha_emision DATETIME,
            firmado_digitalmente INTEGER DEFAULT 1
        )");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}pagos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            codigo_pago TEXT, transaccion_id INTEGER, comprador_id INTEGER, vendedor_id INTEGER,
            mp_preference_id TEXT, mp_payment_id TEXT, mp_merchant_order_id TEXT,
            referencia_externa TEXT, monto REAL, moneda TEXT DEFAULT 'ARS',
            estado TEXT DEFAULT 'iniciado', mp_status TEXT, mp_status_detail TEXT,
            metodo_pago TEXT, fecha_pago DATETIME, created_at DATETIME, updated_at DATETIME
        )");

        foreach (['pagos', 'certificados_ambientales', 'auditoria_estados_lote', 'transacciones', 'productos', 'categorias_polimero', 'plantas_industriales', 'usuarios'] as $t) {
            $this->db->table($t)->emptyTable();
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('usuarios')->insertBatch([
            ['id' => 1, 'nombre' => 'Generadora S.A.', 'email' => 'vendedor@mp.test', 'password' => 'x', 'cuit' => '30-11111111-1', 'telefono' => '3571-111111', 'rol' => 'empresa', 'estado' => 'activo', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'nombre' => 'Recicladora S.R.L.', 'email' => 'comprador@mp.test', 'password' => 'x', 'cuit' => '30-22222222-2', 'telefono' => '3571-222222', 'rol' => 'empresa', 'estado' => 'activo', 'created_at' => $now, 'updated_at' => $now],
        ]);
        $this->db->table('categorias_polimero')->insert([
            'id' => 5, 'codigo_spi' => 5, 'sigla' => 'PP', 'nombre_tecnico' => 'Polipropileno Homopolímero',
            'densidad_g_cm3' => 0.905, 'temp_fusion_c' => 165, 'factor_co2_kg' => 1.85,
            'reciclabilidad' => 'alta', 'descripcion_tecnica' => 'Inyección', 'activo' => 1,
        ]);
        $this->db->table('productos')->insert([
            'id' => 10, 'user_id' => 1, 'categoria_id' => 5, 'nombre' => 'Scrap PP Limpio',
            'tipo_polimero' => 'Polipropileno (PP)', 'cantidad_kg' => 1000, 'precio_unitario' => 1200,
            'ubicacion' => 'Río Tercero', 'descripcion' => 'Molienda limpia', 'estado' => 'Disponible',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->table('transacciones')->insert([
            'id' => 50, 'codigo_operacion' => 'TRX-2026-MP001', 'producto_id' => 10,
            'comprador_id' => 2, 'vendedor_id' => 1, 'cantidad_kg' => 1000,
            'precio_unitario_pactado' => 1200, 'subtotal' => 1200000, 'costo_flete' => 50000,
            'monto_total' => 1250000, 'modalidad_retiro' => 'retiro_comprador_planta',
            'estado' => 'aprobada', 'fecha_solicitud' => $now,
        ]);
    }

    protected function tearDown(): void
    {
        $_GET  = [];
        $_POST = [];
        Services::reset(true);
        parent::tearDown();
    }

    public function testMercadoPagoSdkInstalledAndNoHardcodedTokens(): void
    {
        $composer = json_decode((string) file_get_contents(ROOTPATH . 'composer.json'), true);
        $this->assertArrayHasKey('mercadopago/dx-php', $composer['require'] ?? []);

        $this->assertTrue(class_exists(\MercadoPago\MercadoPagoConfig::class));
        $this->assertTrue(class_exists(\MercadoPago\Client\Preference\PreferenceClient::class));
        $this->assertTrue(class_exists(\MercadoPago\Client\Payment\PaymentClient::class));

        $gitignore = (string) file_get_contents(ROOTPATH . '.gitignore');
        $this->assertStringContainsString('.env', $gitignore);

        foreach ([APPPATH . 'Controllers', APPPATH . 'Views', APPPATH . 'Libraries', APPPATH . 'Config'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $code = (string) file_get_contents($file->getPathname());
                    $this->assertDoesNotMatchRegularExpression('/(TEST|APP_USR)-[0-9]{6,}/', $code, 'Token sensible detectado en ' . $file->getPathname());
                }
            }
        }
    }

    public function testAuthAndAdminFiltersProtectPagosAndEstadoDb(): void
    {
        session()->set(['isLoggedIn' => false]);
        session()->remove(['user_id', 'rol']);

        $authFilter = new AuthFilter();
        $reqPagos   = new IncomingRequest(config('App'), new URI('http://localhost/pagos'), null, new UserAgent());
        $respPagos  = $authFilter->before($reqPagos);
        $this->assertInstanceOf(RedirectResponse::class, $respPagos);
        $this->assertStringContainsString('login', $respPagos->getHeaderLine('Location'));

        $adminFilter = new AdminFilter();
        $reqDiag     = new IncomingRequest(config('App'), new URI('http://localhost/estado-db'), null, new UserAgent());
        $respDiag    = $adminFilter->before($reqDiag);
        $this->assertInstanceOf(RedirectResponse::class, $respDiag);
    }

    public function testNoPermiteIniciarPagoAntesDeAprobacionDelVendedor(): void
    {
        $this->db->table('transacciones')->where('id', 50)->update(['estado' => 'solicitada']);
        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);

        $mockMp = $this->createMock(MercadoPagoService::class);
        $mockMp->method('isConfigured')->willReturn(true);
        $mockMp->expects($this->never())->method('crearPreferencia');

        $controller = $this->buildPagosController($mockMp);
        $resp       = $controller->iniciar(50);

        $this->assertInstanceOf(RedirectResponse::class, $resp);
        $this->assertStringContainsString('solicitudes/ver/50', $resp->getHeaderLine('Location'));
        $this->assertNull((new PagoModel($this->db))->getUltimoPagoTransaccion(50));

        $txSolicitada = $this->db->table('transacciones')->where('id', 50)->get()->getRowArray();
        $html         = view('solicitudes/ver', [
            'tx'          => $txSolicitada,
            'esVendedor'  => false,
            'esComprador' => true,
            'userId'      => 2,
            'receptorId'  => 1,
            'certificado' => null,
            'ultimoPago'  => null,
            'mensajes'    => [],
        ]);
        $this->assertStringNotContainsString('pagos/iniciar', $html);
        $this->assertStringContainsString('El botón de pago se habilitará una vez que el vendedor confirme y apruebe esta solicitud.', $html);
    }

    public function testIniciarPagoCreaPreferenciaYRegistraEnBaseDeDatos(): void
    {
        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);

        $mockMp = $this->createMock(MercadoPagoService::class);
        $mockMp->method('isConfigured')->willReturn(true);
        $mockMp->expects($this->once())
            ->method('crearPreferencia')
            ->with(
                $this->callback(fn (array $trx) => (int) $trx['id'] === 50 && (float) $trx['monto_total'] === 1250000.0),
                $this->callback(fn (array $urls) => str_contains($urls['success'], 'pagos/aprobado/50') && str_contains($urls['failure'], 'pagos/rechazado/50') && str_contains($urls['pending'], 'pagos/pendiente/50'))
            )
            ->willReturn([
                'preference_id' => 'PREF-MP-TEST-123',
                'checkout_url'  => 'https://sandbox.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-MP-TEST-123',
            ]);

        $controller = $this->buildPagosController($mockMp);
        $resp       = $controller->iniciar(50);

        $this->assertInstanceOf(RedirectResponse::class, $resp);
        $this->assertStringContainsString('PREF-MP-TEST-123', $resp->getHeaderLine('Location'));

        $pago = (new PagoModel($this->db))->getUltimoPagoTransaccion(50);
        $this->assertNotNull($pago);
        $this->assertSame('iniciado', $pago['estado']);
        $this->assertSame('PREF-MP-TEST-123', $pago['mp_preference_id']);
        $this->assertSame(1250000.0, (float) $pago['monto']);
    }

    public function testRetornosAprobadoRechazadoYPendienteActualizanBase(): void
    {
        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);
        $pagoModel = new PagoModel($this->db);

        $mockMp = $this->createMock(MercadoPagoService::class);
        $mockMp->method('isConfigured')->willReturn(true);
        $mockMp->method('consultarPago')->willReturnCallback(static function ($paymentId) {
            return match ((string) $paymentId) {
                '9001' => ['id' => '9001', 'status' => 'rejected', 'status_detail' => 'cc_rejected_insufficient_amount', 'payment_method_id' => 'visa', 'transaction_amount' => 1250000.0, 'external_reference' => 'TRX-2026-MP001'],
                '9002' => ['id' => '9002', 'status' => 'pending', 'status_detail' => 'pending_waiting_payment', 'payment_method_id' => 'rapipago', 'transaction_amount' => 1250000.0, 'external_reference' => 'TRX-2026-MP001'],
                '9003' => ['id' => '9003', 'status' => 'approved', 'status_detail' => 'accredited', 'payment_method_id' => 'account_money', 'transaction_amount' => 1250000.0, 'external_reference' => 'TRX-2026-MP001'],
                default => null,
            };
        });

        // 1. Rechazado
        $_GET = ['payment_id' => '9001', 'status' => 'rejected'];
        $reqRej = Services::request()->setGlobal('get', $_GET);
        $htmlRej = $this->buildPagosController($mockMp, $reqRej)->rechazado(50);
        $this->assertStringContainsString('Pago Rechazado', $htmlRej);
        $this->assertSame('rechazado', $pagoModel->getUltimoPagoTransaccion(50)['estado']);

        // 2. Pendiente
        $_GET = ['payment_id' => '9002', 'status' => 'pending'];
        $reqPen = Services::request()->setGlobal('get', $_GET);
        $htmlPen = $this->buildPagosController($mockMp, $reqPen)->pendiente(50);
        $this->assertStringContainsString('Pendiente', $htmlPen);
        $this->assertSame('pendiente', $pagoModel->getUltimoPagoTransaccion(50)['estado']);

        // 3. Aprobado -> completa transacción, marca lote Vendido, audita y emite certificado
        $_GET = ['payment_id' => '9003', 'status' => 'approved'];
        $reqApr = Services::request()->setGlobal('get', $_GET);
        $htmlApr = $this->buildPagosController($mockMp, $reqApr)->aprobado(50);
        $this->assertStringContainsString('Confirmación de Pago', $htmlApr);

        $pagoOk = $pagoModel->getUltimoPagoTransaccion(50);
        $this->assertSame('aprobado', $pagoOk['estado']);
        $this->assertSame('9003', $pagoOk['mp_payment_id']);

        $trx = (new TransaccionModel($this->db))->find(50);
        $this->assertSame('completada', $trx['estado']);

        $prod = (new ProductoModel($this->db))->find(10);
        $this->assertSame('Vendido', $prod['estado']);

        $hist = (new AuditoriaLoteModel($this->db))->getHistorialProducto(10);
        $this->assertNotEmpty($hist);
        $this->assertSame('Vendido', $hist[0]['estado_nuevo']);

        $cert = (new CertificadoModel($this->db))->where('transaccion_id', 50)->first();
        $this->assertNotNull($cert);
        $this->assertSame(1850.0, (float) $cert['co2_evitado_kg']);
    }

    public function testVentaParcialDescuentaStockYMantieneSobranteDisponibleHastaAgotarlo(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('transacciones')->where('id', 50)->delete();
        $this->db->table('transacciones')->insertBatch([
            [
                'id' => 51, 'codigo_operacion' => 'TRX-2026-PAR400', 'producto_id' => 10,
                'comprador_id' => 2, 'vendedor_id' => 1, 'cantidad_kg' => 400,
                'precio_unitario_pactado' => 1200, 'subtotal' => 480000, 'costo_flete' => 0,
                'monto_total' => 480000, 'modalidad_retiro' => 'retiro_comprador_planta',
                'estado' => 'solicitada', 'fecha_solicitud' => $now,
            ],
            [
                'id' => 52, 'codigo_operacion' => 'TRX-2026-EXCED700', 'producto_id' => 10,
                'comprador_id' => 2, 'vendedor_id' => 1, 'cantidad_kg' => 700,
                'precio_unitario_pactado' => 1200, 'subtotal' => 840000, 'costo_flete' => 0,
                'monto_total' => 840000, 'modalidad_retiro' => 'retiro_comprador_planta',
                'estado' => 'solicitada', 'fecha_solicitud' => $now,
            ],
        ]);

        // 1. Vendedor aprueba 400 kg de un lote de 1000 kg -> quedan 600 kg Disponibles
        session()->set(['user_id' => 1, 'isLoggedIn' => true, 'rol' => 'empresa']);
        $_POST  = ['accion' => 'aceptar'];
        $reqAcc = Services::request()->setGlobal('post', $_POST);
        $this->buildSolicitudesController($reqAcc)->responder(51);

        $trx51 = (new TransaccionModel($this->db))->find(51);
        $this->assertSame('aprobada', $trx51['estado']);
        $this->assertNotEmpty($trx51['fecha_acuerdo']);

        $prodAfter400 = (new ProductoModel($this->db))->find(10);
        $this->assertSame('Disponible', $prodAfter400['estado']);
        $this->assertSame(600.0, (float) $prodAfter400['cantidad_kg']);

        // 2. No se puede aprobar una solicitud de 700 kg cuando solo quedan 600 kg
        $reqExceed = Services::request()->setGlobal('post', ['accion' => 'aceptar']);
        $this->buildSolicitudesController($reqExceed)->responder(52);
        $this->assertSame('solicitada', (new TransaccionModel($this->db))->find(52)['estado']);
        $this->assertSame(600.0, (float) (new ProductoModel($this->db))->find(10)['cantidad_kg']);

        // 3. Comprador paga los 400 kg -> tx 51 completada, certificado por 400 kg, sobrante de 600 kg sigue Disponible
        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);
        $mockMp = $this->createMock(MercadoPagoService::class);
        $mockMp->method('isConfigured')->willReturn(true);
        $mockMp->method('consultarPago')->willReturnCallback(static function ($paymentId) {
            return match ((string) $paymentId) {
                '9101' => ['id' => '9101', 'status' => 'approved', 'status_detail' => 'accredited', 'payment_method_id' => 'visa', 'transaction_amount' => 480000.0, 'external_reference' => 'TRX-2026-PAR400'],
                '9102' => ['id' => '9102', 'status' => 'approved', 'status_detail' => 'accredited', 'payment_method_id' => 'visa', 'transaction_amount' => 720000.0, 'external_reference' => 'TRX-2026-REM600'],
                default => null,
            };
        });

        $_GET   = ['payment_id' => '9101', 'status' => 'approved'];
        $reqPay = Services::request()->setGlobal('get', $_GET);
        $this->buildPagosController($mockMp, $reqPay)->aprobado(51);

        $this->assertSame('completada', (new TransaccionModel($this->db))->find(51)['estado']);
        $cert51 = (new CertificadoModel($this->db))->where('transaccion_id', 51)->first();
        $this->assertNotNull($cert51);
        $this->assertSame(400.0, (float) $cert51['kg_recuperados']);

        $prodAfterPay400 = (new ProductoModel($this->db))->find(10);
        $this->assertSame('Disponible', $prodAfterPay400['estado']);
        $this->assertSame(600.0, (float) $prodAfterPay400['cantidad_kg']);

        // 4. Se solicitan y aprueban los 600 kg sobrantes -> pasa a Reservado y al pagar pasa a Vendido
        $this->db->table('transacciones')->insert([
            'id' => 53, 'codigo_operacion' => 'TRX-2026-REM600', 'producto_id' => 10,
            'comprador_id' => 2, 'vendedor_id' => 1, 'cantidad_kg' => 600,
            'precio_unitario_pactado' => 1200, 'subtotal' => 720000, 'costo_flete' => 0,
            'monto_total' => 720000, 'modalidad_retiro' => 'retiro_comprador_planta',
            'estado' => 'solicitada', 'fecha_solicitud' => $now,
        ]);

        session()->set(['user_id' => 1, 'isLoggedIn' => true, 'rol' => 'empresa']);
        $reqRem = Services::request()->setGlobal('post', ['accion' => 'aceptar']);
        $this->buildSolicitudesController($reqRem)->responder(53);
        $this->assertSame('Reservado', (new ProductoModel($this->db))->find(10)['estado']);

        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);
        $_GET    = ['payment_id' => '9102', 'status' => 'approved'];
        $reqPay2 = Services::request()->setGlobal('get', $_GET);
        $this->buildPagosController($mockMp, $reqPay2)->aprobado(53);
        $this->assertSame('completada', (new TransaccionModel($this->db))->find(53)['estado']);
        $this->assertSame('Vendido', (new ProductoModel($this->db))->find(10)['estado']);
    }

    public function testCategoriasPolimeroYModelosConectados(): void
    {
        $catModel = new CategoriaPolimeroModel($this->db);
        $activas  = $catModel->getActivas();
        $this->assertCount(1, $activas);
        $this->assertSame(5, $catModel->resolverCategoriaId('Polipropileno (PP)'));
        $this->assertSame(1.85, $catModel->buscarFactorCO2('Polipropileno (PP)'));
    }

    private function buildPagosController(MercadoPagoService $mpService, ?IncomingRequest $request = null): Pagos
    {
        $controller = new Pagos();
        $this->setPrivateProperty($controller, 'pagoModel', new PagoModel($this->db));
        $this->setPrivateProperty($controller, 'transaccionModel', new TransaccionModel($this->db));
        $this->setPrivateProperty($controller, 'productoModel', new ProductoModel($this->db));
        $this->setPrivateProperty($controller, 'certificadoModel', new CertificadoModel($this->db));
        $this->setPrivateProperty($controller, 'auditoriaModel', new AuditoriaLoteModel($this->db));
        $this->setPrivateProperty($controller, 'mpService', $mpService);
        $controller->initController($request ?? Services::request(), Services::response(), Services::logger());

        return $controller;
    }

    private function buildSolicitudesController(?IncomingRequest $request = null): Solicitudes
    {
        $controller = new Solicitudes();
        $this->setPrivateProperty($controller, 'transaccionModel', new TransaccionModel($this->db));
        $this->setPrivateProperty($controller, 'productoModel', new ProductoModel($this->db));
        $this->setPrivateProperty($controller, 'userModel', new \App\Models\UserModel($this->db));
        $this->setPrivateProperty($controller, 'certificadoModel', new CertificadoModel($this->db));
        $this->setPrivateProperty($controller, 'mensajeModel', new \App\Models\MensajeModel($this->db));
        $this->setPrivateProperty($controller, 'pagoModel', new PagoModel($this->db));
        $this->setPrivateProperty($controller, 'auditoriaModel', new AuditoriaLoteModel($this->db));
        $controller->initController($request ?? Services::request(), Services::response(), Services::logger());

        return $controller;
    }
}
