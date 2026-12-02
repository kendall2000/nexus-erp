<?php

namespace Tests\Feature;

use App\Support\Licencia;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\EsquemaNexus;
use Tests\TestCase;

/**
 * Licencia de la instalación (clientes en renta): etapas de mora, qué bloquea cada una, el aviso,
 * el comando nexus:licencia y la consulta firmada al panel de Solutions GT.
 */
class LicenciaTest extends TestCase
{
    use EsquemaNexus;

    private string $clavePrivada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquema();
        $par = sodium_crypto_sign_keypair();
        $this->clavePrivada = sodium_crypto_sign_secretkey($par);
        config(['licencia.url' => '', 'licencia.id' => 'acme', 'licencia.token' => 'token-acme',
            'licencia.clave_publica' => base64_encode(sodium_crypto_sign_publickey($par))]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function hoy(string $fecha): void
    {
        Carbon::setTestNow($fecha.' 10:00:00');
        CarbonImmutable::setTestNow($fecha.' 10:00:00');
    }

    private function firmada(array $datos): array
    {
        $crudo = json_encode($datos + ['instalacion' => 'acme', 'emitido_en' => now()->toIso8601String(), 'modo' => 'NORMAL']);

        return ['datos' => base64_encode($crudo), 'firma' => base64_encode(sodium_crypto_sign_detached($crudo, $this->clavePrivada))];
    }

    public function test_las_etapas_avanzan_con_los_dias_de_mora(): void
    {
        $this->assertSame(Licencia::AL_DIA, Licencia::etapa()); // sin licencia: sin control

        Licencia::guardar(['vence_el' => '2026-11-30'], 'COMANDO'); // aviso 7, gracia 7, restringido 8
        $etapas = [];
        foreach (['2026-11-22', '2026-11-23', '2026-11-30', '2026-12-01', '2026-12-07', '2026-12-08', '2026-12-15', '2026-12-16', '2027-03-01'] as $fecha) {
            $this->hoy($fecha);
            $etapas[$fecha] = Licencia::etapa();
        }
        $this->assertSame([
            '2026-11-22' => 'AL_DIA', '2026-11-23' => 'POR_VENCER', '2026-11-30' => 'POR_VENCER',
            '2026-12-01' => 'GRACIA', '2026-12-07' => 'GRACIA', '2026-12-08' => 'RESTRINGIDO',
            '2026-12-15' => 'RESTRINGIDO', '2026-12-16' => 'SOLO_LECTURA', '2027-03-01' => 'SOLO_LECTURA',
        ], $etapas);
        $this->assertSame('2026-12-16', $this->estadoEn('2026-12-10')['siguiente']->format('Y-m-d'));

        // Los modos manuales del panel mandan sobre la fecha.
        Licencia::guardar(['modo' => 'FORZAR_ACTIVO'], 'PANEL');
        $this->assertSame(Licencia::AL_DIA, Licencia::etapa());
        $this->hoy('2026-11-01');
        Licencia::guardar(['modo' => 'SUSPENDIDO'], 'PANEL');
        $this->assertSame(Licencia::SOLO_LECTURA, Licencia::etapa());
        Licencia::guardar(['modo' => 'NORMAL', 'vence_el' => null], 'PANEL');
        $this->assertSame(Licencia::AL_DIA, Licencia::etapa()); // sin vencimiento
    }

    private function estadoEn(string $fecha): array
    {
        $this->hoy($fecha);

        return Licencia::estado();
    }

    public function test_restringido_no_deja_crear_pero_si_consultar_editar_facturar_y_cobrar(): void
    {
        $admin = $this->crearUsuario();
        Licencia::guardar(['vence_el' => '2026-11-30', 'contacto' => 'pagos@solutionsgt.com'], 'PANEL');
        $this->hoy('2026-12-10');

        $this->actingAs($admin)->post(route('clientes.store'), ['nombre' => 'Nuevo'])
            ->assertRedirect()->assertSessionHasErrors(['licencia' => 'El servicio está restringido por pago pendiente: no se pueden crear registros nuevos. Para regularizarlo: pagos@solutionsgt.com.']);
        $this->assertSame(0, DB::table('cliente')->count());
        $this->postJson(route('usuarios.store'), [])->assertStatus(423);

        // Editar, facturar, cobrar, cambiar de empresa y salir siguen.
        $this->put(route('empresas.update', 1), [])->assertSessionDoesntHaveErrors('licencia');
        $this->post(route('facturas.store'), [])->assertSessionDoesntHaveErrors('licencia');
        $this->post(route('pagos.store'), [])->assertSessionDoesntHaveErrors('licencia');
        $this->get(route('cuenta.seguridad'))->assertOk()->assertSee('Servicio restringido por pago pendiente')->assertSee('pagos@solutionsgt.com');

        // El panel puede bloquear también la facturación de ese cliente.
        Licencia::guardar(['bloquear_facturacion' => true], 'PANEL');
        $this->post(route('facturas.store'), [])->assertSessionHasErrors('licencia');
        $this->post(route('pagos.store'), [])->assertSessionDoesntHaveErrors('licencia');
    }

    public function test_solo_lectura_no_deja_guardar_nada_pero_si_entrar_y_consultar(): void
    {
        $admin = $this->crearUsuario();
        Licencia::guardar(['vence_el' => '2026-11-30'], 'PANEL');
        $this->hoy('2026-12-20');

        $this->actingAs($admin)->put(route('empresas.update', 1), [])->assertSessionHasErrors(['licencia' => 'El sistema está en solo lectura por pago pendiente: no se pueden guardar cambios. Comunícate con tu proveedor del sistema.']);
        $this->post(route('pagos.store'), [])->assertSessionHasErrors('licencia');
        $this->get(route('cuenta.seguridad'))->assertOk()->assertSee('Servicio suspendido')->assertSee('Tu información está intacta');
        $this->post(route('logout'))->assertSessionDoesntHaveErrors('licencia');
        $this->assertGuest();

        // Al pagar (el panel corre el vencimiento) vuelve todo de inmediato.
        Licencia::guardar(['vence_el' => '2027-01-31'], 'PANEL');
        $this->actingAs($admin)->put(route('empresas.update', 1), [])->assertSessionDoesntHaveErrors('licencia');
        $this->get(route('cuenta.seguridad'))->assertDontSee('Servicio suspendido');
    }

    public function test_el_aviso_previo_solo_lo_ven_los_administradores(): void
    {
        $admin = $this->crearUsuario();
        $marta = $this->crearUsuario(['username' => 'marta', 'email' => 'marta@nexus.test'], 'Ventas');
        Licencia::guardar(['vence_el' => '2026-11-30', 'enlace_pago' => 'https://pagos.solutionsgt.com/acme'], 'PANEL');

        $this->hoy('2026-11-27');
        $this->actingAs($admin)->get(route('cuenta.seguridad'))->assertSee('vence el 30/11/2026 (en 3 días)')->assertSee('https://pagos.solutionsgt.com/acme');
        $this->actingAs($marta)->get(route('cuenta.seguridad'))->assertDontSee('El servicio vence pronto');

        $this->hoy('2026-12-02'); // en gracia lo ven todos
        $this->actingAs($marta)->get(route('cuenta.seguridad'))->assertSee('a partir del 08/12/2026 no se podrán crear registros nuevos');

        // Un enlace que no es https no se muestra.
        Licencia::guardar(['enlace_pago' => 'javascript:alert(1)'], 'PANEL');
        $this->actingAs($marta)->get(route('cuenta.seguridad'))->assertDontSee('javascript:alert(1)')->assertDontSee('Pagar ahora');
    }

    public function test_el_panel_firma_la_licencia_y_la_instalacion_la_aplica(): void
    {
        config(['licencia.url' => 'https://panel.test']);
        $this->hoy('2026-12-20');
        Licencia::guardar(['vence_el' => '2026-11-30'], 'PANEL'); // en solo lectura

        Http::fake(['panel.test/api/nexus/licencia' => Http::sequence()
            ->push($this->firmada(['vence_el' => '2027-01-31', 'dias_gracia' => 3, 'contacto' => 'Pagos: 5555-5555']))
            ->push('', 500)]);
        $this->assertNull(Licencia::sincronizar());
        $this->assertSame(Licencia::AL_DIA, Licencia::etapa());
        $this->assertSame(['2027-01-31', 3, 'Pagos: 5555-5555', 'PANEL'], [Licencia::datos()->vence_el, (int) Licencia::datos()->dias_gracia, Licencia::datos()->contacto, Licencia::datos()->origen]);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer token-acme') && $r['instalacion'] === 'acme' && $r['usuarios_activos'] === 0);

        // Respuestas que no se aceptan: la licencia no cambia.
        $vieja = $this->firmada(['vence_el' => '2026-11-30', 'emitido_en' => now()->subDay()->toIso8601String()]);
        $otra = $this->firmada(['vence_el' => '2030-01-01', 'instalacion' => 'beta']);
        $falsa = ['datos' => base64_encode(json_encode(['instalacion' => 'acme', 'modo' => 'FORZAR_ACTIVO', 'emitido_en' => now()->toIso8601String()])), 'firma' => base64_encode(str_repeat('x', 64))];
        $this->assertSame('La respuesta del panel es más vieja que la última aplicada.', Licencia::aplicarRespuesta($vieja));
        $this->assertSame('La respuesta es de otra instalación.', Licencia::aplicarRespuesta($otra));
        $this->assertSame('La firma de la respuesta no es del panel.', Licencia::aplicarRespuesta($falsa));
        $this->assertSame('2027-01-31', Licencia::datos()->vence_el);

        // Si el panel no responde, se queda con lo último que supo y no reintenta enseguida.
        $this->hoy('2026-12-21');
        $this->assertTrue(Licencia::tocaSincronizar());
        $this->assertSame('El panel respondió 500.', Licencia::sincronizar());
        $this->assertSame(['2027-01-31', 'El panel respondió 500.'], [Licencia::datos()->vence_el, Licencia::datos()->ultimo_error]);
        $this->assertFalse(Licencia::tocaSincronizar());
    }

    public function test_el_aviso_del_panel_hace_consultar_al_instante(): void
    {
        $this->post(route('licencia.sincronizar'))->assertNotFound(); // sin panel configurado

        config(['licencia.url' => 'https://panel.test']);
        $this->hoy('2026-12-20');
        Licencia::guardar(['modo' => 'SUSPENDIDO'], 'PANEL');
        Http::fake(['panel.test/*' => Http::response($this->firmada(['vence_el' => '2027-01-31']))]);

        // Sin sesión ni token CSRF: no trae datos, solo hace que la instalación pregunte.
        $this->postJson(route('licencia.sincronizar'), ['modo' => 'FORZAR_ACTIVO'])->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame(['NORMAL', Licencia::AL_DIA], [Licencia::datos()->modo, Licencia::etapa()]);
    }

    public function test_el_comando_cambia_y_muestra_la_licencia(): void
    {
        $this->artisan('nexus:licencia')->expectsOutputToContain('Sin licencia')->assertSuccessful();
        $this->artisan('nexus:licencia', ['--modo' => 'NORMAL'])->expectsOutputToContain('--hasta')->assertFailed();
        $this->artisan('nexus:licencia', ['--hasta' => '2026-02-30'])->expectsOutputToContain('AAAA-MM-DD')->assertFailed();
        $this->artisan('nexus:licencia', ['--enlace-pago' => 'http://x'])->expectsOutputToContain('https://')->assertFailed();

        $this->hoy('2026-12-10');
        $this->artisan('nexus:licencia', ['--hasta' => '2026-11-30', '--bloquear-facturacion' => 'si', '--contacto' => 'Kendall'])
            ->expectsOutputToContain('Restringido (10 días de mora)')->assertSuccessful();
        $this->assertTrue(Licencia::bloqueaFacturacion());
        $this->assertSame('COMANDO', Licencia::datos()->origen);

        $this->artisan('nexus:licencia', ['--quitar' => true])->assertSuccessful();
        $this->assertNull(Licencia::datos());
    }
}
