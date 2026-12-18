<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Caja propia del GPS (18/12/2026, Antony: «un módulo que no diga legal sino GPS, con lo mismo» — el
 * Excel «GPS. Ingreso Egreso» que el área lleva a mano). Tablas suyas, aparte de la caja del sistema
 * y de la del Área Legal:
 *
 *  - caja_gps_movimientos: cada renglón de las hojas mensuales. Un renglón puede traer a la vez un
 *    ingreso (lo cobrado por el equipo o la recarga, con su forma de pago) y egresos en dos rubros
 *    (Ruhavik y Penalidad).
 *  - caja_gps_equipos y caja_gps_recargas: el control de recargas de SIM de la hoja «Recarga» —cada
 *    equipo con su SIM y su modalidad— y lo recargado a cada uno por mes, que es el tercer rubro del
 *    egreso.
 *  - caja_gps_arqueos, caja_gps_entregas y caja_gps_cuentas_por_cobrar: el arqueo de caja chica del
 *    año (efectivo, Yape), las entregas de efectivo y la lista de cuentas por cobrar.
 *
 * De clientes y préstamos solo se LEE: los datos del cliente se copian al renglón y el enlace al
 * cliente y al préstamo es opcional y se suelta solo si el otro lado se borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caja_gps_movimientos', function (Blueprint $table) {
            $table->id();
            $table->date('fecha');
            // Mes al que pertenece el renglón (día 1). Casi siempre el de la fecha; en el Excel hay
            // renglones anotados en la hoja de un mes con fecha de otro, y el balance va por hoja.
            $table->date('periodo')->index();
            $table->string('descripcion');
            $table->string('placa', 40)->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('credit_id')->nullable()->constrained('credits')->nullOnDelete();
            $table->string('expediente', 20)->nullable();
            $table->string('codigo', 20)->nullable();
            $table->string('cliente_nombre', 160)->nullable();
            $table->decimal('monto_prestamo', 12, 2)->nullable();
            $table->decimal('ingreso', 12, 2)->default(0);
            $table->string('forma_pago', 30)->nullable();
            $table->decimal('egreso_ruhavik', 12, 2)->default(0);
            $table->decimal('egreso_penalidad', 12, 2)->default(0);
            $table->string('usuario', 60)->nullable(); // como la columna USUA. del Excel
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('origen', 10)->default('manual'); // manual | excel
            // Huella del renglón del Excel del que vino (año, mes y contenido): volver a cargar el archivo no duplica.
            $table->string('excel_ref', 60)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('caja_gps_equipos', function (Blueprint $table) {
            $table->id();
            $table->string('placa', 40);
            $table->string('expediente', 20)->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->date('fecha_instalacion')->nullable();
            $table->string('operador', 30)->nullable(); // CLARO, ENTEL…
            $table->string('numero', 30)->nullable();
            $table->string('modalidad', 20)->default('quincenal'); // quincenal | fin_de_mes | semanal
            // Dado de baja: ya no se recarga (en el Excel, el equipo que perdió su N° en la lista).
            $table->boolean('activo')->default(true);
            // Sus recargas se pagan de esta caja (en el Excel hay un equipo que no entra en la suma).
            $table->boolean('cuenta_en_caja')->default(true);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('excel_ref', 60)->nullable()->unique();
            $table->timestamps();

            $table->index('placa');
        });

        Schema::create('caja_gps_recargas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_id')->constrained('caja_gps_equipos')->cascadeOnDelete();
            $table->date('periodo'); // día 1 del mes recargado
            $table->decimal('monto', 12, 2);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['equipo_id', 'periodo']);
            $table->index('periodo');
        });

        Schema::create('caja_gps_arqueos', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio')->unique();
            $table->date('fecha')->nullable();
            $table->decimal('efectivo', 12, 2)->default(0);
            $table->decimal('yape', 12, 2)->default(0);
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('caja_gps_entregas', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio')->index();
            $table->date('fecha')->nullable();
            $table->string('entregado_a', 80)->nullable();
            $table->decimal('monto', 12, 2);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('excel_ref', 60)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('caja_gps_cuentas_por_cobrar', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio')->index();
            $table->string('responsable', 80);
            $table->string('descripcion');
            $table->date('fecha_movimiento')->nullable();
            $table->date('fecha_pago')->nullable();
            $table->decimal('monto', 12, 2);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('excel_ref', 60)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caja_gps_cuentas_por_cobrar');
        Schema::dropIfExists('caja_gps_entregas');
        Schema::dropIfExists('caja_gps_arqueos');
        Schema::dropIfExists('caja_gps_recargas');
        Schema::dropIfExists('caja_gps_equipos');
        Schema::dropIfExists('caja_gps_movimientos');
    }
};
