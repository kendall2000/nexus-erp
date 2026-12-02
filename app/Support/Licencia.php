<?php

namespace App\Support;

use App\Models\Core\Empresa;
use App\Models\Core\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Licencia de la instalación (clientes en renta) y sus etapas de mora:
 *
 *   AL_DIA → POR_VENCER (aviso a los administradores) → GRACIA (aviso a todos, todo funciona)
 *   → RESTRINGIDO (no se crean registros nuevos) → SOLO_LECTURA (solo consultar y exportar).
 *
 * Nunca se borra ni se cambia un dato: las etapas solo bloquean escrituras (middleware LicenciaVigente).
 * La fila de la tabla «licencia» la escribe el panel de Solutions GT (sincronizar(), respuesta firmada con
 * Ed25519) o el comando `nexus:licencia`. Sin fila, no hay restricción alguna (instalaciones vendidas).
 */
class Licencia
{
    public const AL_DIA = 'AL_DIA';

    public const POR_VENCER = 'POR_VENCER';

    public const GRACIA = 'GRACIA';

    public const RESTRINGIDO = 'RESTRINGIDO';

    public const SOLO_LECTURA = 'SOLO_LECTURA';

    /** Etapa => [etiqueta, color del badge]. */
    public const ETAPAS = [
        self::AL_DIA => ['Al día', 'success'],
        self::POR_VENCER => ['Por vencer', 'warning'],
        self::GRACIA => ['En período de gracia', 'warning'],
        self::RESTRINGIDO => ['Restringido', 'danger'],
        self::SOLO_LECTURA => ['Solo lectura', 'danger'],
    ];

    public const MODOS = ['NORMAL', 'FORZAR_ACTIVO', 'SUSPENDIDO'];

    /** Campos que manda el panel (y que puede cambiar el comando). */
    private const CAMPOS = ['vence_el', 'modo', 'dias_aviso', 'dias_gracia', 'dias_restringido', 'bloquear_facturacion', 'contacto', 'enlace_pago'];

    private static ?object $fila = null;

    private static bool $leida = false;

    /** Fila de la licencia (null: sin control). Una lectura por petición. */
    public static function datos(): ?object
    {
        if (! self::$leida) {
            try {
                self::$fila = DB::table('licencia')->where('id_licencia', 1)->first();
            } catch (Throwable) {
                self::$fila = null; // tabla aún sin migrar: sin restricciones
            }
            self::$leida = true;
        }

        return self::$fila;
    }

    public static function olvidar(): void
    {
        self::$fila = null;
        self::$leida = false;
    }

    /**
     * Estado de hoy: etapa, días de mora (negativos = faltan), vencimiento y fecha en que empieza
     * la siguiente etapa.
     *
     * @return array{etapa: string, dias: int|null, vence_el: CarbonImmutable|null, siguiente: CarbonImmutable|null}
     */
    public static function estado(?CarbonImmutable $hoy = null): array
    {
        $l = self::datos();
        $sinControl = ['etapa' => self::AL_DIA, 'dias' => null, 'vence_el' => null, 'siguiente' => null];
        if (! $l || $l->modo === 'FORZAR_ACTIVO') {
            return $sinControl;
        }
        $vence = $l->vence_el ? CarbonImmutable::parse($l->vence_el)->startOfDay() : null;
        if ($l->modo === 'SUSPENDIDO') {
            return ['etapa' => self::SOLO_LECTURA, 'dias' => null, 'vence_el' => $vence, 'siguiente' => null];
        }
        if (! $vence) {
            return $sinControl;
        }

        $hoy = ($hoy ?? CarbonImmutable::now())->startOfDay();
        $dias = (int) round($vence->diffInDays($hoy, false)); // > 0: días de mora
        $gracia = (int) $l->dias_gracia;
        $restringido = (int) $l->dias_restringido;

        [$etapa, $siguiente] = match (true) {
            $dias <= 0 && -$dias > (int) $l->dias_aviso => [self::AL_DIA, null],
            $dias <= 0 => [self::POR_VENCER, $vence->addDay()],
            $dias <= $gracia => [self::GRACIA, $vence->addDays($gracia + 1)],
            $dias <= $gracia + $restringido => [self::RESTRINGIDO, $vence->addDays($gracia + $restringido + 1)],
            default => [self::SOLO_LECTURA, null],
        };

        return ['etapa' => $etapa, 'dias' => $dias, 'vence_el' => $vence, 'siguiente' => $siguiente];
    }

    public static function etapa(): string
    {
        return self::estado()['etapa'];
    }

    /** En la etapa restringida tampoco se factura (lo decide el panel por cliente). */
    public static function bloqueaFacturacion(): bool
    {
        return (bool) (self::datos()->bloquear_facturacion ?? false);
    }

