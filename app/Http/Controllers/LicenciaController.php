<?php

namespace App\Http\Controllers;

use App\Support\Licencia;
use Illuminate\Http\JsonResponse;

/**
 * Aviso del panel de Solutions GT: «consulta tu licencia ya» (al registrar un pago, una prórroga o
 * una suspensión). No trae datos ni requiere sesión: la instalación vuelve a preguntar al panel y
 * solo aplica la respuesta firmada. Así un aviso falso no cambia nada.
 */
class LicenciaController extends Controller
{
    public function sincronizar(): JsonResponse
    {
        if (! Licencia::conPanel()) {
            return response()->json(['ok' => false], 404);
        }

        return response()->json(['ok' => Licencia::sincronizar() === null]);
    }
}
