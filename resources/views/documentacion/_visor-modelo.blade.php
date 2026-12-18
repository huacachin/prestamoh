{{-- El visor de modelos de la Documentación: una sola ventana para todos los «Ver» de la página (contratos,
     anexos, declaraciones juradas y textos del SIGM). Se cuelga del <body> (no hereda la letra ni los anchos del capítulo),
     carga el modelo recién al abrirlo y lo suelta al cerrar. Solo lectura: no hay nada que editar, guardar
     ni descargar. Sus estilos están en public/assets/scss/app/vistas/_documentacion.scss --}}
<div x-data="{ nombre: '', direccion: '' }"
     x-on:doc-ver-modelo.window="nombre = $event.detail.nombre; direccion = $event.detail.direccion">
    <template x-teleport="body">
        <div class="modal fade doc-visor" id="doc-visor-modelo" tabindex="-1" aria-labelledby="doc-visor-modelo-titulo" aria-hidden="true"
             x-on:hidden-bs-modal.dot="direccion = ''">
            <div class="modal-dialog modal-xl modal-fullscreen-md-down">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <h6 class="modal-title mb-0" id="doc-visor-modelo-titulo">
                            <i class="ti ti-file-certificate" aria-hidden="true"></i> <span x-text="nombre"></span>
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="doc-visor-leyenda">
                            <i class="ti ti-lock" aria-hidden="true"></i> Solo lectura.
                            En <b>rojo</b>, lo que cambia en cada documento: los datos del cliente, del préstamo y del vehículo.
                            Los datos de la empresa (acreedor, apoderada, representantes) van entre corchetes y no se muestran aquí.
                        </p>
                        <template x-if="direccion !== ''">
                            <iframe class="doc-visor-hoja" x-bind:src="direccion" x-bind:title="'Modelo: ' + nombre"></iframe>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
