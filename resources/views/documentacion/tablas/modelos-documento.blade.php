{{-- Tabla de la documentación: los modelos de un documento que no es el contrato —Anexo 1, Anexo 2 o una
     declaración jurada—, cada uno con su «Ver». La lista sale de App\Support\Documentacion\ModeloDeDocumento
     (las declaraciones, de los modelos que el área tiene hoy: uno nuevo aparece aquí solo).
     Recibe: $documento (anexo-1, anexo-2, dj-propiedad o dj-publicidad). --}}
@php
    $titulos = ['anexo-1' => 'Anexo 1', 'anexo-2' => 'Anexo 2', 'dj-propiedad' => 'DJ de propiedad', 'dj-publicidad' => 'DJ de publicidad'];
@endphp
<div class="table-responsive" x-data>
    <table class="table table-sm table-bordered table-striped doc-tabla doc-tabla-modelos">
        <thead>
            <tr>
                <th>Modelo</th>
                <th>Para leerlo</th>
            </tr>
        </thead>
        <tbody>
            @foreach (\App\Support\Documentacion\ModeloDeDocumento::modelos($documento) as $variante => $nombre)
                <tr>
                    <td><strong>{{ $nombre }}</strong></td>
                    <td class="linea-unica">
                        @include('documentacion._ver-modelo', [
                            'nombre' => $titulos[$documento].' · '.$nombre,
                            'direccion' => route('documentacion.modelo-documento', [$documento, $variante]),
                        ])
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
