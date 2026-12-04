<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El excedente de redondeo de la cuota cuenta como utilidad (04/12/2026, Antony): la estadística de caja
 * guarda sus cifras por día y por mes, así que necesita dónde guardar el excedente cobrado.
 *
 * - cache_credit_totals.excedente: el del día.
 * - cache_resumen_mensual.excedente: el del mes (ya va sumado dentro de `total`).
 * En 0 hasta que la estadística recalcule ese mes; antes del 11/09/2026 no hubo excedente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cache_credit_totals', function (Blueprint $table) {
            $table->decimal('excedente', 14, 2)->default(0)->after('mora');
        });
        Schema::table('cache_resumen_mensual', function (Blueprint $table) {
            $table->decimal('excedente', 14, 2)->default(0)->after('diario');
        });
    }

    public function down(): void
    {
        Schema::table('cache_credit_totals', function (Blueprint $table) {
            $table->dropColumn('excedente');
        });
        Schema::table('cache_resumen_mensual', function (Blueprint $table) {
            $table->dropColumn('excedente');
        });
    }
};
