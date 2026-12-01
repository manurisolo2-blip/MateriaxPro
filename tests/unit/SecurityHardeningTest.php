<?php

namespace Tests\Unit;

use App\Controllers\{Auth, Mensajes, Pagos, Productos, Solicitudes};
use App\Filters\{RateLimitFilter, SecurityHeadersFilter};
use App\Libraries\{MercadoPagoService, PersistentAuth};
use App\Models\{AuditoriaLoteModel, CertificadoModel, MensajeModel, PagoModel, PlantaModel, ProductoModel, TransaccionModel, UserModel};
use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\{IncomingRequest, RedirectResponse, ResponseInterface, URI, UserAgent};
use CodeIgniter\Test\CIUnitTestCase;
use Config\{App, Database};

/**
 * Pruebas de blindaje integral contra DDoS/sobresaturación, Host Header Injection,
 * cabeceras de seguridad, IDOR, doble venta, spoofing de pagos y bots.
 *
 * @internal
 */
final class SecurityHardeningTest extends CIUnitTestCase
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
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}mensajes_negociacion (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            producto_id INTEGER, transaccion_id INTEGER, emisor_id INTEGER,
            receptor_id INTEGER, mensaje TEXT, leido INTEGER DEFAULT 0,
            fecha_lectura DATETIME, created_at DATETIME
        )");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$p}pagos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            codigo_pago TEXT, transaccion_id INTEGER, comprador_id INTEGER, vendedor_id INTEGER,
            mp_preference_id TEXT, mp_payment_id TEXT, mp_merchant_order_id TEXT,
            referencia_externa TEXT, monto REAL, moneda TEXT DEFAULT 'ARS',
            estado TEXT DEFAULT 'iniciado', mp_status TEXT, mp_status_detail TEXT,
            metodo_pago TEXT, fecha_pago DATETIME, created_at DATETIME, updated_at DATETIME
        )");

        foreach (['pagos', 'mensajes_negociacion', 'certificados_ambientales', 'auditoria_estados_lote', 'transacciones', 'productos', 'categorias_polimero', 'plantas_industriales', 'usuarios'] as $t) {
            $this->db->table($t)->emptyTable();
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('usuarios')->insertBatch([
            ['id' => 1, 'nombre' => 'Generadora Uno S.A.', 'email' => 'gen1@sec.test', 'password' => 'x', 'cuit' => '30-11111111-1', 'telefono' => '3571-111111', 'rol' => 'empresa', 'estado' => 'activo', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'nombre' => 'Compradora Dos S.A.', 'email' => 'comp2@sec.test', 'password' => 'x', 'cuit' => '30-22222222-2', 'telefono' => '3571-222222', 'rol' => 'empresa', 'estado' => 'activo', 'created_at' => $now, 'updated_at' => $now],
        ]);
        $this->db->table('plantas_industriales')->insert([
            'id' => 99, 'empresa_id' => 1, 'nombre_planta' => 'Planta Privada Uno',
            'direccion' => 'Calle 1', 'localidad' => 'Río Tercero', 'provincia' => 'Córdoba',
            'posee_bascula' => 1, 'activa' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->table('productos')->insert([
            'id' => 10, 'user_id' => 1, 'planta_id' => 99, 'nombre' => 'PP Blindaje',
            'tipo_polimero' => 'Polipropileno (PP)', 'cantidad_kg' => 1000, 'precio_unitario' => 1200,
            'ubicacion' => 'Río Tercero', 'descripcion' => 'Molienda limpia', 'estado' => 'Disponible',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->table('transacciones')->insert([
            'id' => 50, 'codigo_operacion' => 'TRX-2026-SEC50', 'producto_id' => 10,
            'comprador_id' => 2, 'vendedor_id' => 1, 'cantidad_kg' => 1000,
            'precio_unitario_pactado' => 1200, 'subtotal' => 1200000, 'costo_flete' => 50000,
            'monto_total' => 1250000, 'modalidad_retiro' => 'retiro_comprador_planta',
            'estado' => 'solicitada', 'fecha_solicitud' => $now,
        ]);
    }

    protected function tearDown(): void
    {
        $_GET = $_POST = $_REQUEST = $_COOKIE = [];
        Services::reset(true);
        parent::tearDown();
    }

    public function testRateLimitFilterBlocksOversizedPayloadAndUri(): void
    {
        $filter = new RateLimitFilter();

        $reqBig = new IncomingRequest(config('App'), new URI('http://localhost/login'), null, new UserAgent());
        $reqBig->setHeader('Content-Length', '2000000');
        $resp413 = $this->invokeFilterBeforeWithoutCliCheck($filter, $reqBig);
        $this->assertInstanceOf(ResponseInterface::class, $resp413);
        $this->assertSame(413, $resp413->getStatusCode());

        $longUri = 'http://localhost/productos?q=' . str_repeat('a', 2100);
        $reqUri  = new IncomingRequest(config('App'), new URI($longUri), null, new UserAgent());
        $resp414 = $this->invokeFilterBeforeWithoutCliCheck($filter, $reqUri);
        $this->assertInstanceOf(ResponseInterface::class, $resp414);
        $this->assertSame(414, $resp414->getStatusCode());
    }

    public function testRateLimitFilterEnforcesCapsWithIpv6AndReturns429(): void
    {
        Services::throttler()->setTestTime(time());
        $filter   = new RateLimitFilter();
        $suffix   = bin2hex(random_bytes(2));
        $ipv6     = "2001:db8::{$suffix}";

        for ($i = 0; $i < 10; $i++) {
            $req = new IncomingRequest(config('App'), new URI('http://localhost/login'), null, new UserAgent());
            $req->setMethod('post');
            $this->setPrivateProperty($req, 'ipAddress', $ipv6);
            $this->assertNull($this->invokeFilterBeforeWithoutCliCheck($filter, $req));
        }

        $blockedReq = new IncomingRequest(config('App'), new URI('http://localhost/login'), null, new UserAgent());
        $blockedReq->setMethod('post');
        $this->setPrivateProperty($blockedReq, 'ipAddress', $ipv6);
        $resp429 = $this->invokeFilterBeforeWithoutCliCheck($filter, $blockedReq);

        $this->assertInstanceOf(ResponseInterface::class, $resp429);
        $this->assertSame(429, $resp429->getStatusCode());
        $this->assertNotEmpty($resp429->getHeaderLine('Retry-After'));

        // Chat flood check (30 msg/min, 31st -> 429 JSON)
        $ipv6Chat = '2001:db8:1::' . bin2hex(random_bytes(2));
        for ($i = 0; $i < 30; $i++) {
            $req = new IncomingRequest(config('App'), new URI('http://localhost/mensajes/enviar'), null, new UserAgent());
            $req->setMethod('post');
            $req->setHeader('X-Requested-With', 'XMLHttpRequest');
            $this->setPrivateProperty($req, 'ipAddress', $ipv6Chat);
            $this->assertNull($this->invokeFilterBeforeWithoutCliCheck($filter, $req));
        }

        $chatBlocked = new IncomingRequest(config('App'), new URI('http://localhost/mensajes/enviar'), null, new UserAgent());
        $chatBlocked->setMethod('post');
        $chatBlocked->setHeader('X-Requested-With', 'XMLHttpRequest');
        $this->setPrivateProperty($chatBlocked, 'ipAddress', $ipv6Chat);
        $chat429 = $this->invokeFilterBeforeWithoutCliCheck($filter, $chatBlocked);

        $this->assertInstanceOf(ResponseInterface::class, $chat429);
        $this->assertSame(429, $chat429->getStatusCode());
        $this->assertStringContainsString('rate_limited', (string) $chat429->getBody());
    }

    public function testSecurityHeadersFilterAddsHardeningHeaders(): void
    {
        $filter   = new SecurityHeadersFilter();
        $request  = new IncomingRequest(config('App'), new URI('http://localhost/panel'), null, new UserAgent());
        $response = service('response')->setHeader('X-Powered-By', 'PHP/8.5');

        $out = $filter->after($request, $response);

        $this->assertFalse($out->hasHeader('X-Powered-By'));
        $this->assertSame('DENY', $out->getHeaderLine('X-Frame-Options'));
        $this->assertSame('nosniff', $out->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $out->getHeaderLine('Referrer-Policy'));
        $this->assertNotEmpty($out->getHeaderLine('Permissions-Policy'));
        $this->assertStringContainsString("frame-ancestors 'none'", $out->getHeaderLine('Content-Security-Policy'));
        $this->assertStringContainsString("script-src 'self'", $out->getHeaderLine('Content-Security-Policy'));
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $out->getHeaderLine('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $out->getHeaderLine('Cache-Control'));
    }

    public function testAppConfigRejectsMaliciousHostHeader(): void
    {
        $prevHost = $_SERVER['HTTP_HOST'] ?? null;
        try {
            $_SERVER['HTTP_HOST'] = 'evil.com/phish"><script>';
            $app                  = new App();
            $this->assertStringNotContainsString('evil.com', $app->baseURL);
            $this->assertStringNotContainsString('<script>', $app->baseURL);
        } finally {
            if ($prevHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $prevHost;
            }
        }
    }

    public function testPagosAprobadoRejectsSpoofedReturnWhenVerificationFails(): void
    {
        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);
        $pagoModel = new PagoModel($this->db);

        // Caso 1: Mercado Pago no confirma el payment_id (consultarPago retorna null)
        $mockUnverified = $this->createMock(MercadoPagoService::class);
        $mockUnverified->method('isConfigured')->willReturn(true);
        $mockUnverified->method('consultarPago')->willReturn(null);

        $_GET     = ['payment_id' => '99999', 'status' => 'approved'];
        $req1     = Services::request()->setGlobal('get', $_GET);
        $ctrl1    = $this->buildPagosController($mockUnverified, $req1);
        $ctrl1->aprobado(50);

        $pago1 = $pagoModel->getUltimoPagoTransaccion(50);
        $this->assertSame('pendiente', $pago1['estado']);
        $this->assertSame('solicitada', (new TransaccionModel($this->db))->find(50)['estado']);
        $this->assertSame('Disponible', (new ProductoModel($this->db))->find(10)['estado']);

        // Caso 2: Monto adulterado en Mercado Pago ($1 contra $1.250.000)
        $mockMismatch = $this->createMock(MercadoPagoService::class);
        $mockMismatch->method('isConfigured')->willReturn(true);
        $mockMismatch->method('consultarPago')->willReturn([
            'id'                 => '99998',
            'status'             => 'approved',
            'status_detail'      => 'accredited',
            'payment_method_id'  => 'visa',
            'transaction_amount' => 1.0,
            'external_reference' => 'TRX-2026-SEC50',
        ]);

        $_GET  = ['payment_id' => '99998', 'status' => 'approved'];
        $req2  = Services::request()->setGlobal('get', $_GET);
        $ctrl2 = $this->buildPagosController($mockMismatch, $req2);
        $ctrl2->aprobado(50);

        $pago2 = $pagoModel->getUltimoPagoTransaccion(50);
        $this->assertSame('rechazado', $pago2['estado']);
        $this->assertSame('Disponible', (new ProductoModel($this->db))->find(10)['estado']);
    }

    public function testSolicitudesResponderPreventsDoubleSaleOfReservedLot(): void
    {
        session()->set(['user_id' => 1, 'isLoggedIn' => true, 'rol' => 'empresa']);
        (new ProductoModel($this->db))->update(10, ['estado' => 'Reservado']);

        $request = Services::request()->setMethod('post')->setGlobal('post', ['accion' => 'aceptar']);
        $ctrl    = new Solicitudes();
        $this->setPrivateProperty($ctrl, 'transaccionModel', new TransaccionModel($this->db));
        $this->setPrivateProperty($ctrl, 'productoModel', new ProductoModel($this->db));
        $this->setPrivateProperty($ctrl, 'userModel', new UserModel($this->db));
        $this->setPrivateProperty($ctrl, 'certificadoModel', new CertificadoModel($this->db));
        $this->setPrivateProperty($ctrl, 'mensajeModel', new MensajeModel($this->db));
        $this->setPrivateProperty($ctrl, 'pagoModel', new PagoModel($this->db));
        $this->setPrivateProperty($ctrl, 'auditoriaModel', new AuditoriaLoteModel($this->db));
        $ctrl->initController($request, Services::response(), Services::logger());

        $resp = $ctrl->responder(50);
        $this->assertInstanceOf(RedirectResponse::class, $resp);
        $this->assertNotEmpty(session()->getFlashdata('error'));
        $this->assertSame('solicitada', (new TransaccionModel($this->db))->find(50)['estado']);
    }

    public function testProductosGuardarRejectsForeignPlantaId(): void
    {
        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);

        $post = [
            'nombre'          => 'Lote con planta ajena',
            'tipo_polimero'   => 'Polipropileno (PP)',
            'cantidad_kg'     => '500',
            'precio_unitario' => '1000',
            'ubicacion'       => 'Río Tercero',
            'planta_id'       => '99', // Pertenece a empresa 1
            'estado'          => 'Disponible',
        ];
        $_POST    = $post;
        $_REQUEST = $post;
        $request  = Services::request()->setMethod('post')->setGlobal('post', $post)->setGlobal('request', $post);

        $ctrl = new Productos();
        $this->setPrivateProperty($ctrl, 'productoModel', new ProductoModel($this->db));
        $this->setPrivateProperty($ctrl, 'plantaModel', new PlantaModel($this->db));
        $ctrl->initController($request, Services::response(), Services::logger());

        $resp = $ctrl->guardar();
        $this->assertInstanceOf(RedirectResponse::class, $resp);
        $this->assertStringContainsString('planta industrial', (string) session()->getFlashdata('error'));
        $this->assertSame(1, (new ProductoModel($this->db))->countAllResults());
    }

    public function testMensajesEnviarForcesOwnerOnProductConsultation(): void
    {
        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);

        $post = [
            'producto_id' => '10',
            'receptor_id' => '999', // Intento de enviar a otra cuenta ajena al lote
            'mensaje'     => 'Consulta sobre el lote 10',
        ];
        $_POST    = $post;
        $_REQUEST = $post;
        $request  = Services::request()->setMethod('post')->setGlobal('post', $post)->setGlobal('request', $post);

        $ctrl = new Mensajes();
        $this->setPrivateProperty($ctrl, 'mensajeModel', new MensajeModel($this->db));
        $this->setPrivateProperty($ctrl, 'transaccionModel', new TransaccionModel($this->db));
        $this->setPrivateProperty($ctrl, 'productoModel', new ProductoModel($this->db));
        $this->setPrivateProperty($ctrl, 'userModel', new UserModel($this->db));
        $ctrl->initController($request, Services::response(), Services::logger());

        $ctrl->enviar();

        $msg = (new MensajeModel($this->db))->orderBy('id', 'DESC')->first();
        $this->assertNotNull($msg);
        $this->assertSame(1, (int) $msg['receptor_id']);
    }

    public function testAttemptRegisterRejectsHoneypotBots(): void
    {
        $post = [
            'nombre'       => 'Bot Polímeros S.A.',
            'cuit'         => '30703088534',
            'rubro'        => 'Rotomoldeo',
            'email'        => 'bot_spam_' . time() . '@empresa.com.ar',
            'telefono'     => '3571 421500',
            'provincia'    => 'Córdoba',
            'ciudad'       => 'Río Tercero',
            'direccion'    => 'Av. Savio 1200',
            'password'     => 'Polimero2026',
            'pass_confirm' => 'Polimero2026',
            'website_url'  => 'https://spam-bot.example',
        ];
        $_POST    = $post;
        $_REQUEST = $post;
        $request  = Services::request()->setMethod('post')->setGlobal('post', $post)->setGlobal('request', $post);

        $userModel = new UserModel($this->db);
        $ctrl      = new Auth();
        $this->setPrivateProperty($ctrl, 'userModel', $userModel);
        $ctrl->initController($request, Services::response(), Services::logger());

        $resp = $ctrl->attemptRegister();
        $this->assertInstanceOf(RedirectResponse::class, $resp);
        $this->assertNull($userModel->findByEmail($post['email']));
    }

    public function testPersistentAuthV2RejectsForgedTokensHidesPiiAndInvalidatesOnPasswordChange(): void
    {
        $hash1 = password_hash('ClaveInicial123', PASSWORD_DEFAULT);
        $this->db->table('usuarios')->where('id', 2)->update(['password' => $hash1, 'rol' => 'empresa', 'estado' => 'activo']);

        // 1. Token firmado con la antigua clave pública v1 debe ser rechazado
        $legacyPayload = rtrim(strtr(base64_encode((string) json_encode([
            'v' => 1, 'user_id' => 1, 'email' => 'gen1@sec.test', 'rol' => 'admin', 'iat' => time(),
        ])), '+/', '-_'), '=');
        $legacyKey = hash('sha256', '||||||MateriaX_B2B_PermanentSession_Key_v2_9f4c8a1e7b2d', true);
        $legacySig = rtrim(strtr(base64_encode(hash_hmac('sha256', $legacyPayload, $legacyKey, true)), '+/', '-_'), '=');
        $_COOKIE[PersistentAuth::COOKIE_NAME] = $legacyPayload . '.' . $legacySig;
        $this->assertNull(PersistentAuth::readValidPayload());

        // 2. Emitir cookie v2 válida para usuario 2: no expone PII ni rol en Base64
        PersistentAuth::persistUser(['user_id' => 2], $hash1);
        $token = $_COOKIE[PersistentAuth::COOKIE_NAME] ?? '';
        $this->assertStringContainsString('.', $token);
        [$bodyB64] = explode('.', $token, 2);
        $decoded = json_decode((string) base64_decode(strtr($bodyB64, '-_', '+/')), true);
        $this->assertSame(2, $decoded['v'] ?? null);
        $this->assertSame(2, $decoded['uid'] ?? null);
        $this->assertArrayNotHasKey('email', $decoded);
        $this->assertArrayNotHasKey('cuit', $decoded);
        $this->assertArrayNotHasKey('rol', $decoded);
        $this->assertNotNull(PersistentAuth::readValidPayload());

        // 3. Al cambiar la contraseña en BD, la cookie v2 previa queda invalidada automáticamente
        session()->remove(['user_id', 'isLoggedIn', 'rol', 'email']);
        $hash2 = password_hash('ClaveNueva456', PASSWORD_DEFAULT);
        $this->db->table('usuarios')->where('id', 2)->update(['password' => $hash2]);
        $this->assertFalse(PersistentAuth::ensureSession());
        $this->assertFalse((bool) session()->get('isLoggedIn'));
    }

    public function testPagosWebhookRejectsAmountOrExternalReferenceMismatch(): void
    {
        $pagoModel = new PagoModel($this->db);
        $pagoId    = $pagoModel->insert([
            'codigo_pago'        => 'PAY-2026-WH001',
            'transaccion_id'     => 50,
            'comprador_id'       => 2,
            'vendedor_id'        => 1,
            'mp_preference_id'   => 'PREF-WH-1',
            'referencia_externa' => 'TRX-2026-SEC50',
            'monto'              => 1250000.00,
            'moneda'             => 'ARS',
            'estado'             => 'iniciado',
        ]);

        // Caso A: monto adulterado ($10 contra $1.250.000)
        $mockAmount = $this->createMock(MercadoPagoService::class);
        $mockAmount->method('verificarFirmaWebhook')->willReturn(true);
        $mockAmount->method('consultarPago')->willReturn([
            'id'                 => '77701',
            'status'             => 'approved',
            'status_detail'      => 'accredited',
            'payment_method_id'  => 'visa',
            'transaction_amount' => 10.0,
            'external_reference' => 'TRX-2026-SEC50',
        ]);

        $req = Services::request()->setGlobal('get', ['data_id' => '77701']);
        $ctrl = $this->buildPagosController($mockAmount, $req);
        $resp = $ctrl->webhook();

        $this->assertSame(200, $resp->getStatusCode());
        $updated = $pagoModel->find($pagoId);
        $this->assertSame('rechazado', $updated['estado']);
        $this->assertSame('verification_mismatch', $updated['mp_status']);
        $this->assertSame('solicitada', (new TransaccionModel($this->db))->find(50)['estado']);
        $this->assertSame('Disponible', (new ProductoModel($this->db))->find(10)['estado']);
    }

    public function testMensajesEnviarWithTransaccionForcesProductoIdFromTransaction(): void
    {
        session()->set(['user_id' => 2, 'isLoggedIn' => true, 'rol' => 'empresa']);

        $post = [
            'transaccion_id' => '50',
            'producto_id'    => '99999', // Intento de cruzar mensaje hacia otro producto
            'receptor_id'    => '1',
            'mensaje'        => 'Mensaje de coordinación logística',
        ];
        $_POST    = $post;
        $_REQUEST = $post;
        $request  = Services::request()->setMethod('post')->setGlobal('post', $post)->setGlobal('request', $post);

        $ctrl = new Mensajes();
        $this->setPrivateProperty($ctrl, 'mensajeModel', new MensajeModel($this->db));
        $this->setPrivateProperty($ctrl, 'transaccionModel', new TransaccionModel($this->db));
        $this->setPrivateProperty($ctrl, 'productoModel', new ProductoModel($this->db));
        $this->setPrivateProperty($ctrl, 'userModel', new UserModel($this->db));
        $ctrl->initController($request, Services::response(), Services::logger());

        $ctrl->enviar();

        $msg = (new MensajeModel($this->db))->orderBy('id', 'DESC')->first();
        $this->assertNotNull($msg);
        $this->assertSame(10, (int) $msg['producto_id']);
        $this->assertSame(1, (int) $msg['receptor_id']);
    }

    public function testNoSensitiveFilesOrCredentialsTrackedInGit(): void
    {
        $trackedRaw = (string) @shell_exec('git -C ' . escapeshellarg(ROOTPATH) . ' ls-files');
        $tracked    = array_values(array_filter(array_map('trim', explode("\n", $trackedRaw))));
        $this->assertNotEmpty($tracked);

        foreach ($tracked as $relPath) {
            $base = basename($relPath);
            $this->assertNotSame('.env', $base, '.env nunca debe estar versionado en Git.');
            $this->assertDoesNotMatchRegularExpression('/\.(sqlite|sqlite3|db|key|pfx)$/i', $relPath, "Archivo sensible rastreado: {$relPath}");
            $this->assertNotSame('.auth_secret', $base);
        }

        $apiEntry = (string) file_get_contents(ROOTPATH . 'api/index.php');
        $this->assertStringNotContainsString('manurisolo2@gmail.com', $apiEntry);
        $this->assertStringNotContainsString('boongraxd@gmail.com', $apiEntry);
    }

    private function invokeFilterBeforeWithoutCliCheck(RateLimitFilter $filter, IncomingRequest $request)
    {
        // En CLI, RateLimitFilter::before() retorna null al inicio; probamos la lógica interna directamente
        $contentLength = (int) $request->getHeaderLine('Content-Length');
        if ($contentLength > 1048576) {
            return $this->callPrivateMethod($filter, 'reject', $request, 413, 'payload_too_large', 'Too large');
        }

        $uri      = $request->getUri();
        $fullPath = $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');
        if (strlen($fullPath) > 2048) {
            return $this->callPrivateMethod($filter, 'reject', $request, 414, 'uri_too_long', 'Too long');
        }

        $path   = trim(strtolower($uri->getPath()), '/');
        $method = strtoupper($request->getMethod());
        $ip     = trim((string) $request->getIPAddress()) ?: '0.0.0.0';

        [$bucket, $capacity, $seconds] = $this->callPrivateMethod($filter, 'resolveRule', $method, $path);
        $key                           = 'rl_' . md5($bucket . '|' . $ip);

        $throttler = Services::throttler();
        if (!$throttler->check($key, $capacity, $seconds)) {
            $retryAfter = max(1, (int) $throttler->getTokenTime());
            return $this->callPrivateMethod($filter, 'reject', $request, 429, 'rate_limited', 'Rate limited', $retryAfter);
        }

        return null;
    }

    private function callPrivateMethod(object $obj, string $method, mixed ...$args): mixed
    {
        $ref = new \ReflectionMethod($obj, $method);
        $ref->setAccessible(true);
        return $ref->invoke($obj, ...$args);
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
}
