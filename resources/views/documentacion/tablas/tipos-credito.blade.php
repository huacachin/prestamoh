{{-- Tabla de la documentación: las opciones de «T. Crédito» que ofrece la ficha del cliente, con la garantía
     que el sistema deduce de cada una (App\Support\Garantias) y si su expediente pide los pasos del vehículo
     (App\Support\RutaExpediente). Sale del catálogo: una opción nueva aparece aquí sola. --}}
@php
    $garantias = [
        \App\Support\Garantias::VEHICULAR => 'Vehículo (garantía mobiliaria)',
        \App\Support\Garantias::HIPOTECARIA => 'Inmueble (hipoteca)',
        \App\Support\Garantias::OTRA => 'Otra o ninguna',
    ];
@endphp
<div class="table-responsive">
    <table class="table table-sm table-bordered table-striped doc-tabla">
        <thead>
            <tr>
                <th>T. Crédito</th>
                <th>Garantía que respalda el préstamo</th>
                <th>Vehículo, documentos, SIGM y GPS</th>
            </tr>
        </thead>
        <tbody>
            @foreach (\App\Support\TiposCredito::OPCIONES as $opcion)
                <tr>
                    <td class="linea-unica"><strong>{{ $opcion }}</strong></td>
                    <td>{{ $garantias[\App\Support\Garantias::de($opcion)] }}</td>
                    <td>{{ \App\Support\RutaExpediente::conGarantiaMobiliaria($opcion) ? 'El expediente los pide' : 'No aplican' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
