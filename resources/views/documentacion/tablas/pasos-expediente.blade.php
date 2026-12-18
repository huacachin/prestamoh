{{-- Tabla de la documentación: los pasos de la ruta del expediente, en el orden en que los muestra la ficha
     del cliente (App\Support\RutaExpediente::PASOS). --}}
<div class="table-responsive">
    <table class="table table-sm table-bordered table-striped doc-tabla">
        <thead>
            <tr>
                <th>N.°</th>
                <th>Paso</th>
                <th>Qué se hace</th>
            </tr>
        </thead>
        <tbody>
            @foreach (\App\Support\RutaExpediente::PASOS as [$nombre, , $accion])
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="linea-unica"><strong>{{ $nombre }}</strong></td>
                    <td>{{ \Illuminate\Support\Str::ucfirst($accion) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
