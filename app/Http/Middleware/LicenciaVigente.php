<?php

namespace App\Http\Middleware;

use App\Support\Licencia;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

use function Illuminate\Support\defer;

/**
 * Aplica la etapa de la licencia (App\Support\Licencia) a lo que se intenta guardar:
 *  - RESTRINGIDO: no se crean registros nuevos (POST); editar, consultar y exportar sí. Facturar y
 *    registrar cobros también, salvo que el panel lo bloquee para ese cliente.
 *  - SOLO_LECTURA: ninguna escritura.
 * Consultar (GET) nunca se bloquea: el cliente siempre puede ver y exportar su información.
 * De paso, si toca, consulta al panel después de responder.
 */
class LicenciaVigente
{
    /** Siempre permitidas: entrar y salir, la cuenta propia, cambiar de empresa y los avisos del navegador. */
    private const SIEMPRE = [
        'login.store', 'logout', 'password.email', 'password.update', 'user-password.update', 'password.confirm.store',
        'two-factor.*', 'empresa-activa.cambiar', 'csp.reporte', 'licencia.sincronizar',
    ];

    /** Escrituras que en la etapa restringida dejan facturar (si el panel no lo bloquea). */
    private const FACTURACION = ['facturas.store', 'facturas.emitir', 'facturas.enviar'];

    public function handle(Request $request, Closure $next): Response
    {
        if (Licencia::tocaSincronizar()) {
            defer(fn () => Licencia::sincronizarSiToca());
        }

        if ($request->isMethodSafe() || $request->routeIs(...self::SIEMPRE) || ! $this->bloquea($request)) {
            return $next($request);
        }

        $mensaje = Licencia::mensajeBloqueo();
        if ($request->expectsJson()) {
            return response()->json(['message' => $mensaje], 423);
        }

        return back()->withInput()->withErrors(['licencia' => $mensaje]);
    }

    private function bloquea(Request $request): bool
    {
        $etapa = Licencia::etapa();
        if ($etapa === Licencia::SOLO_LECTURA) {
            return true;
        }
        if ($etapa !== Licencia::RESTRINGIDO) {
            return false;
        }
        if ($request->routeIs(...self::FACTURACION)) {
            return Licencia::bloqueaFacturacion();
        }

        // Solo lo nuevo (POST). Los cobros (pagos.*) se pueden registrar: es dinero que entra.
        return $request->isMethod('POST') && ! $request->routeIs('pagos.*');
    }
}
