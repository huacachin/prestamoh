{{-- Estilos de un MODELO de contrato cuando se lee en la Documentación
     (App\Support\Documentacion\ModeloDeContrato los agrega al final del <head>
     del contrato; no los lleva ningún documento emitido).

     La vista previa trae los márgenes del papel como relleno del body (hasta
     3.2 cm por lado) y letra de imprenta, pensada para la hoja:
       · en un celular eso deja una columna de texto de dos dedos: se quitan
         los márgenes y se agranda todo;
       · en escritorio el visor da a la hoja 26 cm en lugar de los 21 del A4
         (.doc-visor-hoja) y aquí se agranda en la misma proporción: es la
         misma hoja, con los mismos renglones, más grande para leerla. --}}
<style>
    @media (max-width: 640px) {
        body { padding: 14px !important; zoom: 1.3; }
    }
    @media (min-width: 25cm) {
        body { zoom: 1.238; }
    }
</style>
