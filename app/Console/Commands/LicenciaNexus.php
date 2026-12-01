<?php

namespace App\Console\Commands;

use App\Support\Licencia;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Ver o cambiar la licencia de esta instalación desde el servidor. Lo normal es que la controle el
 * panel de Solutions GT (y su próxima respuesta reemplaza lo que se ponga aquí); esto es para
 * instalaciones sin panel o para una emergencia con el panel caído.
 *
 *   php artisan nexus:licencia                          estado actual
 *   php artisan nexus:licencia --hasta=2026-12-31       pagado hasta esa fecha
 *   php artisan nexus:licencia --modo=SUSPENDIDO        solo lectura ya
 *   php artisan nexus:licencia --sin-vencimiento        sin vencimiento (instalación vendida)
 *   php artisan nexus:licencia --sincronizar            consultar el panel ahora
 */
class LicenciaNexus extends Command
{
    protected $signature = 'nexus:licencia
        {--hasta= : Último día pagado (AAAA-MM-DD)}
        {--sin-vencimiento : Quita el vencimiento (no pasa nunca de etapa)}
        {--modo= : NORMAL, FORZAR_ACTIVO (ignora el vencimiento) o SUSPENDIDO (solo lectura ya)}
        {--dias-aviso= : Días antes del vencimiento en que avisa a los administradores}
        {--dias-gracia= : Días de mora en que todo sigue funcionando}
        {--dias-restringido= : Días de mora, después de la gracia, sin crear registros nuevos}
        {--bloquear-facturacion= : si / no: en la etapa restringida tampoco se factura}
        {--contacto= : Cómo pagar o a quién llamar (se muestra en el aviso)}
        {--enlace-pago= : Enlace https para pagar (botón «Pagar ahora»)}
        {--quitar : Borra la licencia: la instalación queda sin ningún control}
        {--sincronizar : Consulta el panel ahora}';

    protected $description = 'Ver o cambiar la licencia (vencimiento y etapas de mora) de esta instalación.';

    public function handle(): int
    {
        if ($this->option('quitar')) {
            Licencia::quitar();
            $this->info('Licencia quitada: la instalación no tiene restricciones.');

            return self::SUCCESS;
        }

        if ($this->option('sincronizar')) {
            $error = Licencia::sincronizar();
            $error === null ? $this->info('Licencia actualizada desde el panel.') : $this->error($error);
            $this->mostrar();

            return $error === null ? self::SUCCESS : self::FAILURE;
        }

        $cambios = $this->cambios();
        if (is_string($cambios)) {
            $this->error($cambios);

            return self::FAILURE;
        }
        if ($cambios) {
            if (! Licencia::datos() && ! array_key_exists('vence_el', $cambios) && ($cambios['modo'] ?? 'NORMAL') === 'NORMAL') {
                $this->error('Primero indica el vencimiento con --hasta=AAAA-MM-DD (o --sin-vencimiento).');

                return self::FAILURE;
            }
            Licencia::guardar($cambios, 'COMANDO');
            $this->info('Licencia guardada.');
            if (Licencia::conPanel()) {
                $this->warn('Esta instalación consulta el panel: su próxima respuesta reemplaza estos cambios. Cámbialos también en el panel.');
            }
        }

        $this->mostrar();

        return self::SUCCESS;
    }

    /** @return array<string, mixed>|string Cambios pedidos, o el error. */
    private function cambios(): array|string
    {
        $c = [];
        if ($this->option('sin-vencimiento')) {
            $c['vence_el'] = null;
        } elseif (($hasta = $this->option('hasta')) !== null) {
            try {
                $fecha = CarbonImmutable::createFromFormat('!Y-m-d', (string) $hasta);
            } catch (Throwable) {
                $fecha = false;
            }
            if (! $fecha || $fecha->format('Y-m-d') !== $hasta) {
                return 'La fecha --hasta debe ser AAAA-MM-DD.';
            }
            $c['vence_el'] = $hasta;
        }
        if (($modo = $this->option('modo')) !== null) {
            $modo = strtoupper((string) $modo);
            if (! in_array($modo, Licencia::MODOS, true)) {
                return 'El modo debe ser '.implode(', ', Licencia::MODOS).'.';
            }
            $c['modo'] = $modo;
        }
        foreach (['dias-aviso' => 'dias_aviso', 'dias-gracia' => 'dias_gracia', 'dias-restringido' => 'dias_restringido'] as $opcion => $campo) {
            if (($v = $this->option($opcion)) !== null) {
                if (! ctype_digit((string) $v) || (int) $v > 365) {
                    return "--{$opcion} debe ser un número de 0 a 365.";
                }
                $c[$campo] = (int) $v;
            }
        }
        if (($v = $this->option('bloquear-facturacion')) !== null) {
            if (! in_array($v, ['si', 'sí', 'no'], true)) {
                return '--bloquear-facturacion debe ser si o no.';
            }
            $c['bloquear_facturacion'] = $v !== 'no';
        }
        if (($v = $this->option('contacto')) !== null) {
            $c['contacto'] = $v === '' ? null : mb_substr((string) $v, 0, 255);
        }
        if (($v = $this->option('enlace-pago')) !== null) {
            if ($v !== '' && ! str_starts_with((string) $v, 'https://')) {
                return 'El enlace de pago debe empezar con https://';
            }
            $c['enlace_pago'] = $v === '' ? null : $v;
        }

        return $c;
    }

    private function mostrar(): void
    {
        $l = Licencia::datos();
        if (! $l) {
            $this->line('Sin licencia: la instalación no tiene restricciones.'.(Licencia::conPanel() ? ' (Tiene panel configurado: usa --sincronizar.)' : ''));

            return;
        }
        $e = Licencia::estado();
        $f = fn ($d) => $d ? CarbonImmutable::parse($d)->format('d/m/Y') : '—';
        $this->table(['Dato', 'Valor'], [
            ['Etapa de hoy', Licencia::ETAPAS[$e['etapa']][0].($e['dias'] > 0 ? " ({$e['dias']} días de mora)" : '')],
            ['Pagado hasta', $l->vence_el ? $f($l->vence_el) : 'sin vencimiento'],
            ['Siguiente etapa', $e['siguiente'] ? $f($e['siguiente']) : '—'],
            ['Modo', $l->modo],
            ['Días: aviso / gracia / restringido', "{$l->dias_aviso} / {$l->dias_gracia} / {$l->dias_restringido}"],
            ['Facturar en restringido', $l->bloquear_facturacion ? 'no' : 'sí'],
            ['Contacto', $l->contacto ?? '—'],
            ['Enlace de pago', $l->enlace_pago ?? '—'],
            ['Origen', $l->origen],
            ['Última consulta al panel', $l->consultado_en ?? '—'],
            ['Último error del panel', $l->ultimo_error ?? '—'],
        ]);
    }
}
