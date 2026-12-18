{{-- Cabecera de una pantalla del Área Legal. Recibe: $titulo (el de la página) y $miga (el último
     tramo de la ruta de arriba). --}}
<div class="row">
    <div class="col-sm-6">
        <h4 class="main-title title-modules texto-rojo">{{ $titulo }}</h4>
    </div>
    <div class="col-sm-6 mt-sm-2">
        <ul class="breadcrumb breadcrumb-start float-sm-end">
            <li class="d-flex">
                <i class="ti ti-gavel f-s-16"></i>
                <a href="#" class="f-s-14 d-flex gap-2">
                    <span class="d-none d-md-block">Área Legal</span>
                </a>
            </li>
            <li class="d-flex active">
                <a href="#" class="f-s-14">{{ $miga }}</a>
            </li>
        </ul>
    </div>
</div>