    /**
     * Aviso para la barra del sistema, o null si no hay que mostrar nada a este usuario.
     *
     * @return array{etapa: string, color: string, titulo: string, texto: string, contacto: ?string, enlace: ?string}|null
     */
    public static function aviso(?Usuario $usuario): ?array
    {
        $e = self::estado();
        if ($e['etapa'] === self::AL_DIA || ! $usuario) {
            return null;
        }
        if ($e['etapa'] === self::POR_VENCER && ! $usuario->esAdministradorGeneral()) {
            return null; // el aviso previo solo lo ve quien administra la instalación
        }
        $f = fn (?CarbonImmutable $d) => $d?->format('d/m/Y');
        $facturar = self::bloqueaFacturacion() ? 'tampoco se puede facturar' : 'sí se puede facturar y registrar cobros';

        [$titulo, $texto] = match ($e['etapa']) {
            self::POR_VENCER => ['El servicio vence pronto', 'El servicio de Nexus vence el '.$f($e['vence_el']).($e['dias'] === 0 ? ' (hoy)' : ' (en '.-$e['dias'].' '.(-$e['dias'] === 1 ? 'día' : 'días').')').'. Realiza el pago para evitar interrupciones.'],
            self::GRACIA => ['Pago pendiente', 'El servicio venció el '.$f($e['vence_el']).'. Todo sigue funcionando, pero a partir del '.$f($e['siguiente']).' no se podrán crear registros nuevos.'],
            self::RESTRINGIDO => ['Servicio restringido por pago pendiente', 'No se pueden crear registros nuevos ('.$facturar.'). Puedes consultar, editar y exportar tu información. A partir del '.$f($e['siguiente']).' el sistema quedará en solo lectura.'],
            default => ['Servicio suspendido', 'El sistema está en solo lectura por pago pendiente. Tu información está intacta: puedes consultarla y exportarla. Al registrarse el pago todo vuelve a la normalidad de inmediato.'],
        };
        $l = self::datos();
        $enlace = (string) ($l->enlace_pago ?? '');

        return [
            'etapa' => $e['etapa'],
            'color' => $e['etapa'] === self::POR_VENCER || $e['etapa'] === self::GRACIA ? 'warning' : 'danger',
            'titulo' => $titulo,
            'texto' => $texto,
            'contacto' => $l->contacto ?? null,
            'enlace' => str_starts_with($enlace, 'https://') ? $enlace : null,
        ];
    }

    /** Mensaje cuando la etapa no deja hacer una acción. */
    public static function mensajeBloqueo(): string
    {
        $base = self::etapa() === self::SOLO_LECTURA
            ? 'El sistema está en solo lectura por pago pendiente: no se pueden guardar cambios.'
            : 'El servicio está restringido por pago pendiente: no se pueden crear registros nuevos.';
        $contacto = self::datos()->contacto ?? null;

        return $base.($contacto ? ' Para regularizarlo: '.$contacto.'.' : ' Comunícate con tu proveedor del sistema.');
    }

    /**
     * Guarda la licencia (comando o panel). Solo los campos conocidos; los demás se ignoran.
     */
    public static function guardar(array $datos, string $origen): void
    {
        $datos = array_intersect_key($datos, array_flip([...self::CAMPOS, 'emitido_en', 'consultado_en', 'intentado_en', 'ultimo_error']));
        $actual = DB::table('licencia')->where('id_licencia', 1)->exists();
        $fila = array_merge($datos, ['origen' => $origen, 'updated_at' => now()]);
        if ($actual) {
            DB::table('licencia')->where('id_licencia', 1)->update($fila);
        } else {
            DB::table('licencia')->insert($fila + ['id_licencia' => 1]);
        }
        self::olvidar();
    }

    /** Quita la licencia: la instalación queda sin control (instalación vendida). */
    public static function quitar(): void
    {
        DB::table('licencia')->where('id_licencia', 1)->delete();
        self::olvidar();
    }

    // ── Panel de control ───────────────────────────────────────────────────

    public static function conPanel(): bool
    {
        return config('licencia.url') !== '' && config('licencia.token') !== '' && config('licencia.clave_publica') !== '' && config('licencia.id') !== '';
    }

    /** Toca consultar el panel: pasó el intervalo, o falló hace más de unos minutos. */
    public static function tocaSincronizar(): bool
    {
        if (! self::conPanel()) {
            return false;
        }
        $l = self::datos();
        if (! $l) {
            return true;
        }
        if ($l->intentado_en && CarbonImmutable::parse($l->intentado_en)->gt(now()->subMinutes(config('licencia.minutos_reintento')))) {
            return false;
        }

        return ! $l->consultado_en || CarbonImmutable::parse($l->consultado_en)->lt(now()->subHours(max(1, config('licencia.horas_consulta'))));
    }

    /** Consulta el panel si toca (después de responder la petición; una a la vez). */
    public static function sincronizarSiToca(): void
    {
        if (! self::tocaSincronizar()) {
            return;
        }
        try {
            Cache::lock('nexus-licencia-sincronizar', 30)->get(fn () => self::sincronizar());
        } catch (Throwable) {
            // sin caché de bloqueos: la próxima petición lo intenta de nuevo
        }
    }

