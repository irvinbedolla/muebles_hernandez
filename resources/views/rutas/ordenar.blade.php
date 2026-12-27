@extends('layouts.app')

@section('title', 'Ordenar Cola de Cobro - Muebles Hernandez')

@section('content')
<style>
    .orden-mobile-pad {
        padding-bottom: 95px;
    }
    .btn-orden {
        width: 38px;
        height: 38px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
    }
    .orden-sticky-footer {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        z-index: 1030;
        background: rgba(255, 255, 255, 0.98);
        backdrop-filter: blur(8px);
        border-top: 1px solid #dee2e6;
        box-shadow: 0 -4px 14px rgba(0, 0, 0, 0.08);
    }
    .item-cola {
        transition: transform 0.15s ease, box-shadow 0.15s ease;
        overflow: hidden;
    }
    /* Fuerza a que el texto se trunque en flex sin empujar los botones fuera */
    .flex-text-wrap {
        flex: 1 1 0%;
        min-width: 0;
    }
    .badge-cola-info {
        font-size: 0.72rem;
        padding: 0.3rem 0.5rem;
        white-space: nowrap;
    }
    @media (max-width: 400px) {
        .btn-orden {
            width: 34px;
            height: 34px;
            font-size: 0.95rem;
        }
        .badge-posicion {
            width: 32px !important;
            height: 32px !important;
            font-size: 0.9rem !important;
        }
    }
</style>

<div class="container-fluid px-2 px-md-3 orden-mobile-pad" style="max-width: 780px;">

    <!-- CABECERA -->
    <div class="card border-0 shadow-sm rounded-4 bg-white p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center gap-2">
            <div class="flex-text-wrap">
                <h5 class="fw-bold text-dark m-0 text-truncate">
                    <i class="bi bi-list-ol text-primary me-1"></i> Orden de Cobro
                </h5>
                <small class="text-muted d-block text-truncate">
                    {{ $ruta->nombre ?? 'Ruta' }} · {{ \Carbon\Carbon::parse($ruta->fecha_ruta)->format('d/m/Y') }}
                </small>
            </div>
            <a href="{{ route('rutas.index') }}" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-bold flex-shrink-0">
                <i class="bi bi-arrow-left me-1"></i> Volver
            </a>
        </div>
        <div class="alert alert-info py-2 px-3 small rounded-3 mt-2 mb-0">
            <i class="bi bi-hand-index-thumb me-1"></i>
            Usa <strong>▲ Subir</strong> o <strong>▼ Bajar</strong> para elegir quién se cobra primero. Al terminar toca <strong>Guardar Orden</strong>.
        </div>
    </div>

    <!-- LISTA DE CLIENTES EN COLA -->
    <div id="lista_cola_cobro" class="d-flex flex-column gap-2">
        @forelse($clientes as $index => $c)
            <div class="card border-0 shadow-sm rounded-4 bg-white item-cola" data-detalle-id="{{ $c->detalle_id }}">
                <div class="card-body p-2 p-sm-3 d-flex align-items-center gap-2">

                    <!-- NÚMERO DE TURNO -->
                    <span class="badge bg-primary rounded-circle d-flex align-items-center justify-content-center fw-bold badge-posicion flex-shrink-0"
                          style="width: 36px; height: 36px; font-size: 0.95rem;">
                        {{ $index + 1 }}
                    </span>

                    <!-- INFO DEL CLIENTE (con min-width: 0 para no desbordar) -->
                    <div class="flex-text-wrap">
                        <strong class="text-dark d-block text-truncate">{{ $c->nombre }}</strong>
                        <small class="text-muted d-block text-truncate" style="font-size: 0.78rem;">
                            <i class="bi bi-geo-alt text-danger me-1"></i>{{ $c->calle ?: 'Sin calle' }}{{ $c->colonia ? ', Col. ' . $c->colonia : '' }}
                        </small>
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            <span class="badge bg-light text-dark border badge-cola-info">Vta #{{ $c->folio ?? 'S/F' }}</span>
                            <span class="badge bg-primary bg-opacity-10 text-primary badge-cola-info">Cuota: ${{ number_format($c->pago_cuota ?? 0, 2) }}</span>
                            <span class="badge bg-danger bg-opacity-10 text-danger badge-cola-info">Saldo: ${{ number_format($c->saldo_restante ?? 0, 2) }}</span>
                        </div>
                    </div>

                    <!-- BOTONES TÁCTILES SUBIR / BAJAR (siempre visibles a la derecha) -->
                    <div class="d-flex flex-column gap-1 flex-shrink-0 ms-1">
                        <button type="button" class="btn btn-outline-primary rounded-3 btn-orden btn-subir" title="Subir" onclick="moverItem(this, -1)">
                            <i class="bi bi-chevron-up"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary rounded-3 btn-orden btn-bajar" title="Bajar" onclick="moverItem(this, 1)">
                            <i class="bi bi-chevron-down"></i>
                        </button>
                    </div>

                </div>
            </div>
        @empty
            <div class="card border-0 shadow-sm rounded-4 bg-white p-5 text-center text-muted">
                <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                No hay clientes asignados en esta ruta todavía.
            </div>
        @endforelse
    </div>

    <!-- BARRA INFERIOR FIJA (ajustada para que nunca se corte en móvil) -->
    @if(count($clientes) > 0)
        <div class="orden-sticky-footer px-3 py-2">
            <div class="mx-auto d-flex align-items-center justify-content-between gap-2 w-100" style="max-width: 780px;">
                <small class="text-muted fw-bold text-truncate flex-text-wrap">
                    <span id="lbl_total_paradas">{{ count($clientes) }}</span> clientes en cola
                </small>
                <button type="button" id="btn_guardar_orden" class="btn btn-success rounded-pill px-3 px-sm-4 py-2 fw-bold shadow-sm flex-shrink-0 text-nowrap" onclick="guardarOrdenRuta()">
                    <i class="bi bi-check2-circle me-1"></i> Guardar Orden
                </button>
            </div>
        </div>
    @endif

