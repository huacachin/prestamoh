{{-- Tabla de la documentación: los documentos que completan el paso «Documentos», en el orden en que se
     emiten (config/expediente.php, con el nombre que les da App\Models\DocumentoCliente). --}}
<div class="table-responsive">
    <table class="table table-sm table-bordered table-striped doc-tabla">
        <thead>
            <tr>
                <th>Orden</th>
                <th>Documento</th>
            </tr>
        </thead>
        <tbody>
            @foreach (\App\Support\RutaExpediente::documentos() as $nombre)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td><strong>{{ $nombre }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