    /**
     * Pregunta al panel el estado de esta instalación y lo guarda. Si el panel no responde o la
     * respuesta no es válida, se queda con lo último que supo (nunca castiga por una falla del panel).
     *
     * @return string|null null si se actualizó; el motivo si no.
     */
    public static function sincronizar(): ?string
    {
        if (! self::conPanel()) {
            return 'Falta configurar el panel (NEXUS_LICENCIA_URL, _ID, _TOKEN y _CLAVE_PUBLICA).';
        }

        try {
            $respuesta = Http::timeout(8)->acceptJson()->withToken(config('licencia.token'))
                ->post(config('licencia.url').'/api/nexus/licencia', self::informe());
            $error = $respuesta->successful() ? self::aplicarRespuesta((array) $respuesta->json()) : 'El panel respondió '.$respuesta->status().'.';
        } catch (Throwable $e) {
            $error = 'No se pudo conectar con el panel: '.mb_substr($e->getMessage(), 0, 150);
        }

        if ($error !== null) {
            if (self::datos()) {
                DB::table('licencia')->where('id_licencia', 1)->update(['intentado_en' => now(), 'ultimo_error' => mb_substr($error, 0, 255)]);
                self::olvidar();
            }
        }

        return $error;
    }

    /** Lo que la instalación informa al panel en cada consulta (sirve también de monitoreo). */
    private static function informe(): array
    {
        $contar = function (callable $consulta): ?int {
            try {
                return (int) $consulta();
            } catch (Throwable) {
                return null;
            }
        };

        return [
            'instalacion' => config('licencia.id'),
            'url' => config('app.url'),
            'version' => config('licencia.version'),
            'usuarios_activos' => $contar(fn () => Usuario::query()->where('activo', true)->count()),
            'empresas_activas' => $contar(fn () => Empresa::query()->where('activo', true)->count()),
            'etapa' => self::etapa(),
        ];
    }

    /**
     * Comprueba la firma y aplica la respuesta del panel: {datos: base64(JSON), firma: base64(Ed25519)}.
     */
    public static function aplicarRespuesta(array $respuesta): ?string
    {
        $crudo = base64_decode((string) ($respuesta['datos'] ?? ''), true);
        $firma = base64_decode((string) ($respuesta['firma'] ?? ''), true);
        $clave = base64_decode((string) config('licencia.clave_publica'), true);
        if ($crudo === false || $crudo === '' || $firma === false || strlen($firma) !== SODIUM_CRYPTO_SIGN_BYTES || $clave === false || strlen($clave) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return 'La respuesta del panel no trae datos y firma válidos.';
        }
        if (! sodium_crypto_sign_verify_detached($firma, $crudo, $clave)) {
            return 'La firma de la respuesta no es del panel.';
        }

        $d = json_decode($crudo, true);
        if (! is_array($d) || ($d['instalacion'] ?? null) !== config('licencia.id')) {
            return 'La respuesta es de otra instalación.';
        }
        try {
            $emitido = CarbonImmutable::parse((string) ($d['emitido_en'] ?? ''));
        } catch (Throwable) {
            return 'La respuesta no trae su fecha.';
        }
        $anterior = self::datos()?->emitido_en;
        if ($emitido->gt(now()->addMinutes(10)) || ($anterior && $emitido->lt(CarbonImmutable::parse($anterior)))) {
            return 'La respuesta del panel es más vieja que la última aplicada.';
        }
        if (! in_array($d['modo'] ?? null, self::MODOS, true)) {
            return 'El modo de la licencia no es válido.';
        }
        $vence = $d['vence_el'] ?? null;
        if ($vence !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $vence)) {
            return 'La fecha de vencimiento no es válida.';
        }
        $dias = fn (string $campo, int $defecto) => max(0, min(365, (int) ($d[$campo] ?? $defecto)));

        self::guardar([
            'vence_el' => $vence,
            'modo' => $d['modo'],
            'dias_aviso' => $dias('dias_aviso', 7),
            'dias_gracia' => $dias('dias_gracia', 7),
            'dias_restringido' => $dias('dias_restringido', 8),
            'bloquear_facturacion' => (bool) ($d['bloquear_facturacion'] ?? false),
            'contacto' => isset($d['contacto']) ? mb_substr((string) $d['contacto'], 0, 255) : null,
            'enlace_pago' => isset($d['enlace_pago']) ? mb_substr((string) $d['enlace_pago'], 0, 500) : null,
            'emitido_en' => $emitido->setTimezone(date_default_timezone_get())->format('Y-m-d H:i:s'),
            'consultado_en' => now(),
            'intentado_en' => null,
            'ultimo_error' => null,
        ], 'PANEL');

        return null;
    }
}
