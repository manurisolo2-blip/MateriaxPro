<?php

namespace Tests\Unit;

use App\Controllers\Tema;
use CodeIgniter\HTTP\{RedirectResponse, URI, UserAgent};
use CodeIgniter\Test\CIUnitTestCase;
use Config\{App, Services};

/**
 * Verifica el soporte completo de modo oscuro server-side (Zero-JS)
 * en vistas públicas, paneles autenticados, páginas de error y hojas de estilo.
 *
 * @internal
 */
final class DarkModeTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        unset($_COOKIE['mx_theme']);
        $_POST                  = [];
        $_SERVER['QUERY_STRING'] = '';
    }

    protected function tearDown(): void
    {
        unset($_COOKIE['mx_theme']);
        $_POST                  = [];
        $_SERVER['QUERY_STRING'] = '';
        session()->destroy();
        Services::reset(true);
        parent::tearDown();
    }

    public function testWelcomeDefaultThemeIsLightWithToggleAndZeroJs(): void
    {
        $html = view('welcome_message', ['pageTitle' => 'MateriaX']);

        $this->assertStringContainsString('<html lang="es" data-theme="light">', $html);
        $this->assertStringContainsString('action="' . site_url('tema') . '"', $html);
        $this->assertStringContainsString('aria-pressed="false"', $html);
        $this->assertStringContainsString('name="tema" value="dark"', $html);
        $this->assertStringNotContainsStringIgnoringCase('<script', $html);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $html);
    }

    public function testAllCoreViewsAndStandaloneErrorPagesHonorDarkThemeCookie(): void
    {
        $_COOKIE['mx_theme'] = 'dark';

        $welcome = view('welcome_message', ['pageTitle' => 'MateriaX']);
        $this->assertStringContainsString('<html lang="es" data-theme="dark">', $welcome);
        $this->assertStringContainsString('aria-pressed="true"', $welcome);
        $this->assertStringContainsString('name="tema" value="light"', $welcome);
        $this->assertStringNotContainsStringIgnoringCase('<script', $welcome);

        $login = view('auth/login');
        $this->assertStringContainsString('<html lang="es" data-theme="dark">', $login);
        $this->assertStringContainsString('aria-pressed="true"', $login);

        session()->set(['user_id' => 1, 'isLoggedIn' => true, 'rol' => 'admin']);

        $productos = view('productos/index', [
            'productos'    => [],
            'busqueda'     => '',
            'filtroActual' => '',
        ]);
        $this->assertStringContainsString('<html lang="es" data-theme="dark">', $productos);

        $panel = view('panel/index', [
            'user' => [
                'nombre'    => 'Plásticos Centro S.A.',
                'cuit'      => '30-71234567-9',
                'rubro'     => 'Rotomoldeo',
                'ciudad'    => 'Río Tercero',
                'provincia' => 'Córdoba',
            ],
            'solicitudesPendientes' => 0,
            'totalLotes'            => 0,
            'lotesDisponibles'      => 0,
            'totalKilos'            => 0,
            'valorEstimado'         => 0,
            'totalPlantas'          => 0,
            'misProductos'          => [],
            'lotesMercado'          => [],
        ]);
        $this->assertStringContainsString('<html lang="es" data-theme="dark">', $panel);

        $admin = view('admin/dashboard', [
            'totalPendientes'    => 0,
            'empresasActivas'    => 0,
            'totalLotes'         => 0,
            'totalKg'            => 0,
            'empresasPendientes' => [],
            'empresasAuditadas'  => [],
        ]);
        $this->assertStringContainsString('<html lang="es" data-theme="dark">', $admin);

        $cert = view('certificados/ver', [
            'certificado' => [
                'codigo_certificado'    => 'CERT-MX-001',
                'transaccion_id'        => 10,
                'codigo_operacion'      => 'TRX-2026-00001',
                'fecha_emision'         => '2026-05-01 10:00:00',
                'generadora_nombre'     => 'Generadora S.A.',
                'generadora_cuit'       => '30-11111111-1',
                'generadora_ciudad'     => 'Río Tercero',
                'generadora_provincia'  => 'Córdoba',
                'revalorizadora_nombre' => 'Recicladora S.A.',
                'revalorizadora_cuit'   => '30-22222222-2',
                'revalorizadora_ciudad' => 'Córdoba',
                'revalorizadora_provincia' => 'Córdoba',
                'producto_nombre'       => 'PEAD Molido',
                'tipo_polimero'         => 'Polietileno (PE)',
                'kg_recuperados'        => 1000,
                'co2_evitado_kg'        => 1500,
                'mwh_ahorrado'          => 4.2,
                'norma_referencia'      => 'ISO 14044',
            ],
        ]);
        $this->assertStringContainsString('<html lang="es" data-theme="dark">', $cert);
        $this->assertStringContainsString('class="brand-isotipo"', $cert);

        foreach (['errors/html/error_404', 'errors/html/error_400', 'errors/html/production'] as $errView) {
            $errHtml = view($errView, ['message' => 'Error de prueba']);
            $this->assertStringContainsString('<html lang="es" data-theme="dark">', $errHtml, "Falta data-theme=\"dark\" en {$errView}");
        }
    }

    public function testTemaControllerSetsCookieAndRedirectsSafely(): void
    {
        $post = ['tema' => 'dark', 'return_to' => 'productos?q=PE'];
        $_POST = $post;

        $request = new \CodeIgniter\HTTP\IncomingRequest(new App(), new URI('http://localhost/tema'), null, new UserAgent());
        $request->setMethod('post')->setGlobal('post', $post);

        $controller = new Tema();
        $controller->initController($request, Services::response(), Services::logger());

        $response = $controller->cambiar();
        $this->assertInstanceOf(RedirectResponse::class, $response);

        $cookie = $response->getCookie('mx_theme');
        $this->assertNotNull($cookie);
        $this->assertSame('dark', $cookie->getValue());
        $this->assertStringContainsString('productos?q=PE', $response->getHeaderLine('Location'));
    }

    public function testTemaControllerRejectsOpenRedirectTargets(): void
    {
        $unsafeTargets = [
            'https://evil.com/phish',
            '//evil.com/phish',
            '/\\evil.com',
            'tema',
            'tema/algo',
            "productos\r\nLocation: https://evil.com",
        ];

        foreach ($unsafeTargets as $target) {
            $post    = ['tema' => 'light', 'return_to' => $target];
            $request = new \CodeIgniter\HTTP\IncomingRequest(new App(), new URI('http://localhost/tema'), null, new UserAgent());
            $request->setMethod('post')->setGlobal('post', $post);

            $controller = new Tema();
            $controller->initController($request, Services::response(), Services::logger());

            $response = $controller->cambiar();
            $location = $response->getHeaderLine('Location');

            $this->assertStringNotContainsString('evil.com', $location, "Open redirect permitido para: {$target}");
            $this->assertSame(site_url('/'), $location, "Se esperaba fallback a inicio para: {$target}");
        }
    }

    public function testCssFilesDefineCompleteDarkThemeAndPrintReset(): void
    {
        $tokensCss  = (string) file_get_contents(ROOTPATH . 'public/css/tokens.css');
        $materiaxCss = (string) file_get_contents(ROOTPATH . 'public/css/materiax.css');

        $this->assertStringContainsString('html[data-theme="dark"]', $tokensCss);
        $this->assertStringContainsString('color-scheme: dark', $tokensCss);
        $this->assertStringContainsString('--color-chat-own-bg', $tokensCss);
        $this->assertStringContainsString('--color-table-row-hover', $tokensCss);

        $this->assertStringContainsString('.theme-toggle-btn', $materiaxCss);
        $this->assertStringContainsString('html[data-theme="dark"] .brand-isotipo', $materiaxCss);
        $this->assertStringContainsString('@media print', $materiaxCss);
        $this->assertStringContainsString('color-scheme: light', $materiaxCss);
    }
}
