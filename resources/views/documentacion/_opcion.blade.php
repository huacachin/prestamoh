{{-- La etiqueta de una opción en las tablas de modelos de la Documentación: un color por opción (quién firma,
     garantía, vehículos, depósito), para distinguirlas de un vistazo. Los colores, en app/vistas/_documentacion.scss.
     Recibe: $opcion = ['clave' => …, 'texto' => …] (App\Support\Documentacion\OpcionesDeModelo). --}}
<span class="badge doc-opcion doc-opcion-{{ $opcion['clave'] }}">{{ $opcion['texto'] }}</span>
