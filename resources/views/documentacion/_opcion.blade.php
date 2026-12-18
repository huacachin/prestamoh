{{-- Una opción en las tablas de modelos de la Documentación: un punto de color por opción (quién firma, garantía,
     vehículos, depósito) y el texto normal, para distinguirlas de un vistazo sin cargar la tabla. Los colores,
     en app/vistas/_documentacion.scss.
     Recibe: $opcion = ['clave' => …, 'texto' => …] (App\Support\Documentacion\OpcionesDeModelo). --}}
<span class="doc-opcion doc-opcion-{{ $opcion['clave'] }}">{{ $opcion['texto'] }}</span>
