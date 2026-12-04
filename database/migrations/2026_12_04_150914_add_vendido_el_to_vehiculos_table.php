<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vehículo vendido (04/12/2026, Antony, cliente 1270: vendió su Hiace A3Y709 y el comprador quiere un préstamo
 * con el mismo auto). El estado 'vendido' ya existía en `vehiculos.estado`.
 *
 * - vendido_el: el día de la venta (null mientras no se venda, o si se deshace la venta).
 * - La placa era UNIQUE en toda la tabla, así que el comprador no podía registrarla. Ahora solo es única entre
 *   los vehículos que NO están vendidos: `placa_activa` es la placa, o NULL si el vehículo se vendió (MySQL
 *   admite varios NULL en un índice único). El vendido queda en la ficha del vendedor como historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->date('vendido_el')->nullable()->after('estado');
            $table->string('placa_activa', 10)->nullable()->after('placa')
                ->storedAs("IF(estado = 'vendido', NULL, placa)");
        });

        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropUnique('vehiculos_placa_unique');
            $table->index('placa');
            $table->unique('placa_activa');
        });
    }

    public function down(): void
    {
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropUnique(['placa_activa']);
            $table->dropIndex(['placa']);
            $table->dropColumn(['placa_activa', 'vendido_el']);
        });

        // Volver a la placa única en toda la tabla falla si quedó una placa repetida (vendida y vuelta a registrar).
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->unique('placa');
        });
    }
};
