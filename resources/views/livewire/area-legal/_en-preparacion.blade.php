{{-- Cabecera y cuerpo de una pantalla del Área Legal que todavía no tiene contenido.
     Recibe: $titulo (el de la página) y $miga (el último tramo de la ruta de arriba). --}}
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

<div class="row table-section">
    <div class="col-xl-12">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="text-center py-5 text-muted">
                    <i class="ti ti-tools letra-48 opacidad-40"></i>
                    <p class="mt-2 mb-0">Esta pantalla del Área Legal está en preparación.</p>
                </div>
            </div>
        </div>
    </div>
</div>
