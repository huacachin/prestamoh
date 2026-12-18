<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Caja propia del Área Legal (18/12/2026, Antony: «esa es la caja» — el Excel «Leg. Ase. Ingreso
 * Egreso» que el área lleva a mano). Tres tablas suyas, aparte de la caja del sistema:
 *
 *  - area_legal_movimientos: cada renglón del Excel. Un renglón puede traer a la vez un ingreso (lo
 *    cobrado, con su forma de pago) y egresos en tres rubros (SIGM, Notaría, Otros). El tipo dice en
 *    cuál de los tres bloques del mes va: varios, constitución SIGM o cancelación SIGM.
 *  - area_legal_arqueos: el arqueo de caja chica del año (efectivo, Yape, pendiente de entregar).
 *  - area_legal_cuentas_por_cobrar: la lista de cuentas por cobrar de ese arqueo.
 *
 * De clientes y préstamos solo se LEE: los datos del cliente se copian al renglón (expediente,
 * código, nombre, placa, monto del préstamo) y el enlace al cliente, al préstamo y al registro SIGM
 * es opcional y se suelta solo si el otro lado se borra, sin estorbarle al sistema de préstamos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('area_legal_movimientos', function (Blueprint $table) {
            $table->id();
            $table->date('fecha');
            // Mes al que pertenece el renglón (día 1). Casi siempre el de la fecha; en el Excel hay
            // renglones anotados en la hoja de un mes con fecha de otro, y el balance va por hoja.
            $table->date('periodo')->index();
            $table->string('tipo', 20)->default('varios'); // varios | constitucion | cancelacion
            $table->string('descripcion');
            $table->string('placa', 40)->nullable();
            $table->string('sigm_constitucion', 40)->nullable(); // N° de formulario
            $table->string('sigm_cancelacion', 40)->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('credit_id')->nullable()->constrained('credits')->nullOnDelete();
            $table->string('expediente', 20)->nullable();
            $table->string('codigo', 20)->nullable();
            $table->string('cliente_nombre', 160)->nullable();
            $table->decimal('monto_prestamo', 12, 2)->nullable();
            $table->decimal('ingreso', 12, 2)->default(0);
            $table->string('forma_pago', 30)->nullable();
            $table->decimal('egreso_sigm', 12, 2)->default(0);
            $table->decimal('egreso_notaria', 12, 2)->default(0);
            $table->decimal('egreso_otros', 12, 2)->default(0);
            // Registro SIGM (pestaña Documentos) del que salió el renglón: uno por registro.
            $table->foreignId('sigm_aviso_id')->nullable()->unique()->constrained('sigm_avisos')->nullOnDelete();
            $table->string('usuario', 60)->nullable(); // como la columna USUA. del Excel
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('origen', 10)->default('manual'); // manual | sigm | excel
            // Huella del renglón del Excel del que vino (año, mes y contenido): volver a cargar el archivo no duplica.
            $table->string('excel_ref', 60)->nullable()->unique();
            $table->timestamps();

            $table->index(['periodo', 'tipo']);
        });

        Schema::create('area_legal_arqueos', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio')->unique();
            $table->date('fecha')->nullable();
            $table->decimal('efectivo', 12, 2)->default(0);
            $table->decimal('yape', 12, 2)->default(0);
            $table->decimal('pendiente_entregar', 12, 2)->default(0);
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('area_legal_cuentas_por_cobrar', function (Blueprint $table) {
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
        Schema::dropIfExists('area_legal_cuentas_por_cobrar');
        Schema::dropIfExists('area_legal_arqueos');
        Schema::dropIfExists('area_legal_movimientos');
    }
};
