<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Licencia de la instalación (una sola fila, la escribe App\Support\Licencia): vencimiento, días de
 * cada etapa de mora y lo último que respondió el panel. Sin fila, la instalación no tiene restricciones
 * (instalaciones vendidas y la original). Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('licencia')) {
            return;
        }
        Schema::create('licencia', function (Blueprint $t) {
            $t->unsignedTinyInteger('id_licencia')->primary();
            $t->date('vence_el')->nullable()->comment('Último día pagado; NULL = sin vencimiento');
            $t->string('modo', 20)->default('NORMAL')->comment('NORMAL | FORZAR_ACTIVO | SUSPENDIDO');
            $t->unsignedSmallInteger('dias_aviso')->default(7);
            $t->unsignedSmallInteger('dias_gracia')->default(7);
            $t->unsignedSmallInteger('dias_restringido')->default(8);
            $t->boolean('bloquear_facturacion')->default(false)->comment('En la etapa restringida tampoco se factura');
            $t->string('contacto', 255)->nullable();
            $t->string('enlace_pago', 500)->nullable();
            $t->string('origen', 10)->default('COMANDO')->comment('PANEL | COMANDO');
            $t->dateTime('emitido_en')->nullable()->comment('Fecha de la última respuesta firmada del panel');
            $t->dateTime('consultado_en')->nullable();
            $t->dateTime('intentado_en')->nullable();
            $t->string('ultimo_error', 255)->nullable();
            $t->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('licencia');
    }
};