</div>

<script>
    function renumerarLista() {
        const items = document.querySelectorAll('#lista_cola_cobro .item-cola');
        items.forEach((item, idx) => {
            const badge = item.querySelector('.badge-posicion');
            if (badge) badge.innerText = idx + 1;

            const btnSubir = item.querySelector('.btn-subir');
            const btnBajar = item.querySelector('.btn-bajar');
            if (btnSubir) btnSubir.disabled = (idx === 0);
            if (btnBajar) btnBajar.disabled = (idx === items.length - 1);
        });
    }

    function moverItem(btn, direccion) {
        const item = btn.closest('.item-cola');
        const lista = document.getElementById('lista_cola_cobro');
        if (!item || !lista) return;

        if (direccion === -1 && item.previousElementSibling) {
            lista.insertBefore(item, item.previousElementSibling);
        } else if (direccion === 1 && item.nextElementSibling) {
            lista.insertBefore(item.nextElementSibling, item);
        }

        renumerarLista();
    }

    function guardarOrdenRuta() {
        const items = document.querySelectorAll('#lista_cola_cobro .item-cola');
        const orden = Array.from(items).map(el => el.getAttribute('data-detalle-id'));

        const btn = document.getElementById('btn_guardar_orden');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';

        fetch("{{ route('rutas.guardarOrden', $ruta->id) }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ orden: orden })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                btn.className = 'btn btn-primary rounded-pill px-3 px-sm-4 py-2 fw-bold shadow-sm flex-shrink-0 text-nowrap';
                btn.innerHTML = '<i class="bi bi-check-lg me-1"></i> ¡Guardado!';
                setTimeout(() => {
                    btn.disabled = false;
                    btn.className = 'btn btn-success rounded-pill px-3 px-sm-4 py-2 fw-bold shadow-sm flex-shrink-0 text-nowrap';
                    btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar Orden';
                }, 1800);
            } else {
                alert('Error: ' + (data.message || 'No se pudo guardar el orden.'));
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar Orden';
            }
        })
        .catch(() => {
            alert('Error de conexión al guardar el orden.');
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar Orden';
        });
    }

    document.addEventListener('DOMContentLoaded', renumerarLista);
</script>
@endsection