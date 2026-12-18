{{-- La página con la que la Documentación muestra un texto del SIGM en su visor (18/12/2026):
     el correo previo, el resumen de constitución o el de cancelación de un caso. La arma
     App\Support\Documentacion\ModeloDeSigm con los textos de GeneradorSigm. Solo lectura.
     Recibe: $titulo, $destino (a qué campo del SIGM va, o null), $cabecera (rótulo => HTML) y $cuerpo (HTML). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Modelo: {{ $titulo }}</title>
    <style>
        body { margin: 0; padding: 28px 34px; background: #fff; color: #1f2430;
               font-family: Arial, Helvetica, sans-serif; font-size: 14px; line-height: 1.55; }
        .variable { color: #ff0000; font-weight: bold; }
        .destino { margin: 0 0 16px; padding: 8px 12px; border-left: 3px solid #8fb8d6; background: #f2f7fb;
                   color: #44506a; font-size: 13px; }
        .cabecera { margin: 0 0 18px; padding: 10px 12px; border: 1px solid #dfe5ee; border-radius: 6px; background: #f8fafc; }
        .cabecera p { margin: 0 0 4px; }
        .cabecera p:last-child { margin-bottom: 0; }
        .cuerpo { text-align: justify; }
        /* En el celular, justificado deja huecos entre palabras: va alineado a la izquierda (el correo trae el justificado en línea). */
        @media (max-width: 640px) {
            body { padding: 14px; font-size: 15px; }
            .cuerpo, .cuerpo div { text-align: left !important; }
            .cuerpo div[style*="center"] { text-align: center !important; }
        }
    </style>
</head>
<body>
    @if ($destino)
        <p class="destino">{{ $destino }}</p>
    @endif
    @if ($cabecera)
        <div class="cabecera">
            @foreach ($cabecera as $rotulo => $valor)
                <p><b>{{ $rotulo }}:</b> {!! $valor !!}</p>
            @endforeach
        </div>
    @endif
    <div class="cuerpo">{!! $cuerpo !!}</div>
</body>
</html>
