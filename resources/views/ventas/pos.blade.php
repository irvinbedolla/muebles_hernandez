@extends('layouts.app')

@section('title', isset($ventaEditar) ? 'Editar Venta #' . $ventaEditar->folio . ' - Muebles Hernandez' : 'Punto de Venta - Muebles Hernandez')

@section('content')
@php
    $esAdminPOS          = auth()->user()->isAdmin();
    $puedeCambiarFecha   = auth()->user()->tienePermiso('pos.change_date');
    $puedeDescontarPOS   = auth()->user()->tienePermiso('pos.discount');
    $puedeCrearCliente   = auth()->user()->tienePermiso('clientes.create');
    $puedeEliminarVenta  = auth()->user()->tienePermiso('ventas.delete');
    $esEdicion           = isset($ventaEditar);

    $vendedorNombreInit  = $esEdicion ? ($ventaEditar->vendedor->username ?? $usuarioLogueado->username) : $usuarioLogueado->username;
    $tipoVentaInit       = $esEdicion ? $ventaEditar->tipo_venta : 'Credito';
    $tipoVentaLabelInit  = $tipoVentaInit === 'Contado' ? '💵 Contado' : '📝 Crédito';
    $fechaVentaInit      = $esEdicion ? \Carbon\Carbon::parse($ventaEditar->fecha_venta)->format('Y-m-d') : date('Y-m-d');
    $fechaVentaLabelInit = \Carbon\Carbon::parse($fechaVentaInit)->format('d/m/Y');
    $formaPagoInit       = $esEdicion ? ($ventaEditar->forma_pago ?? 'Efectivo') : 'Efectivo';
    $formaPagoLabelInit  = $formaPagoInit === 'Transferencia' ? '🏦 Transferencia' : '💳 Efectivo';
    $anticipoInit        = $esEdicion ? floatval($ventaEditar->anticipo ?? 0) : 0;
    $clienteIdInit       = $esEdicion ? $ventaEditar->cliente_id : '';
    $clienteNombreInit   = $esEdicion ? ($ventaEditar->cliente->nombre ?? 'Seleccionar...') : '';
    $clienteRefInit      = $esEdicion ? ($ventaEditar->cliente->referencias ?? '') : '';
    $cobradorIdInit      = $esEdicion ? ($ventaEditar->cobrador_id ?? '') : '';
    $cobradorNombreInit  = $esEdicion ? ($ventaEditar->cobrador->username ?? '') : '';
    $frecuenciaInit      = $esEdicion ? ($ventaEditar->frecuencia_nombre ?? 'Semanal') : 'Semanal';
    $numPagosInit        = $esEdicion ? ($ventaEditar->num_pagos ?? 1) : 1;
    $primerPagoInit      = ($esEdicion && $ventaEditar->fecha_primer_pago) ? \Carbon\Carbon::parse($ventaEditar->fecha_primer_pago)->format('Y-m-d') : date('Y-m-d', strtotime('+7 days'));
    $primerPagoLabelInit = \Carbon\Carbon::parse($primerPagoInit)->format('d/m/Y');
    $diaSemanaInit       = $esEdicion ? ($ventaEditar->dia_semana ?? 'Sábado') : 'Sábado';

    $tipoDescuentoInit   = $esEdicion ? ($ventaEditar->tipo_descuento ?? 'solo_pronto_pago') : 'solo_pronto_pago';
    $plazoPromoInit      = $esEdicion ? ($ventaEditar->plazo_promocion_meses ?? '') : '';
    $mostrarTablaInit    = $esEdicion ? (bool)($ventaEditar->mostrar_tabla_ticket ?? true) : true;
@endphp

<style>
    .pos-container {
        overflow-x: hidden;
    }
    .hover-card {
        cursor: pointer;
        transition: transform 0.12s ease, box-shadow 0.12s ease;
        user-select: none;
        -webkit-tap-highlight-color: transparent;
    }
    .hover-card:active {
        transform: scale(0.98);
    }
    .extra-small {
        font-size: 0.74rem;
    }
    @media (max-width: 767.98px) {
        .pos-mobile-padding {
            padding-bottom: 95px !important;
        }
        .pos-sticky-footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            z-index: 1030;
            background: rgba(255, 255, 255, 0.97);
            backdrop-filter: blur(8px);
            border-top: 1px solid #dee2e6;
            box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.08);
            max-width: 100vw;
            overflow: hidden;
        }
    }
</style>

<div class="container-fluid px-2 px-md-0 pos-mobile-padding pos-container" style="max-width: 1200px;">

    @if($esEdicion)
        <div class="alert alert-warning border-warning rounded-4 shadow-sm d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-2 mb-3 p-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span><i class="bi bi-pencil-square me-1"></i><strong>Modo Edición (Venta #{{ $ventaEditar->folio }})</strong></span>
                    @if(($abonosPrevios ?? 0) > 0)
                        <span class="badge bg-success">Abonos cobrados: ${{ number_format($abonosPrevios, 2) }}</span>
                    @endif
                </div>
                <small class="text-dark d-block mt-1">Modifica artículos, cantidades, cliente o plan de pagos.</small>
            </div>

            <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center gap-2">
                <!-- CONTROL EXCLUSIVO DE EDICIÓN: CONSERVAR VS ACTUALIZAR PRECIOS -->
                <div class="bg-white border border-warning rounded-3 rounded-sm-pill px-3 py-2 py-sm-1 d-flex align-items-center justify-content-between gap-2 shadow-sm">
                    <div class="form-check form-switch m-0 w-100">
                        <input class="form-check-input" type="checkbox" role="switch" id="chk_conservar_precios" name="conservar_precios" value="1" checked onchange="recalcularPreciosTabla()">
                        <label class="form-check-label small fw-bold text-dark" for="chk_conservar_precios" id="lbl_modo_precios">
                            <i class="bi bi-lock-fill text-success me-1"></i> Conservar precios de la venta
                        </label>
                    </div>
                </div>

                <a href="{{ route('ventas.index', ['filtro' => 'Pendiente']) }}" class="btn btn-sm btn-light border rounded-pill px-3 py-2 py-sm-1 fw-semibold text-center">
                    <i class="bi bi-arrow-left me-1"></i> Volver sin guardar
                </a>
            </div>
        </div>
    @endif
    
    <form id="form_venta" action="{{ $esEdicion ? route('ventas.update', $ventaEditar->id) : route('ventas.store') }}" method="POST">
        @csrf
        @if($esEdicion)
            @method('PUT')
        @endif

        <!-- CABECERA PRINCIPAL POS -->
        <div class="card border-0 shadow-sm rounded-4 bg-white p-3 p-md-4 mb-3 mb-md-4">
            
            <!-- TITULO Y ACCIONES (DESKTOP) -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 mb-md-4">
                <div class="d-flex align-items-center gap-2">
                    @if($esEdicion)
                        <h5 class="h4-md fw-bold text-dark m-0"><i class="bi bi-pencil-square text-warning me-1"></i>Editando Venta</h5>
                        <span class="badge bg-warning text-dark fs-6 px-3 py-2 rounded-pill">#{{ $nuevoFolio }}</span>
                    @else
                        <h5 class="h4-md fw-bold text-dark m-0"><i class="bi bi-cart3 text-primary me-1"></i>Punto de Venta</h5>
                        <span class="badge bg-primary fs-6 px-3 py-2 rounded-pill">#{{ $nuevoFolio }}</span>
                    @endif
                </div>
                <div class="d-flex gap-2 w-100 w-md-auto justify-content-end">
                    @if($esEdicion)
                        @if($puedeEliminarVenta)
                            <button type="button" class="btn btn-outline-danger btn-sm btn-md-normal rounded-pill px-3 fw-semibold flex-fill flex-md-grow-0" onclick="cancelarYEliminarVentaEdicion()">
                                <i class="bi bi-trash3 me-1"></i> Eliminar Venta
                            </button>
                        @endif
                        <button type="button" id="btn_finalizar" class="btn btn-warning text-dark rounded-pill px-4 fw-bold shadow-sm d-none d-md-inline-block" onclick="prepararResumenVenta()">
                            <i class="bi bi-check2-circle me-1"></i> Guardar Cambios
                        </button>
                    @else
                        <button type="button" class="btn btn-outline-danger btn-sm btn-md-normal rounded-pill px-3 fw-semibold flex-fill flex-md-grow-0" onclick="resetearVenta()">
                            <i class="bi bi-x-circle me-1"></i> Limpiar
                        </button>
                        <button type="button" id="btn_finalizar" class="btn btn-success rounded-pill px-4 fw-bold shadow-sm d-none d-md-inline-block" onclick="prepararResumenVenta()">
                            <i class="bi bi-check2-circle me-1"></i> Finalizar Venta Crédito
                        </button>
                    @endif
                </div>
            </div>

            <!-- BOTONES DE ACCIÓN RÁPIDA EN MÓVIL (CLIENTE + CATÁLOGO) -->
            <div class="row g-2 mb-3">
                <!-- CLIENTE -->
                <div class="col-12 col-md-6">
                    <div class="p-3 p-md-2 border rounded-3 bg-light hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalBuscarCliente">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <small class="text-muted fw-bold extra-small">Cliente (*)</small>
                            <span class="badge bg-white text-primary border extra-small flex-shrink-0">Tocar para elegir</span>
                        </div>
                        <input type="hidden" id="input_cliente_id" name="cliente_id" value="{{ $clienteIdInit }}" required>
                        <span class="fw-bold {{ $clienteIdInit ? 'text-dark' : 'text-danger' }} d-block text-truncate mt-1 fs-6" id="lbl_cliente_nombre">
                            @if($clienteIdInit)
                                <i class="bi bi-person-check-fill text-success me-1"></i> {{ $clienteNombreInit }}
                            @else
                                <i class="bi bi-person-plus-fill me-1"></i> Seleccionar Cliente...
                            @endif
                        </span>
                    </div>
                </div>

                <!-- CATÁLOGO -->
                <div class="col-12 col-md-6">
                    <div class="p-3 p-md-2 border border-primary border-opacity-25 rounded-3 bg-primary bg-opacity-10 hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalCatalogo">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <small class="text-primary fw-bold extra-small">Catálogo de Productos</small>
                            <span class="badge bg-primary text-white extra-small flex-shrink-0">+ Agregar</span>
                        </div>
                        <span class="fw-bold text-primary d-block mt-1 fs-6">
                            <i class="bi bi-box-seam-fill me-1"></i> Ver Productos (<span id="lbl_cant_articulos">{{ count($articulosEnStock) }}</span>)
                        </span>
                    </div>
                </div>
            </div>

            <!-- GRILLA DE PARÁMETROS CONFIGURABLES -->
            <div class="row g-2 g-md-3">
                
                <!-- 1. VENDEDOR -->
                <div class="col-6 col-md-3">
                    <div class="p-2 border rounded-3 bg-light h-100 {{ $esAdminPOS ? 'hover-card' : '' }}" {{ $esAdminPOS ? 'data-bs-toggle=modal data-bs-target=#modalVendedor' : '' }}>
                        <small class="text-muted fw-bold d-block extra-small">
                            Vendedor {!! $esAdminPOS ? '<i class="bi bi-pencil-fill text-primary ms-1"></i>' : '' !!}
                        </small>
                        <input type="hidden" id="input_vendedor_id" name="vendedor_id" value="{{ $vendedorIdEfectivo }}">
                        <span class="fw-bold text-dark d-block text-truncate mt-1" id="lbl_vendedor_nombre">
                            <i class="bi bi-person-badge-fill text-primary me-1"></i> {{ $vendedorNombreInit }}
                        </span>
                    </div>
                </div>

                <!-- 2. TIPO VENTA -->
                <div class="col-6 col-md-2">
                    <div class="p-2 border rounded-3 bg-light hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalTipoVenta">
                        <small class="text-muted fw-bold d-block extra-small">Tipo Venta <i class="bi bi-pencil-fill text-primary ms-1"></i></small>
                        <input type="hidden" id="tipo_venta" name="tipo_venta" value="{{ $tipoVentaInit }}">
                        <span class="fw-bold text-primary d-block mt-1 text-truncate" id="lbl_tipo_venta">{{ $tipoVentaLabelInit }}</span>
                    </div>
                </div>

                <!-- 3. FECHA VENTA -->
                <div class="col-6 col-md-2">
                    <div class="p-2 border rounded-3 bg-light h-100 {{ $puedeCambiarFecha ? 'hover-card' : '' }}" {{ $puedeCambiarFecha ? 'data-bs-toggle=modal data-bs-target=#modalFechaVenta' : '' }}>
                        <small class="text-muted fw-bold d-block extra-small">
                            Fecha Venta {!! $puedeCambiarFecha ? '<i class="bi bi-pencil-fill text-primary ms-1"></i>' : '<i class="bi bi-lock-fill text-secondary ms-1"></i>' !!}
                        </small>
                        <input type="hidden" id="input_fecha_venta" name="fecha_venta" value="{{ $fechaVentaInit }}">
                        <span class="fw-semibold text-dark d-block mt-1 small text-nowrap" id="lbl_fecha_venta"><i class="bi bi-calendar-event me-1"></i> {{ $fechaVentaLabelInit }}</span>
                    </div>
                </div>

                <!-- 4. FORMA PAGO -->
                <div class="col-6 col-md-3">
                    <div class="p-2 border rounded-3 bg-light hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalFormaPago">
                        <small class="text-muted fw-bold d-block extra-small">Forma Pago <i class="bi bi-pencil-fill text-primary ms-1"></i></small>
                        <input type="hidden" id="input_forma_pago" name="forma_pago" value="{{ $formaPagoInit }}">
                        <span class="fw-semibold text-dark d-block mt-1 text-truncate" id="lbl_forma_pago">{{ $formaPagoLabelInit }}</span>
                    </div>
                </div>

                <!-- 5. ANTICIPO -->
                <div class="col-6 col-md-2">
                    <div class="p-2 border rounded-3 bg-light hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalAnticipo">
                        <small class="text-muted fw-bold d-block extra-small">Anticipo <i class="bi bi-pencil-fill text-success ms-1"></i></small>
                        <input type="hidden" id="anticipo" name="anticipo" value="{{ $anticipoInit }}">
                        <span class="fw-bold text-success d-block mt-1" id="lbl_anticipo">${{ $anticipoInit > 0 ? number_format($anticipoInit, 2) : '0' }}</span>
                    </div>
                </div>

                <!-- 6. COBRADOR -->
                <div class="col-6 col-md-3 campo-credito">
                    <div class="p-2 border rounded-3 bg-light border-warning hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalBuscarCobrador">
                        <small class="text-muted fw-bold d-block extra-small">Cobrador</small>
                        <input type="hidden" id="input_cobrador_id" name="cobrador_id" value="{{ $cobradorIdInit }}">
                        <span class="fw-bold {{ $cobradorIdInit ? 'text-dark' : 'text-danger' }} d-block text-truncate mt-1" id="lbl_cobrador_nombre">
                            @if($cobradorIdInit)
                                <i class="bi bi-check-circle-fill text-success me-1"></i> {{ $cobradorNombreInit }}
                            @else
                                <i class="bi bi-truck me-1"></i> Seleccionar...
                            @endif
                        </span>
                    </div>
                </div>

                <!-- 7. FRECUENCIA -->
                <div class="col-6 col-md-3 campo-credito">
                    <div class="p-2 border rounded-3 bg-warning bg-opacity-10 border-warning hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalFrecuencia">
                        <small class="text-muted fw-bold d-block extra-small">Frecuencia</small>
                        <input type="hidden" id="frecuencia_nombre" name="frecuencia_nombre" value="{{ $frecuenciaInit }}">
                        <span class="fw-bold text-dark d-block mt-1" id="lbl_frecuencia">{{ $frecuenciaInit }}</span>
                    </div>
                </div>

                <!-- 8. PAGOS (MESES) -->
                <div class="col-6 col-md-2 campo-credito">
                    <div class="p-2 border rounded-3 bg-warning bg-opacity-10 border-warning hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalPagos">
                        <small class="text-muted fw-bold d-block extra-small">Meses</small>
                        <input type="hidden" id="num_pagos" name="num_pagos" value="{{ $numPagosInit }}">
                        <span class="fw-bold text-dark d-block text-center mt-1" id="lbl_num_pagos">{{ $numPagosInit }}</span>
                    </div>
                </div>

                <!-- 9. 1ER PAGO -->
                <div class="col-7 col-md-2 campo-credito">
                    <div class="p-2 border rounded-3 bg-warning bg-opacity-10 border-warning hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalPrimerPago">
                        <small class="text-muted fw-bold d-block extra-small">1er Pago</small>
                        <input type="hidden" id="input_fecha_primer_pago" name="fecha_primer_pago" value="{{ $primerPagoInit }}">
                        <span class="fw-bold text-dark d-block mt-1 small text-nowrap" id="lbl_fecha_primer_pago">
                            <i class="bi bi-calendar-check me-1"></i>{{ $primerPagoLabelInit }}
                        </span>
                    </div>
                </div>

                <!-- 10. DÍA SELECCIÓN -->
                <div class="col-5 col-md-2 campo-credito">
                    <div class="p-2 border rounded-3 bg-warning bg-opacity-10 border-warning hover-card h-100" data-bs-toggle="modal" data-bs-target="#modalDiaCobro">
                        <small class="text-muted fw-bold d-block extra-small">Día</small>
                        <input type="hidden" id="input_dia_semana" name="dia_semana" value="{{ $diaSemanaInit }}">
                        <span class="fw-bold text-dark d-block text-center mt-1 small" id="lbl_dia_semana">{{ $diaSemanaInit }}</span>
                    </div>
                </div>

                <!-- 11. PISTAS / SEÑAS DEL DOMICILIO -->
                <div class="col-12 campo-credito">
                    <div class="p-2 border rounded-3 d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center gap-2" style="background-color: #F7F3E8; border-color: rgba(142, 91, 50, 0.35) !important;">
                        <span class="badge px-2 py-1 text-white align-self-start align-self-sm-center flex-shrink-0" style="background-color: #8E5B32;">
                            <i class="bi bi-signpost-split-fill me-1"></i> Pista / Señas Domicilio (Opcional)
                        </span>
                        <input type="text"
                            id="input_referencias_domicilio"
                            name="referencias_domicilio"
                            class="form-control form-control-sm border-0 bg-transparent fw-semibold text-dark"
                            style="min-width: 0;"
                            value="{{ $clienteRefInit }}"
                            placeholder="Ej. Portón rojo, casa de dos pisos frente a tienda...">
                    </div>
                </div>

                <!-- 12. APLICAR DESCUENTO A -->
                <div class="col-12 col-md-5 campo-credito">
                    <div class="p-2 border rounded-3 bg-light d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center justify-content-between h-100 gap-2">
                        <small class="text-muted fw-bold extra-small text-nowrap">Aplicar descuento a:</small>
                        <select name="tipo_descuento" id="select_tipo_descuento" class="form-select form-select-sm fw-bold border-secondary w-100" style="max-width: 100%;" onchange="calcularTotales()">
                            <option value="solo_pronto_pago" {{ $tipoDescuentoInit === 'solo_pronto_pago' ? 'selected' : '' }}>Solo en Pronto Pago</option>
                            <option value="solo_total" {{ $tipoDescuentoInit === 'solo_total' ? 'selected' : '' }}>Solo plazo largo (Total)</option>
                            <option value="todos_meses" {{ $tipoDescuentoInit === 'todos_meses' ? 'selected' : '' }}>Todos los meses</option>
                        </select>
                    </div>
                </div>

                <!-- 13. ACUERDO DE PRONTO PAGO -->
                <div class="col-12 col-md-7 campo-credito">
                    <div class="p-2 border rounded-3 bg-info bg-opacity-10 border-info-subtle d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center justify-content-between gap-2 h-100">
                        <div class="min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-1">
                                <span class="badge bg-info text-dark">
                                    <i class="bi bi-stars me-1"></i> Pronto Pago
                                </span>
                                <small class="text-muted fw-semibold">Si liquida antes de:</small>
                            </div>
                            <small id="lbl_preview_promo" class="d-block fw-bold text-primary mt-1" style="display: none !important;"></small>
                        </div>
                        <select name="plazo_promocion_meses" id="select_plazo_promocion" class="form-select form-select-sm fw-bold border-info w-100" style="max-width: 160px;" onchange="calcularTotales()">
                            <option value="">Sin promoción</option>
                            @for($mp = 1; $mp <= 11; $mp++)
                                <option value="{{ $mp }}" {{ (string)$plazoPromoInit === (string)$mp ? 'selected' : '' }}>
                                    {{ $mp }} {{ $mp === 1 ? 'Mes' : 'Meses' }}
                                </option>
                            @endfor
                        </select>
                    </div>
                </div>

                <!-- 14. MOSTRAR TABLA DE PLAZOS EN TICKET -->
                <div class="col-12">
                    <div class="p-2 border rounded-3 bg-light d-flex align-items-center justify-content-between h-100">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="chk_mostrar_tabla_ticket" name="mostrar_tabla_ticket" value="1" {{ $mostrarTablaInit ? 'checked' : '' }}>
                            <label class="form-check-label small fw-bold text-dark" for="chk_mostrar_tabla_ticket">
                                Mostrar tabla de plazos (1-12m) en Ticket
                            </label>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- ESCANEO / BÚSQUEDA RÁPIDA DE PRODUCTO -->
        <div class="card border-0 shadow-sm rounded-4 bg-white p-3 mb-3 mb-md-4">
            <div class="row align-items-center g-2">
                <div class="col-12 col-md-7">
                    <div class="input-group flex-nowrap">
                        <span class="input-group-text bg-primary border-primary text-white"><i class="bi bi-upc-scan"></i></span>
                        <input type="text" id="scanner_input" class="form-control border-primary" style="min-width: 0;" enterkeyhint="search" placeholder="Código o nombre..." onkeypress="manejarScanner(event)">
                        <button type="button" class="btn btn-primary fw-semibold flex-shrink-0 px-3" onclick="buscarScannerManual()">Agregar</button>
                    </div>
                </div>
                <div class="col-12 col-md-5 text-md-end text-muted extra-small">
                    <i class="bi bi-info-circle me-1"></i> Escribe código o nombre y presiona Enter / Agregar.
                </div>
            </div>
        </div>

        <!-- CONTENEDOR DE ARTÍCULOS: VISTA TARJETAS EN MÓVIL + TABLA EN ESCRITORIO -->
        <div id="contenedor_carrito_movil" class="d-md-none mb-3">
            <!-- Tarjetas táctiles dinámicas en móvil -->
        </div>

        <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden mb-4 d-none d-md-block">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="tabla_venta">
                    <thead class="table-light text-muted small text-uppercase">
                        <tr>
                            <th class="ps-4 text-center" style="width: 70px;">Acción</th>
                            <th class="text-center" style="width: 120px;">Cantidad</th>
                            <th>Descripción del Artículo</th>
                            <th style="width: 180px;">Número de Serie</th>
                            <th class="text-end" style="width: 130px;">Descuento</th>
                            <th class="text-end" style="width: 140px;">Precio U.</th>
                            <th class="text-end pe-4" style="width: 150px;">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody id="body_articulos">
                        <!-- Carga dinámica escritorio -->
                    </tbody>
                </table>
            </div>
        </div>

        <!-- RESUMEN FINAL DE TOTALES -->
        <div class="card border-0 shadow-sm rounded-4 bg-white p-3 p-md-4 mb-3">
            <div class="row justify-content-end align-items-center g-2 g-md-3">
                @if($esEdicion && ($abonosPrevios ?? 0) > 0)
                    <div class="col-6 col-md-3 text-end">
                        <small class="text-muted fw-bold d-block extra-small">ABONOS COBRADOS</small>
                        <h6 class="h5-md fw-bold text-success m-0">${{ number_format($abonosPrevios, 2) }}</h6>
                    </div>
                @endif
                <div class="col-6 col-md-3 text-end">
                    <small class="text-muted fw-bold d-block extra-small">SUBTOTAL / RESTANTE</small>
                    <h6 class="h5-md fw-bold text-dark m-0" id="txt_subtotal">$0.00</h6>
                    <input type="hidden" id="input_subtotal" name="subtotal" value="0">
                </div>
                <div class="col-6 col-md-3 text-end">
                    <small class="text-muted fw-bold d-block extra-small">TOTAL VENTA</small>
                    <h4 class="h3-md fw-bold text-primary m-0" id="txt_total">$0.00</h4>
                    <input type="hidden" id="input_total" name="total" value="0">
                </div>
                <div class="col-6 col-md-3 text-end campo-credito">
                    <small class="text-muted fw-bold d-block text-warning extra-small">MENSUALIDAD</small>
                    <h5 class="h4-md fw-bold text-warning m-0" id="txt_cuota">$0.00</h5>
                    <input type="hidden" id="input_cuota" name="cuota_pago" value="0">
                </div>
            </div>
        </div>

        <!-- BARRA INFERIOR FIJA EN MÓVIL (SIEMPRE VISIBLE AL PULGAR) -->
        <div class="pos-sticky-footer d-md-none px-3 py-2">
            <div class="d-flex justify-content-between align-items-center gap-2">
                <div class="min-w-0">
                    <small class="text-muted fw-bold d-block lh-1" style="font-size: 0.68rem;">TOTAL VENTA</small>
                    <div class="d-flex align-items-baseline gap-1 text-truncate">
                        <span class="fw-bold text-primary fs-5" id="txt_total_movil">$0.00</span>
                        <small class="text-warning fw-bold campo-credito" style="font-size: 0.72rem;" id="txt_cuota_movil"></small>
                    </div>
                </div>
                <button type="button" id="btn_finalizar_movil"
                    class="btn {{ $esEdicion ? 'btn-warning text-dark' : 'btn-success' }} rounded-pill px-3 py-2 fw-bold shadow-sm flex-shrink-0 text-nowrap"
                    onclick="prepararResumenVenta()">
                    <i class="bi bi-check2-circle me-1"></i> {{ $esEdicion ? 'Guardar' : 'Finalizar' }}
                </button>
            </div>
        </div>

    </form>

    @if($esEdicion && $puedeEliminarVenta)
        <form id="form_cancelar_eliminar_venta" action="{{ route('ventas.cambiar_estatus', $ventaEditar->id) }}" method="POST" class="d-none">
            @csrf
            <input type="hidden" name="nuevo_estatus" value="Eliminar">
        </form>
    @endif
</div>

<!-- ================= MODALES FLOTANTES DE CONFIGURACIÓN ================= -->

<!-- MODAL VENDEDOR -->
<div class="modal fade" id="modalVendedor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-person-badge text-primary me-2"></i>Seleccionar Vendedor</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                @if($esAdminPOS)
                    <div class="list-group list-group-flush">
                        @foreach($vendedores as $v)
                            <button type="button" class="list-group-item list-group-item-action border-0 rounded-3 py-3 py-md-2 mb-1 fw-semibold" onclick="setVendedor('{{ $v->id }}', '{{ addslashes($v->username) }}')">
                                👤 {{ $v->username }}
                            </button>
                        @endforeach
                    </div>
                @else
                    <p class="text-muted small m-0">Vendedor asignado: <strong>{{ $vendedorNombreInit }}</strong></p>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- MODAL TIPO VENTA -->
<div class="modal fade" id="modalTipoVenta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-cart-check me-2 text-primary"></i>Tipo de Venta</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3 d-grid gap-2">
                <button type="button" class="btn btn-outline-primary fw-bold text-start py-3 py-md-2" onclick="setTipoVenta('Credito', '📝 Crédito')">📝 Venta a Crédito</button>
                <button type="button" class="btn btn-outline-success fw-bold text-start py-3 py-md-2" onclick="setTipoVenta('Contado', '💵 Contado')">💵 Venta de Contado</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL FECHA VENTA -->
@if($puedeCambiarFecha)
<div class="modal fade" id="modalFechaVenta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-calendar-event me-2 text-primary"></i>Fecha de Venta</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <input type="date" id="temp_fecha_venta" class="form-control form-control-lg rounded-3" value="{{ $fechaVentaInit }}">
                <button type="button" class="btn btn-primary rounded-pill w-100 fw-bold mt-3 py-2" onclick="setFechaVenta()">Guardar Fecha</button>
            </div>
        </div>
    </div>
</div>
@endif

<!-- MODAL FORMA PAGO -->
<div class="modal fade" id="modalFormaPago" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-credit-card me-2 text-primary"></i>Forma de Pago</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3 d-grid gap-2">
                <button type="button" class="btn btn-outline-dark fw-bold text-start py-3 py-md-2" onclick="setFormaPago('Efectivo', '💳 Efectivo')">💳 Efectivo</button>
                <button type="button" class="btn btn-outline-dark fw-bold text-start py-3 py-md-2" onclick="setFormaPago('Transferencia', '🏦 Transferencia')">🏦 Transferencia</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL ANTICIPO -->
<div class="modal fade" id="modalAnticipo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-cash me-2 text-success"></i>Monto de Anticipo</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <input type="number" inputmode="decimal" step="0.01" id="temp_anticipo" class="form-control form-control-lg rounded-3 fw-bold text-success fs-4" value="{{ $anticipoInit }}" min="0">
                <button type="button" class="btn btn-success rounded-pill w-100 fw-bold mt-3 py-2" onclick="setAnticipo()">Aplicar Anticipo</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL CLIENTE ÚNICO CON REGISTRO EXPRESS -->
<div class="modal fade" id="modalBuscarCliente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0 d-flex justify-content-between align-items-center">
                <h5 class="modal-title fw-bold text-dark mb-0">
                    <i class="bi bi-people text-danger me-2"></i>Seleccionar Cliente
                </h5>
                <div class="d-flex align-items-center gap-2">
                    @if($puedeCrearCliente)
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold shadow-sm" onclick="toggleFormNuevoClientePos()">
                            <i class="bi bi-person-plus-fill me-1"></i> + Nuevo
                        </button>
                    @endif
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            
            <div class="modal-body py-3">
                @if($puedeCrearCliente)
                    <div id="box_nuevo_cliente_pos" class="p-3 border rounded-4 bg-light mb-3" style="display: none;">
                        <h6 class="fw-bold text-success mb-3">
                            <i class="bi bi-person-check-fill me-1"></i> Registro Rápido de Cliente
                        </h6>
                        <div class="row g-2 mb-2">
                            <div class="col-12 col-md-6">
                                <input type="text" id="pos_nc_nombre" class="form-control rounded-3" placeholder="Nombre completo (*)">
                            </div>
                            <div class="col-12 col-md-6">
                                <input type="tel" inputmode="tel" id="pos_nc_telefono" class="form-control rounded-3" placeholder="Teléfono (10 dígitos)">
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-12 col-md-4">
                                <input type="text" id="pos_nc_ciudad" class="form-control rounded-3" placeholder="Ciudad / Población">
                            </div>
                            <div class="col-12 col-md-4">
                                <input type="text" id="pos_nc_colonia" class="form-control rounded-3" placeholder="Colonia">
                            </div>
                            <div class="col-12 col-md-4">
                                <input type="text" id="pos_nc_calle" class="form-control rounded-3" placeholder="Calle y número">
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-12">
                                <input type="text" id="pos_nc_referencias" class="form-control rounded-3" placeholder="Pistas o señas del domicilio (Opcional)">
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" onclick="toggleFormNuevoClientePos()">Cancelar</button>
                            <button type="button" class="btn btn-sm btn-success rounded-pill px-4 fw-bold shadow-sm" onclick="guardarYAsignarClientePos()">
                                <i class="bi bi-check-circle me-1"></i> Guardar y Asignar
                            </button>
                        </div>
                    </div>
                @endif

                <div class="input-group mb-3">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-search"></i></span>
                    <input type="text" id="input_buscar_cliente" class="form-control bg-light border-start-0 ps-0" enterkeyhint="search" placeholder="Buscar por nombre, ciudad, teléfono o señas..." onkeyup="filtrarClientesModal()">
                </div>

                <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light text-muted extra-small sticky-top">
                            <tr>
                                <th>Cliente</th>
                                <th class="d-none d-sm-table-cell">Ubicación</th>
                                <th class="d-none d-md-table-cell">Teléfono</th>
                                <th class="text-end pe-2">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_clientes_modal">
                            @foreach($clientes as $c)
                                @php $refCliente = $c->referencias ?? ''; @endphp
                                <tr class="item-cliente-modal">
                                    <td>
                                        <strong class="text-dark d-block">{{ $c->nombre }}</strong>
                                        <small class="text-muted d-block">{{ implode(', ', array_filter([$c->calle ?? '', $c->colonia ?? '', $c->ciudad ?? ''])) }}</small>
                                        @if(!empty($c->telefono))
                                            <small class="text-muted d-md-none d-block"><i class="bi bi-telephone me-1"></i>{{ $c->telefono }}</small>
                                        @endif
                                        @if(!empty($refCliente))
                                            <span class="badge bg-info bg-opacity-10 text-dark border border-info-subtle extra-small mt-1 text-wrap text-start">
                                                <i class="bi bi-signpost-split me-1"></i>{{ $refCliente }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="small d-none d-sm-table-cell">{{ implode(', ', array_filter([$c->colonia ?? '', $c->ciudad ?? ''])) ?: '-' }}</td>
                                    <td class="small text-muted d-none d-md-table-cell">{{ $c->telefono ?? 'Sin Teléfono' }}</td>
                                    <td class="text-end pe-2">
                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 py-2 py-md-1 fw-semibold" onclick="setCliente('{{ $c->id }}', '{{ addslashes($c->nombre) }}', '{{ addslashes($refCliente) }}')">
                                            <i class="bi bi-check2 me-1"></i> Elegir
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL COBRADOR -->
<div class="modal fade" id="modalBuscarCobrador" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-truck text-warning me-2"></i>Asignar Cobrador</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div class="list-group list-group-flush">
                    @foreach($cobradores as $cob)
                        <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3 border-0 rounded-3 mb-2 bg-light" onclick="setCobrador('{{ $cob->id }}', '{{ addslashes($cob->username) }}')">
                            <span class="fw-bold text-dark"><i class="bi bi-person-check me-2 text-warning"></i> {{ $cob->username }}</span>
                            <span class="badge bg-warning text-dark rounded-pill px-3 py-2 fw-bold">Seleccionar</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL FRECUENCIA -->
<div class="modal fade" id="modalFrecuencia" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-clock me-2 text-warning"></i>Frecuencia de Pago</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3 d-grid gap-2">
                <button type="button" class="btn btn-outline-warning text-dark fw-bold py-3 py-md-2" onclick="setFrecuencia('Semanal')">Semanal (Cada 7 días)</button>
                <button type="button" class="btn btn-outline-warning text-dark fw-bold py-3 py-md-2" onclick="setFrecuencia('Quincenal')">Quincenal (Cada 15 días)</button>
                <button type="button" class="btn btn-outline-warning text-dark fw-bold py-3 py-md-2" onclick="setFrecuencia('Mensual')">Mensual (Cada 30 días)</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL PAGOS (MESES) -->
<div class="modal fade" id="modalPagos" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-hash me-2 text-warning"></i>Número de Pagos (Meses)</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div class="row g-2">
                    @for($m = 1; $m <= 12; $m++)
                        <div class="col-4">
                            <button type="button" class="btn btn-outline-dark fw-bold w-100 py-3 py-md-2" onclick="setPagos({{ $m }})">{{ $m }} Mes</button>
                        </div>
                    @endfor
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 1ER PAGO -->
<div class="modal fade" id="modalPrimerPago" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-calendar-check me-2 text-warning"></i>Fecha de Primer Pago</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <input type="date" id="temp_primer_pago" class="form-control form-control-lg rounded-3 fw-bold" value="{{ $primerPagoInit }}">
                <button type="button" class="btn btn-warning text-dark rounded-pill w-100 fw-bold mt-3 py-2" onclick="setPrimerPago()">Guardar Fecha</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL DÍA DE COBRO -->
<div class="modal fade" id="modalDiaCobro" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-calendar-day me-2 text-warning"></i>Día de Cobro</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3 d-grid gap-2">
                @foreach(['Sábado', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Domingo'] as $dia)
                    <button type="button" class="btn btn-outline-secondary fw-bold py-2 text-start" onclick="setDiaCobro('{{ $dia }}')">{{ $dia }}</button>
                @endforeach
            </div>
        </div>
    </div>
</div>

<!-- MODAL CATÁLOGO DE PRODUCTOS -->
<div class="modal fade" id="modalCatalogo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-box-seam text-primary me-2"></i>Catálogo Disponible</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <div class="input-group mb-3">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" id="input_buscar_catalogo" class="form-control bg-light border-start-0 ps-0" enterkeyhint="search" placeholder="Nombre, marca, modelo o código..." onkeyup="filtrarCatalogoModal()">
                </div>
                <div class="table-responsive" style="min-height: 280px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light text-muted small">
                            <tr>
                                <th>Producto</th>
                                <th class="text-center">Stock</th>
                                <th class="text-end d-none d-sm-table-cell">P. Contado</th>
                                <th class="text-end pe-2">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_catalogo_modal"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 d-flex justify-content-between align-items-center">
                <small class="text-muted" id="lbl_info_paginacion">Mostrando 0 de 0</small>
                <nav aria-label="Paginación catálogo">
                    <ul class="pagination pagination-sm m-0" id="ul_paginacion_catalogo"></ul>
                </nav>
            </div>
        </div>
    </div>
</div>

<!-- MODAL RESUMEN Y CONFIRMACIÓN DE VENTA (UNIFICADO) -->
<div class="modal fade" id="modalResumenVenta" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-light border-0 rounded-top-4 pb-2">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-receipt-cutoff text-primary fs-4"></i>
                    <span id="txt_titulo_resumen">Resumen de Venta</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body py-3 px-4">
                <!-- Cliente y Tipo -->
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <div>
                        <small class="text-muted text-uppercase fw-bold d-block">Cliente</small>
                        <strong class="text-dark fs-6" id="resumen_cliente_nombre">---</strong>
                    </div>
                    <span class="badge rounded-pill px-3 py-2 bg-primary bg-opacity-10 text-primary" id="resumen_forma_pago">Efectivo</span>
                </div>

                <!-- Desglose de Dinero -->
                <div class="bg-light rounded-3 p-3 mb-3 border">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Subtotal (sin descuentos):</span>
                        <strong id="resSubtotal">$0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1 text-danger" id="filaResDescDirecto" style="display:none !important;">
                        <span>Descuento directo al contrato:</span>
                        <strong id="resDescDirecto">-$0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2 pt-2 border-top fs-5">
                        <span class="fw-bold text-dark">Total de la Venta:</span>
                        <strong class="text-success" id="resumen_total_venta">$0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1 text-success">
                        <span>Anticipo / Enganche hoy:</span>
                        <strong id="resAnticipo">-$0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between pt-2 border-top">
                        <span class="fw-bold text-secondary">Saldo restante en abonos:</span>
                        <strong class="text-primary fs-5" id="resumen_saldo_restante">$0.00</strong>
                    </div>
                </div>

                <!-- Alerta explicativa del Descuento -->
                <div class="alert rounded-3 mb-3 p-3 small" id="resAlertaDescuento"></div>

                <!-- Plan de pagos -->
                <div class="small text-muted d-flex justify-content-between mb-3">
                    <span>Plan: <strong id="resPlanTexto" class="text-dark">-</strong></span>
                    <span>Cuota: <strong id="resCuotaTexto" class="text-dark">$0.00</strong></span>
                </div>

                <!-- Botones PDF (se activan al guardar) -->
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" id="btn_pdf_ticket" class="btn btn-outline-secondary rounded-3 px-3 py-2 fw-bold flex-fill" disabled onclick="abrirPdfTicket()">
                        <i class="bi bi-receipt me-1"></i> Ticket
                    </button>
                    <button type="button" id="btn_pdf_boletas" class="btn btn-outline-secondary rounded-3 px-3 py-2 fw-bold flex-fill" disabled onclick="abrirPdfBoletas()">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Boletas
                    </button>
                </div>
            </div>

            <div class="modal-footer border-0 pt-0 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-secondary rounded-3 fw-bold px-3 py-2" data-bs-dismiss="modal">
                    <i class="bi bi-pencil me-1"></i> Corregir
                </button>
                <button type="button" id="btn_confirmar_guardar" class="btn btn-success rounded-3 fw-bold px-4 py-2 shadow-sm" onclick="enviarVentaBD()">
                    <i class="bi bi-check-lg me-1"></i> {{ $esEdicion ? 'Guardar Cambios' : 'Confirmar y Guardar' }}
                </button>
            </div>
        </div>
    </div>
</div>

<script>

    function abrirResumenVenta() {
        // 1. Validación básica antes de mostrar el modal
        if (!carrito || carrito.length === 0) {
            alert('Agrega al menos un artículo para cerrar la venta.');
            return;
        }

        // 2. Obtener valores actuales del formulario (ajusta los IDs si varían en tu pos.blade.php)
        const selectCliente = document.getElementById('cliente_id');
        const nombreCliente = selectCliente && selectCliente.selectedOptions.length > 0
            ? selectCliente.selectedOptions[0].text
            : 'Cliente seleccionado';

        const tipoVenta   = document.getElementById('tipo_venta')?.value || 'Credito';
        const tipoDesc    = document.getElementById('tipo_descuento')?.value || 'solo_pronto_pago';
        const plazoPromo  = parseInt(document.getElementById('plazo_promocion_meses')?.value || 0);
        const numPagos    = parseInt(document.getElementById('num_pagos')?.value || 1);
        const frecuencia  = document.getElementById('frecuencia_nombre')?.value || 'Semanal';
        const anticipo    = parseFloat(document.getElementById('anticipo')?.value || 0);
        const cuota       = parseFloat(document.getElementById('cuota_pago')?.value || 0);

        // 3. Calcular totales desde el carrito
        let subtotalSinDesc = 0;
        let totalDescuento  = 0;

        carrito.forEach(item => {
            const cant   = parseInt(item.cantidad) || 1;
            const precio = parseFloat(item.precio_unitario ?? item.precio ?? 0);
            const desc   = parseFloat(item.descuento) || 0;

            subtotalSinDesc += (precio * cant);
            totalDescuento  += desc;
        });

        const aplicaAlTotal = (tipoDesc === 'todos_meses' || tipoDesc === 'solo_total');
        const totalContrato = aplicaAlTotal ? Math.max(0, subtotalSinDesc - totalDescuento) : subtotalSinDesc;
        const saldoRestante = Math.max(0, totalContrato - anticipo);

        // 4. Llenar datos en el modal
        const fmt = (n) => '$' + n.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        document.getElementById('resCliente').innerText       = nombreCliente;
        document.getElementById('resTipoVenta').innerText     = tipoVenta;
        document.getElementById('resSubtotal').innerText      = fmt(subtotalSinDesc);
        document.getElementById('resTotalContrato').innerText = fmt(totalContrato);
        document.getElementById('resAnticipo').innerText      = '-' + fmt(anticipo);
        document.getElementById('resSaldoRestante').innerText = fmt(saldoRestante);
        document.getElementById('resPlanTexto').innerText     = `${numPagos} pagos (${frecuencia})`;
        document.getElementById('resCuotaTexto').innerText    = fmt(cuota);

        // Mostrar/ocultar fila de descuento directo
        const filaDesc = document.getElementById('filaResDescDirecto');
        if (aplicaAlTotal && totalDescuento > 0) {
            filaDesc.style.setProperty('display', 'flex', 'important');
            document.getElementById('resDescDirecto').innerText = '-' + fmt(totalDescuento);
        } else {
            filaDesc.style.setProperty('display', 'none', 'important');
        }

        // 5. Mensaje claro según cómo aplicó el descuento
        const alerta = document.getElementById('resAlertaDescuento');
        if (totalDescuento <= 0) {
            alerta.className = 'alert alert-secondary rounded-3 mb-3 p-3 small';
            alerta.innerHTML = `<i class="bi bi-info-circle-fill me-1"></i> <strong>Sin descuento aplicado:</strong> La venta se cerrará con su precio normal.`;
        } else if (tipoDesc === 'solo_pronto_pago') {
            alerta.className = 'alert alert-warning rounded-3 mb-3 p-3 small';
            alerta.innerHTML = `
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                <strong>Descuento de ${fmt(totalDescuento)} SOLO en Pronto Pago:</strong>
                NO se descuenta del Total del contrato (${fmt(totalContrato)}).
                El cliente solo recibe este ahorro si liquida antes del <strong>Mes ${plazoPromo}</strong>.
            `;
        } else {
            alerta.className = 'alert alert-success rounded-3 mb-3 p-3 small';
            alerta.innerHTML = `
                <i class="bi bi-check-circle-fill me-1"></i>
                <strong>Descuento de ${fmt(totalDescuento)} aplicado AL TOTAL:</strong>
                Ya se restó directamente del contrato. El cliente deberá cubrir únicamente <strong>${fmt(saldoRestante)}</strong> en abonos.
            `;
        }

        // 6. Abrir modal
        const modal = new bootstrap.Modal(document.getElementById('modalResumenVenta'));
        modal.show();
    }

    function confirmarYGuardarVenta() {
        const btn = document.getElementById('btnConfirmarCierreVenta');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Guardando...';
        }

        // Cierra el modal y llama a tu función original de guardado en el POS
        const modalEl = document.getElementById('modalResumenVenta');
        const modalInstance = bootstrap.Modal.getInstance(modalEl);
        if (modalInstance) modalInstance.hide();

        // ⚠️ Reemplaza "guardarVenta()" por el nombre exacto de tu función que hace el fetch/submit al backend
        guardarVenta();
    }


    const puedeDescontarPOS  = @json($puedeDescontarPOS);
    const esEdicionVenta     = @json($esEdicion);
    const abonosPreviosVenta = @json(floatval($abonosPrevios ?? 0));
    const urlGuardarVenta    = @json($esEdicion ? route('ventas.update', $ventaEditar->id) : route('ventas.store'));

    let carrito = @json($carritoInicial ?? []);
    let articulosDB = @json($articulosEnStock);
    let ventaProcesadaId = @json($esEdicion ? $ventaEditar->id : null);
    let detallesVentaIds = [];
    let ventaFinalizadaExitosamente = false;

    if (esEdicionVenta && Array.isArray(carrito)) {
        carrito = carrito.map(item => {
            const precioGuardado = parseFloat(
                item.precio_unitario_original ?? item.precio_unitario ?? item.precio ?? item.pcontado ?? 0
            );
            return {
                ...item,
                es_item_original: true,
                precio_original: precioGuardado
            };
        });
    }

    function debeConservarPrecios() {
        if (!esEdicionVenta) return false;
        const chk = document.getElementById('chk_conservar_precios');
        return chk ? chk.checked : false;
    }

    function obtenerPrecioUnitarioItem(item, tipo, meses) {
        if (debeConservarPrecios() && item.es_item_original && item.precio_original > 0) {
            return parseFloat(item.precio_original);
        }

        let precioUnitario = parseFloat(item.pcontado);
        if (tipo === 'Credito') {
            const precioMesObj = (item.precios_credito || []).find(p => p.meses === meses);
            if (precioMesObj) {
                precioUnitario = parseFloat(precioMesObj.precio_total);
            } else {
                const utilidades = { 1:40, 2:35, 3:30, 4:25, 5:20, 6:15, 7:10, 8:5, 9:0, 10:0, 11:0, 12:0 };
                const pct = utilidades[meses] || 0;
                precioUnitario = parseFloat(item.pcompra) + (parseFloat(item.pcompra) * (pct / 100));
            }
        }
        return precioUnitario;
    }

    function setVendedor(id, nombre) {
        document.getElementById('input_vendedor_id').value = id;
        document.getElementById('lbl_vendedor_nombre').innerHTML = `<i class="bi bi-person-badge-fill text-primary me-1"></i> ${nombre}`;
        cerrarModal('modalVendedor');

        if (carrito.length > 0 && !confirm('⚠️ Cambiar de vendedor reiniciará el carrito. ¿Continuar?')) return;
        carrito = [];

        fetch(`{{ route('ventas.pos') }}?vendedor_id=${id}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(res => res.json())
        .then(data => {
            articulosDB = data.articulos;
            articulosFiltrados = [...articulosDB];
            document.getElementById('lbl_cant_articulos').innerText = articulosDB.length;

            paginaActualCatalogo = 1;
            renderizarTablaCatalogoModal();
            recalcularPreciosTabla();
        });
    }

    function setTipoVenta(tipo, label) {
        document.getElementById('tipo_venta').value = tipo;
        document.getElementById('lbl_tipo_venta').innerText = label;
        cerrarModal('modalTipoVenta');
        alternarTipoVenta();
    }

    function setFechaVenta() {
        const val = document.getElementById('temp_fecha_venta').value;
        document.getElementById('input_fecha_venta').value = val;
        const partes = val.split('-');
        document.getElementById('lbl_fecha_venta').innerHTML = `<i class="bi bi-calendar-event me-1"></i> ${partes[2]}/${partes[1]}/${partes[0]}`;
        cerrarModal('modalFechaVenta');
    }

    function setFormaPago(val, label) {
        document.getElementById('input_forma_pago').value = val;
        document.getElementById('lbl_forma_pago').innerText = label;
        cerrarModal('modalFormaPago');
    }

    function setAnticipo() {
        const val = parseFloat(document.getElementById('temp_anticipo').value) || 0;
        document.getElementById('anticipo').value = val;
        document.getElementById('lbl_anticipo').innerText = `$${val.toFixed(2)}`;
        cerrarModal('modalAnticipo');
        calcularTotales();
    }

    function setCliente(id, nombre, referencias = '') {
        document.getElementById('input_cliente_id').value = id;
        document.getElementById('lbl_cliente_nombre').className = 'fw-bold text-dark d-block text-truncate mt-1 fs-6';
        document.getElementById('lbl_cliente_nombre').innerHTML = `<i class="bi bi-person-check-fill text-success me-1"></i> ${nombre}`;
        const inputRef = document.getElementById('input_referencias_domicilio');
        if (inputRef) {
            inputRef.value = referencias || '';
        }
        cerrarModal('modalBuscarCliente');
    }

    function setCobrador(id, nombre) {
        document.getElementById('input_cobrador_id').value = id;
        document.getElementById('lbl_cobrador_nombre').className = 'fw-bold text-dark d-block text-truncate mt-1';
        document.getElementById('lbl_cobrador_nombre').innerHTML = `<i class="bi bi-check-circle-fill text-success me-1"></i> ${nombre}`;
        cerrarModal('modalBuscarCobrador');
    }

    function setFrecuencia(val) {
        document.getElementById('frecuencia_nombre').value = val;
        document.getElementById('lbl_frecuencia').innerText = val;
        cerrarModal('modalFrecuencia');
        recalcularPreciosTabla();
    }

    function setPagos(val) {
        document.getElementById('num_pagos').value = val;
        document.getElementById('lbl_num_pagos').innerText = val;
        cerrarModal('modalPagos');
        recalcularPreciosTabla();
    }

    function setPrimerPago() {
        const val = document.getElementById('temp_primer_pago').value;
        document.getElementById('input_fecha_primer_pago').value = val;
        const partes = val.split('-');
        document.getElementById('lbl_fecha_primer_pago').innerHTML = `<i class="bi bi-calendar-check me-1"></i>${partes[2]}/${partes[1]}/${partes[0]}`;
        cerrarModal('modalPrimerPago');
    }

    function setDiaCobro(val) {
        document.getElementById('input_dia_semana').value = val;
        document.getElementById('lbl_dia_semana').innerText = val;
        cerrarModal('modalDiaCobro');
    }

    function cerrarModal(modalId) {
        const modalEl = document.getElementById(modalId);
        if (modalEl) {
            const instance = bootstrap.Modal.getInstance(modalEl);
            if (instance) {
                instance.hide();
            }
        }
        setTimeout(() => {
            const backdrops = document.querySelectorAll('.modal-backdrop');
            if (document.querySelectorAll('.modal.show').length === 0) {
                backdrops.forEach(b => b.remove());
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('padding-right');
                document.body.style.removeProperty('overflow');
            }
        }, 200);
    }

    let timerBuscarClientePos = null;

    function filtrarClientesModal() {
        clearTimeout(timerBuscarClientePos);
        const q = document.getElementById('input_buscar_cliente').value.trim();

        timerBuscarClientePos = setTimeout(() => {
            fetch(`{{ route('ventas.clientes.buscar') }}?q=${encodeURIComponent(q)}`, {
                headers: { 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(clientes => {
                const tbody = document.getElementById('tbody_clientes_modal');
                if (!clientes.length) {
                    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">No se encontraron clientes.</td></tr>`;
                    return;
                }

                tbody.innerHTML = clientes.map(c => {
                    const ubicacion = [c.colonia, c.ciudad].filter(Boolean).join(', ') || '-';
                    const dirCompleta = [c.calle, c.colonia, c.ciudad].filter(Boolean).join(', ');
                    const nombreEsc = (c.nombre || '').replace(/'/g, "\\'");
                    const refTexto  = c.referencias || '';
                    const refEsc    = refTexto.replace(/'/g, "\\'").replace(/\r?\n/g, ' ');
                    const badgeRef  = refTexto
                        ? `<span class="badge bg-info bg-opacity-10 text-dark border border-info-subtle extra-small mt-1 text-wrap text-start"><i class="bi bi-signpost-split me-1"></i>${refTexto}</span>`
                        : '';

                    return `
                        <tr class="item-cliente-modal">
                            <td>
                                <strong class="text-dark d-block">${c.nombre}</strong>
                                <small class="text-muted d-block">${dirCompleta}</small>
                                ${c.telefono ? `<small class="text-muted d-md-none d-block"><i class="bi bi-telephone me-1"></i>${c.telefono}</small>` : ''}
                                ${badgeRef}
                            </td>
                            <td class="small d-none d-sm-table-cell">${ubicacion}</td>
                            <td class="small text-muted d-none d-md-table-cell">${c.telefono || 'Sin Teléfono'}</td>
                            <td class="text-end pe-2">
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 py-2 py-md-1 fw-semibold" onclick="setCliente('${c.id}', '${nombreEsc}', '${refEsc}')">
                                    <i class="bi bi-check2 me-1"></i> Elegir
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');
            });
        }, 250);
    }

    function alternarTipoVenta() {
        const tipo = document.getElementById('tipo_venta').value;
        const camposCredito = document.querySelectorAll('.campo-credito');
        const btnFinalizar = document.getElementById('btn_finalizar');
        const btnFinalizarMovil = document.getElementById('btn_finalizar_movil');

        if (tipo === 'Contado') {
            camposCredito.forEach(el => el.style.display = 'none');
            if (btnFinalizar) {
                if (esEdicionVenta) {
                    btnFinalizar.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar Cambios (Contado)';
                    btnFinalizar.className = 'btn btn-warning text-dark rounded-pill px-4 fw-bold shadow-sm d-none d-md-inline-block';
                } else {
                    btnFinalizar.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Finalizar Venta Contado';
                    btnFinalizar.className = 'btn btn-success rounded-pill px-4 fw-bold shadow-sm d-none d-md-inline-block';
                }
            }
            if (btnFinalizarMovil) {
                btnFinalizarMovil.innerHTML = esEdicionVenta
                    ? '<i class="bi bi-check2-circle me-1"></i> Guardar'
                    : '<i class="bi bi-check2-circle me-1"></i> Finalizar';
            }
        } else {
            camposCredito.forEach(el => el.style.display = 'block');
            if (btnFinalizar) {
                if (esEdicionVenta) {
                    btnFinalizar.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar Cambios (Crédito)';
                    btnFinalizar.className = 'btn btn-warning text-dark rounded-pill px-4 fw-bold shadow-sm d-none d-md-inline-block';
                } else {
                    btnFinalizar.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Finalizar Venta Crédito';
                    btnFinalizar.className = 'btn btn-primary rounded-pill px-4 fw-bold shadow-sm d-none d-md-inline-block';
                }
            }
            if (btnFinalizarMovil) {
                btnFinalizarMovil.innerHTML = esEdicionVenta
                    ? '<i class="bi bi-check2-circle me-1"></i> Guardar'
                    : '<i class="bi bi-check2-circle me-1"></i> Finalizar';
            }
        }

        recalcularPreciosTabla();
    }

    function agregarArticulo(art) {
        const existe = carrito.find(item => item.id === art.id);

        if (existe) {
            if (existe.cantidad < art.stock_vendedor) {
                existe.cantidad++;
            } else {
                alert('⚠️ Has alcanzado el límite de stock disponible.');
            }
        } else {
            carrito.push({
                id: art.id,
                nombre: art.nombre,
                pcompra: parseFloat(art.pcompra),
                pcontado: parseFloat(art.pcontado),
                precios_credito: art.precios || [],
                cantidad: 1,
                n_serie: '',
                descuento: 0,
                stock_max: art.stock_vendedor,
                es_item_original: false,
                precio_original: 0
            });
        }

        recalcularPreciosTabla();
        cerrarModal('modalCatalogo');
    }

    function recalcularPreciosTabla() {
        const tipo = document.getElementById('tipo_venta').value;
        const meses = parseInt(document.getElementById('num_pagos').value) || 1;
        const conservar = debeConservarPrecios();

        const lblModo = document.getElementById('lbl_modo_precios');
        if (lblModo) {
            lblModo.innerHTML = conservar
                ? '<i class="bi bi-lock-fill text-success me-1"></i> Conservar precios de la venta'
                : '<i class="bi bi-arrow-repeat text-primary me-1"></i> Actualizar precios con catálogo';
        }

        const tbody = document.getElementById('body_articulos');
        const contMovil = document.getElementById('contenedor_carrito_movil');

        tbody.innerHTML = '';
        if (contMovil) contMovil.innerHTML = '';

        if (carrito.length === 0) {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-4">No hay artículos agregados a la venta.</td></tr>`;
            if (contMovil) {
                contMovil.innerHTML = `
                    <div class="card border-0 shadow-sm rounded-4 bg-white p-4 text-center text-muted">
                        <i class="bi bi-cart-x fs-1 d-block mb-2 text-secondary"></i>
                        No hay artículos agregados. Toca <strong>Ver Productos</strong> para agregar.
                    </div>`;
            }
            calcularTotales();
            return;
        }

        carrito.forEach((item, index) => {
            const precioUnitario = obtenerPrecioUnitarioItem(item, tipo, meses);
            const descuento = parseFloat(item.descuento) || 0;
            const subtotal = (precioUnitario * item.cantidad) - descuento;

            const badgeFijo = (conservar && item.es_item_original)
                ? `<span class="badge bg-success bg-opacity-10 text-success border border-success-subtle ms-1" style="font-size: 0.65rem;">Precio original</span>`
                : '';

            tbody.innerHTML += `
                <tr>
                    <td class="text-center ps-4">
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-circle" onclick="eliminarItem(${index})">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                    <td class="text-center">
                        <div class="input-group input-group-sm">
                            <button type="button" class="btn btn-outline-secondary" onclick="cambiarCantidad(${index}, -1)">-</button>
                            <input type="number" class="form-control text-center px-0 fw-bold" value="${item.cantidad}" readonly>
                            <button type="button" class="btn btn-outline-secondary" onclick="cambiarCantidad(${index}, 1)">+</button>
                        </div>
                    </td>
                    <td>
                        <strong class="text-dark d-block">${item.nombre} ${badgeFijo}</strong>
                        <input type="hidden" name="articulos[${index}][id]" value="${item.id}">
                        <input type="hidden" name="articulos[${index}][cantidad]" value="${item.cantidad}">
                        <input type="hidden" name="articulos[${index}][precio_unitario]" value="${precioUnitario}">
                        <input type="hidden" name="articulos[${index}][subtotal]" value="${subtotal}">
                    </td>
                    <td>
                        <input type="text" id="desktop_serie_${index}" name="articulos[${index}][n_serie]" class="form-control form-control-sm bg-light" placeholder="# Agregar S/N" value="${item.n_serie || ''}" oninput="sincronizarSerie(${index}, this.value)">
                    </td>
                    <td class="text-end">
                        <input type="number" step="0.01" name="articulos[${index}][descuento]" 
                               class="form-control form-control-sm text-end ${puedeDescontarPOS ? '' : 'bg-light text-muted'}" 
                               value="${descuento}" 
                               ${puedeDescontarPOS ? `oninput="actualizarDescuento(${index}, this.value)"` : 'readonly title="Sin permiso para aplicar descuentos"'}>
                    </td>
                    <td class="text-end fw-semibold">$${precioUnitario.toFixed(2)}</td>
                    <td class="text-end pe-4 fw-bold text-primary">$${subtotal.toFixed(2)}</td>
                </tr>
            `;

            if (contMovil) {
                contMovil.innerHTML += `
                    <div class="card border-0 shadow-sm rounded-4 bg-white p-3 mb-2">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div class="min-w-0">
                                <strong class="text-dark d-block text-truncate">${item.nombre}</strong>
                                ${badgeFijo}
                                <small class="text-muted d-block mt-1">Precio U.: <strong class="text-dark">$${precioUnitario.toFixed(2)}</strong></small>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-circle flex-shrink-0" onclick="eliminarItem(${index})">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>

                        <div class="row g-2 align-items-center mb-2">
                            <div class="col-6">
                                <small class="text-muted fw-bold d-block extra-small mb-1">Cantidad</small>
                                <div class="input-group input-group-sm">
                                    <button type="button" class="btn btn-outline-secondary fw-bold px-2" onclick="cambiarCantidad(${index}, -1)">-</button>
                                    <input type="text" class="form-control text-center fw-bold bg-white" value="${item.cantidad}" readonly>
                                    <button type="button" class="btn btn-outline-secondary fw-bold px-2" onclick="cambiarCantidad(${index}, 1)">+</button>
                                </div>
                            </div>
                            <div class="col-6 text-end">
                                <small class="text-muted fw-bold d-block extra-small mb-1">Subtotal</small>
                                <span class="fw-bold text-primary fs-5">$${subtotal.toFixed(2)}</span>
                            </div>
                        </div>

                        <div class="row g-2">
                            <div class="col-7">
                                <input type="text" class="form-control form-control-sm bg-light" placeholder="# Serie (Opcional)" value="${item.n_serie || ''}" oninput="sincronizarSerie(${index}, this.value)">
                            </div>
                            <div class="col-5">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light text-muted px-1">-$</span>
                                    <input type="number" inputmode="decimal" step="0.01"
                                           class="form-control text-end px-1 ${puedeDescontarPOS ? '' : 'bg-light text-muted'}"
                                           placeholder="Desc."
                                           value="${descuento > 0 ? descuento : ''}"
                                           ${puedeDescontarPOS ? `onchange="actualizarDescuento(${index}, this.value)"` : 'readonly'}>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }
        });

        calcularTotales();
    }

    function sincronizarSerie(index, valor) {
        carrito[index].n_serie = valor;
        const inputDesktop = document.getElementById(`desktop_serie_${index}`);
        if (inputDesktop && inputDesktop.value !== valor) {
            inputDesktop.value = valor;
        }
    }

    function cambiarCantidad(index, delta) {
        const item = carrito[index];
        const nuevaCant = item.cantidad + delta;

        if (nuevaCant >= 1 && nuevaCant <= item.stock_max) {
            item.cantidad = nuevaCant;
            recalcularPreciosTabla();
        } else if (nuevaCant > item.stock_max) {
            alert('⚠️ Supera el stock disponible.');
        }
    }

    function actualizarDescuento(index, val) {
        if (!puedeDescontarPOS) return;
        carrito[index].descuento = parseFloat(val) || 0;
        recalcularPreciosTabla();
    }

    function eliminarItem(index) {
        carrito.splice(index, 1);
        recalcularPreciosTabla();
    }

    function calcularTotales() {
        const tipo = document.getElementById('tipo_venta').value;
        const meses = parseInt(document.getElementById('num_pagos').value) || 1;
        const anticipo = parseFloat(document.getElementById('anticipo').value) || 0;
        const selectPromo = document.getElementById('select_plazo_promocion');
        const mesesPromo = selectPromo ? (parseInt(selectPromo.value) || 0) : 0;
        const tipoDesc = document.getElementById('select_tipo_descuento')?.value || 'solo_pronto_pago';

        let totalVenta = 0;
        let totalPromo = 0;
        let totalDescuento = 0;

        carrito.forEach(item => {
            const precio = obtenerPrecioUnitarioItem(item, tipo, meses);
            let precioPromoItem = precio;

            if (tipo === 'Credito' && mesesPromo > 0) {
                const promoObj = (item.precios_credito || []).find(p => p.meses === mesesPromo);
                precioPromoItem = promoObj
                    ? parseFloat(promoObj.precio_total)
                    : (parseFloat(item.pcompra) + (parseFloat(item.pcompra) * (({ 1:40, 2:35, 3:30, 4:25, 5:20, 6:15, 7:10, 8:5 }[mesesPromo] || 0) / 100)));
            }

            const cant = parseInt(item.cantidad) || 1;
            const desc = parseFloat(item.descuento) || 0;

            totalDescuento += desc;

            totalVenta += (tipoDesc === 'solo_pronto_pago')
                ? (precio * cant)
                : (precio * cant) - desc;

            totalPromo += (tipoDesc === 'solo_total')
                ? (precioPromoItem * cant)
                : (precioPromoItem * cant) - desc;
        });

        const saldoRestante = Math.max(0, totalVenta - anticipo - abonosPreviosVenta);
        const cuota = (tipo === 'Credito' && meses > 0) ? (saldoRestante / meses) : saldoRestante;

        document.getElementById('txt_subtotal').innerText = `$${saldoRestante.toFixed(2)}`;
        document.getElementById('input_subtotal').value = saldoRestante.toFixed(2);

        document.getElementById('txt_total').innerText = `$${totalVenta.toFixed(2)}`;
        document.getElementById('input_total').value = totalVenta.toFixed(2);

        document.getElementById('txt_cuota').innerText = `$${cuota.toFixed(2)}`;
        document.getElementById('input_cuota').value = cuota.toFixed(2);

        const txtTotalMovil = document.getElementById('txt_total_movil');
        const txtCuotaMovil = document.getElementById('txt_cuota_movil');
        if (txtTotalMovil) txtTotalMovil.innerText = `$${totalVenta.toFixed(2)}`;
        if (txtCuotaMovil) {
            txtCuotaMovil.innerText = (tipo === 'Credito') ? `($${cuota.toFixed(2)}/m)` : '';
        }

        const lblPreview = document.getElementById('lbl_preview_promo');
        if (lblPreview) {
            if (tipo === 'Credito' && mesesPromo > 0 && carrito.length > 0) {
                if (mesesPromo >= meses) {
                    lblPreview.style.display = 'block';
                    lblPreview.className = 'd-block fw-bold text-danger mt-1';
                    lblPreview.innerText = `⚠️ El plazo promocional (${mesesPromo}m) debe ser menor al contrato (${meses}m).`;
                } else {
                    lblPreview.style.display = 'block';
                    lblPreview.className = 'd-block fw-bold text-primary mt-1';
                    lblPreview.innerText = `Ahorro: $${totalDescuento.toFixed(2)}`;
                }
            } else {
                lblPreview.style.display = 'none';
            }
        }
    }

    function manejarScanner(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            buscarScannerManual();
        }
    }

    function buscarScannerManual() {
        const input = document.getElementById('scanner_input');
        const code = input.value.replace(/\.$/, '').trim();
        if (!code) return;

        const art = articulosDB.find(a => a.barras === code || a.nombre.toLowerCase().includes(code.toLowerCase()));
        if (art) {
            agregarArticulo(art);
            input.value = '';
        } else {
            alert('⚠️ Producto no encontrado en tu inventario.');
        }
    }

    function resetearVenta() {
        if (confirm('¿Deseas cancelar la venta actual y limpiar la pantalla?')) {
            carrito = [];
            document.getElementById('form_venta').reset();
            alternarTipoVenta();
        }
    }

    function cancelarYEliminarVentaEdicion() {
        if (confirm('⚠️ ¡ATENCIÓN! ¿Confirmas que deseas CANCELAR Y ELIMINAR por completo esta venta del sistema?\n\nLa mercancía será devuelta al inventario del vendedor y el registro quedará eliminado.')) {
            const formDel = document.getElementById('form_cancelar_eliminar_venta');
            if (formDel) formDel.submit();
        }
    }

    let paginaActualCatalogo = 1;
    const articulosPorPagina = 6;
    let articulosFiltrados = [...articulosDB];

    function filtrarCatalogoModal() {
        const q = document.getElementById('input_buscar_catalogo').value.toLowerCase().trim();
        
        articulosFiltrados = articulosDB.filter(art => {
            const nombre = (art.nombre || '').toLowerCase();
            const marca = (art.marca || '').toLowerCase();
            const modelo = (art.modelo || '').toLowerCase();
            const barras = (art.barras || '').toLowerCase();
            
            return nombre.includes(q) || marca.includes(q) || modelo.includes(q) || barras.includes(q);
        });

        paginaActualCatalogo = 1;
        renderizarTablaCatalogoModal();
    }

    function renderizarTablaCatalogoModal() {
        const tbody = document.getElementById('tbody_catalogo_modal');
        const lblInfo = document.getElementById('lbl_info_paginacion');
        const ulPaginacion = document.getElementById('ul_paginacion_catalogo');

        tbody.innerHTML = '';
        ulPaginacion.innerHTML = '';

        const total = articulosFiltrados.length;

        if (total === 0) {
            tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-4"><i class="bi bi-search me-1"></i> No se encontraron productos.</td></tr>`;
            lblInfo.innerText = '0 productos';
            return;
        }

        const totalPaginas = Math.ceil(total / articulosPorPagina);
        if (paginaActualCatalogo > totalPaginas) paginaActualCatalogo = totalPaginas;

        const inicio = (paginaActualCatalogo - 1) * articulosPorPagina;
        const fin = Math.min(inicio + articulosPorPagina, total);
        const articulosPagina = articulosFiltrados.slice(inicio, fin);

        articulosPagina.forEach(art => {
            let condicionStr = art.condicion || 'Nuevo';
            let badgeCondicion = '<span class="badge bg-success bg-opacity-10 text-success border border-success ms-1">Nuevo</span>';
            
            if (condicionStr === 'Devolución' || condicionStr === 'Devolucion') {
                badgeCondicion = '<span class="badge bg-warning bg-opacity-10 text-dark border border-warning ms-1">Devolución</span>';
            } else if (condicionStr === 'Recogido') {
                badgeCondicion = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger ms-1">Recogido</span>';
            }

            tbody.innerHTML += `
                <tr>
                    <td>
                        <div class="d-flex flex-wrap align-items-center">
                            <strong class="text-dark">${art.nombre}</strong>
                            ${badgeCondicion}
                        </div>
                        <small class="text-muted d-block">${art.marca || ''} ${art.modelo ? '('+art.modelo+')' : ''} | Cod: ${art.barras || 'S/C'}</small>
                        <small class="text-success fw-bold d-sm-none">Contado: $${parseFloat(art.pcontado).toFixed(2)}</small>
                    </td>
                    <td class="text-center">
                        <span class="badge bg-light text-dark border border-secondary px-2 py-1 rounded-pill fw-bold">
                            ${art.stock_vendedor}
                        </span>
                    </td>
                    <td class="text-end fw-bold text-success d-none d-sm-table-cell">$${parseFloat(art.pcontado).toFixed(2)}</td>
                    <td class="text-end pe-2">
                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-2 py-md-1 fw-semibold shadow-sm" onclick='agregarArticulo(${JSON.stringify(art)})'>
                            <i class="bi bi-plus-lg"></i> Agregar
                        </button>
                    </td>
                </tr>
            `;
        });

        lblInfo.innerText = `${inicio + 1}-${fin} de ${total}`;

        ulPaginacion.innerHTML += `
            <li class="page-item ${paginaActualCatalogo === 1 ? 'disabled' : ''}">
                <button type="button" class="page-link" onclick="cambiarPaginaCatalogo(${paginaActualCatalogo - 1})">«</button>
            </li>
        `;

        for (let p = 1; p <= totalPaginas; p++) {
            ulPaginacion.innerHTML += `
                <li class="page-item ${p === paginaActualCatalogo ? 'active' : ''}">
                    <button type="button" class="page-link fw-semibold" onclick="cambiarPaginaCatalogo(${p})">${p}</button>
                </li>
            `;
        }

        ulPaginacion.innerHTML += `
            <li class="page-item ${paginaActualCatalogo === totalPaginas ? 'disabled' : ''}">
                <button type="button" class="page-link" onclick="cambiarPaginaCatalogo(${paginaActualCatalogo + 1})">»</button>
            </li>
        `;
    }

    function cambiarPaginaCatalogo(nuevaPagina) {
        const totalPaginas = Math.ceil(articulosFiltrados.length / articulosPorPagina);
        if (nuevaPagina >= 1 && nuevaPagina <= totalPaginas) {
            paginaActualCatalogo = nuevaPagina;
            renderizarTablaCatalogoModal();
        }
    }

    function prepararResumenVenta() {
        if (ventaFinalizadaExitosamente) {
            alert('⚠️ Esta venta ya fue guardada correctamente.');
            return;
        }

        const clienteId = document.getElementById('input_cliente_id').value;
        if (!clienteId) {
            alert('⚠️ Por favor selecciona un Cliente antes de finalizar.');
            return;
        }

        if (carrito.length === 0) {
            alert('⚠️ Debes agregar al menos un artículo a la venta.');
            return;
        }

        ocultarOverlaysCarga();

        const tipo       = document.getElementById('tipo_venta').value;
        const meses      = parseInt(document.getElementById('num_pagos').value) || 1;
        const frecuencia = document.getElementById('frecuencia_nombre').value || 'Semanal';
        const anticipo   = parseFloat(document.getElementById('anticipo').value) || 0;
        const cuota      = parseFloat(document.getElementById('input_cuota').value) || 0;
        const tipoDesc   = document.getElementById('select_tipo_descuento')?.value || 'solo_pronto_pago';
        const plazoPromo = parseInt(document.getElementById('select_plazo_promocion')?.value || 0);

        let subtotalSinDesc = 0;
        let totalDescuento  = 0;

        carrito.forEach(item => {
            const cant   = parseInt(item.cantidad) || 1;
            const precio = obtenerPrecioUnitarioItem(item, tipo, meses);
            const desc   = parseFloat(item.descuento) || 0;
            subtotalSinDesc += (precio * cant);
            totalDescuento  += desc;
        });

        const totalVenta    = parseFloat(document.getElementById('input_total').value) || 0;
        const saldoRestante = Math.max(0, totalVenta - anticipo - abonosPreviosVenta);
        const aplicaAlTotal = (tipoDesc === 'todos_meses' || tipoDesc === 'solo_total');

        const fmt = (n) => '$' + n.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        document.getElementById('txt_titulo_resumen').innerText = esEdicionVenta
            ? 'Confirmar Cambios en la Venta'
            : ((tipo === 'Contado') ? 'Resumen de Venta de Contado' : 'Resumen de Venta a Crédito');

        document.getElementById('resumen_cliente_nombre').innerText = document.getElementById('lbl_cliente_nombre').innerText;
        document.getElementById('resumen_forma_pago').innerText     = document.getElementById('lbl_forma_pago').innerText;
        document.getElementById('resSubtotal').innerText            = fmt(subtotalSinDesc);
        document.getElementById('resumen_total_venta').innerText    = fmt(totalVenta);
        document.getElementById('resAnticipo').innerText            = '-' + fmt(anticipo);
        document.getElementById('resumen_saldo_restante').innerText = fmt(saldoRestante);
        document.getElementById('resPlanTexto').innerText           = `${meses} pagos (${frecuencia})`;
        document.getElementById('resCuotaTexto').innerText          = fmt(cuota);

        const filaDesc = document.getElementById('filaResDescDirecto');
        if (aplicaAlTotal && totalDescuento > 0) {
            filaDesc.style.setProperty('display', 'flex', 'important');
            document.getElementById('resDescDirecto').innerText = '-' + fmt(totalDescuento);
        } else {
            filaDesc.style.setProperty('display', 'none', 'important');
        }

        const alerta = document.getElementById('resAlertaDescuento');
        if (totalDescuento <= 0) {
            alerta.className = 'alert alert-secondary rounded-3 mb-3 p-3 small';
            alerta.innerHTML = `<i class="bi bi-info-circle-fill me-1"></i> <strong>Sin descuento aplicado:</strong> La venta se cerrará con su precio normal.`;
        } else if (tipoDesc === 'solo_pronto_pago') {
            alerta.className = 'alert alert-warning rounded-3 mb-3 p-3 small';
            alerta.innerHTML = `
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                <strong>Descuento de ${fmt(totalDescuento)} SOLO en Pronto Pago:</strong>
                NO se descuenta del Total del contrato (${fmt(totalVenta)}).
                ${plazoPromo > 0 ? `El cliente solo recibe este ahorro si liquida antes del <strong>Mes ${plazoPromo}</strong>.` : 'Selecciona un plazo de promoción.'}
            `;
        } else {
            alerta.className = 'alert alert-success rounded-3 mb-3 p-3 small';
            alerta.innerHTML = `
                <i class="bi bi-check-circle-fill me-1"></i>
                <strong>Descuento de ${fmt(totalDescuento)} aplicado AL TOTAL:</strong>
                Ya se restó directamente del contrato. El cliente deberá cubrir únicamente <strong>${fmt(saldoRestante)}</strong> en abonos.
            `;
        }

        document.getElementById('btn_pdf_ticket').disabled = true;
        document.getElementById('btn_pdf_boletas').disabled = true;

        const btnAceptar = document.getElementById('btn_confirmar_guardar');
        btnAceptar.disabled = false;
        btnAceptar.innerHTML = esEdicionVenta
            ? '<i class="bi bi-check-lg me-1"></i> Guardar Cambios'
            : '<i class="bi bi-check-lg me-1"></i> Confirmar y Guardar';

        const modalResumenEl = document.getElementById('modalResumenVenta');
        const modalResumen = bootstrap.Modal.getInstance(modalResumenEl) || new bootstrap.Modal(modalResumenEl);
        modalResumen.show();
    }

    function enviarVentaBD() {
        if (ventaFinalizadaExitosamente) return;

        const btnAceptar = document.getElementById('btn_confirmar_guardar');
        const footerModal = document.querySelector('#modalResumenVenta .modal-footer');

        btnAceptar.disabled = true;
        btnAceptar.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';

        const formData = new FormData(document.getElementById('form_venta'));

        fetch(urlGuardarVenta, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            ocultarOverlaysCarga();

            if (data.status === 'success') {
                ventaProcesadaId = data.venta_id;
                detallesVentaIds = data.detalles;
                ventaFinalizadaExitosamente = true;

                document.getElementById('btn_pdf_ticket').disabled = false;
                document.getElementById('btn_pdf_boletas').disabled = false;

                if (document.getElementById('btn_finalizar')) document.getElementById('btn_finalizar').disabled = true;
                if (document.getElementById('btn_finalizar_movil')) document.getElementById('btn_finalizar_movil').disabled = true;
                document.querySelectorAll('#form_venta input, #form_venta button').forEach(el => el.disabled = true);

                if (esEdicionVenta) {
                    footerModal.innerHTML = `
                        <a href="{{ route('ventas.index', ['filtro' => 'Pendiente']) }}" class="btn btn-primary rounded-3 fw-bold px-4 shadow-sm w-100 py-2">
                            <i class="bi bi-arrow-left-circle me-1"></i> Volver a Consulta de Ventas Pendientes
                        </a>
                    `;
                } else {
                    footerModal.innerHTML = `
                        <button type="button" class="btn btn-primary rounded-3 fw-bold px-4 shadow-sm w-100 py-2" onclick="iniciarNuevaVenta()">
                            <i class="bi bi-plus-circle me-1"></i> Iniciar Nueva Venta
                        </button>
                    `;
                }
            } else {
                alert('❌ Error: ' + data.message);
                btnAceptar.disabled = false;
                btnAceptar.innerHTML = esEdicionVenta ? '<i class="bi bi-check-lg me-1"></i> Guardar Cambios' : '<i class="bi bi-check-lg me-1"></i> Aceptar Venta';
            }
        })
        .catch(err => {
            ocultarOverlaysCarga();
            console.error(err);
            alert('❌ Ocurrió un error inesperado al procesar la venta.');
            btnAceptar.disabled = false;
            btnAceptar.innerHTML = esEdicionVenta ? '<i class="bi bi-check-lg me-1"></i> Guardar Cambios' : '<i class="bi bi-check-lg me-1"></i> Aceptar Venta';
        });
    }

    function ocultarOverlaysCarga() {
        const loaderModals = document.querySelectorAll('#modalGuardando, #modalLoading, .loading-overlay');
        loaderModals.forEach(el => {
            el.style.display = 'none';
            const instance = bootstrap.Modal.getInstance(el);
            if (instance) instance.hide();
        });

        const backdrops = document.querySelectorAll('.modal-backdrop');
        if (document.querySelectorAll('.modal.show').length <= 1) {
            backdrops.forEach((b, idx) => {
                if (idx > 0) b.remove();
            });
        }
    }

    function iniciarNuevaVenta() {
        window.location.reload();
    }

    function abrirPdfTicket() {
        if (ventaProcesadaId) {
            const baseUrl = window.location.pathname.split('/ventas')[0];
            const url = `${window.location.origin}${baseUrl}/ventas/${ventaProcesadaId}/pdf-ticket`;
            window.open(url, '_blank');
        }
    }

    function abrirPdfBoletas() {
        if (ventaProcesadaId && detallesVentaIds.length > 0) {
            const baseUrl = window.location.pathname.split('/ventas')[0];
            detallesVentaIds.forEach(detalle => {
                const detalleId = (typeof detalle === 'object') ? (detalle.id || detalle.va_id) : detalle;
                const url = `${window.location.origin}${baseUrl}/ventas/${ventaProcesadaId}/pdf-boleta/${detalleId}`;
                window.open(url, '_blank');
            });
        }
    }

    function toggleFormNuevoClientePos() {
        const box = document.getElementById('box_nuevo_cliente_pos');
        if (!box) return;
        if (box.style.display === 'none') {
            box.style.display = 'block';
            document.getElementById('pos_nc_nombre').focus();
        } else {
            box.style.display = 'none';
        }
    }

    function guardarYAsignarClientePos() {
        const nombre      = document.getElementById('pos_nc_nombre').value.trim();
        const telefono    = document.getElementById('pos_nc_telefono').value.trim();
        const ciudad      = document.getElementById('pos_nc_ciudad').value.trim();
        const colonia     = document.getElementById('pos_nc_colonia').value.trim();
        const calle       = document.getElementById('pos_nc_calle').value.trim();
        const referencias = document.getElementById('pos_nc_referencias').value.trim();

        if (!nombre) {
            alert('⚠️ Ingresa el nombre del cliente.');
            return;
        }

        fetch("{{ route('ventas.clientes.storeAjax') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                nombre: nombre,
                telefono: telefono,
                ciudad: ciudad,
                colonia: colonia,
                calle: calle,
                referencias: referencias
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                const cliente = data.cliente;

                setCliente(cliente.id, cliente.nombre, cliente.referencias || '');

                const tbody = document.getElementById('tbody_clientes_modal');
                const newTr = document.createElement('tr');
                newTr.className = 'item-cliente-modal';

                const ubicacionTexto = [cliente.colonia, cliente.ciudad].filter(Boolean).join(', ') || '-';
                const dirCompleta = [cliente.calle, cliente.colonia, cliente.ciudad].filter(Boolean).join(', ');
                const refEsc = (cliente.referencias || '').replace(/'/g, "\\'").replace(/\r?\n/g, ' ');
                const badgeRef = cliente.referencias
                    ? `<span class="badge bg-info bg-opacity-10 text-dark border border-info-subtle extra-small mt-1 text-wrap text-start"><i class="bi bi-signpost-split me-1"></i>${cliente.referencias}</span>`
                    : '';

                newTr.innerHTML = `
                    <td>
                        <strong class="text-dark d-block">${cliente.nombre}</strong>
                        <small class="text-muted d-block">${dirCompleta}</small>
                        ${cliente.telefono ? `<small class="text-muted d-md-none d-block"><i class="bi bi-telephone me-1"></i>${cliente.telefono}</small>` : ''}
                        ${badgeRef}
                    </td>
                    <td class="small d-none d-sm-table-cell">${ubicacionTexto}</td>
                    <td class="small text-muted d-none d-md-table-cell">${cliente.telefono || 'Sin Teléfono'}</td>
                    <td class="text-end pe-2">
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 py-2 py-md-1 fw-semibold" onclick="setCliente('${cliente.id}', '${cliente.nombre.replace(/'/g, "\\'")}', '${refEsc}')">
                            <i class="bi bi-check2 me-1"></i> Elegir
                        </button>
                    </td>
                `;

                tbody.insertBefore(newTr, tbody.firstChild);

                document.getElementById('pos_nc_nombre').value = '';
                document.getElementById('pos_nc_telefono').value = '';
                document.getElementById('pos_nc_ciudad').value = '';
                document.getElementById('pos_nc_colonia').value = '';
                document.getElementById('pos_nc_calle').value = '';
                document.getElementById('pos_nc_referencias').value = '';
                toggleFormNuevoClientePos();
            } else {
                alert('❌ Error: ' + data.message);
            }
        })
        .catch(err => {
            console.error(err);
            alert('❌ Error de conexión al guardar el cliente.');
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        alternarTipoVenta();
        articulosFiltrados = [...articulosDB];
        renderizarTablaCatalogoModal();
    });

    function abrirResumenVenta() {
    // 1. Validación básica antes de mostrar el modal
    if (!carrito || carrito.length === 0) {
        alert('Agrega al menos un artículo para cerrar la venta.');
        return;
    }

    // 2. Obtener valores actuales del formulario (ajusta los IDs si varían en tu pos.blade.php)
    const selectCliente = document.getElementById('cliente_id');
    const nombreCliente = selectCliente && selectCliente.selectedOptions.length > 0
        ? selectCliente.selectedOptions[0].text
        : 'Cliente seleccionado';

    const tipoVenta   = document.getElementById('tipo_venta')?.value || 'Credito';
    const tipoDesc    = document.getElementById('tipo_descuento')?.value || 'solo_pronto_pago';
    const plazoPromo  = parseInt(document.getElementById('plazo_promocion_meses')?.value || 0);
    const numPagos    = parseInt(document.getElementById('num_pagos')?.value || 1);
    const frecuencia  = document.getElementById('frecuencia_nombre')?.value || 'Semanal';
    const anticipo    = parseFloat(document.getElementById('anticipo')?.value || 0);
    const cuota       = parseFloat(document.getElementById('cuota_pago')?.value || 0);

    // 3. Calcular totales desde el carrito
    let subtotalSinDesc = 0;
    let totalDescuento  = 0;

    carrito.forEach(item => {
        const cant   = parseInt(item.cantidad) || 1;
        const precio = parseFloat(item.precio_unitario ?? item.precio ?? 0);
        const desc   = parseFloat(item.descuento) || 0;

        subtotalSinDesc += (precio * cant);
        totalDescuento  += desc;
    });

    const aplicaAlTotal = (tipoDesc === 'todos_meses' || tipoDesc === 'solo_total');
    const totalContrato = aplicaAlTotal ? Math.max(0, subtotalSinDesc - totalDescuento) : subtotalSinDesc;
    const saldoRestante = Math.max(0, totalContrato - anticipo);

    // 4. Llenar datos en el modal
    const fmt = (n) => '$' + n.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    document.getElementById('resCliente').innerText       = nombreCliente;
    document.getElementById('resTipoVenta').innerText     = tipoVenta;
    document.getElementById('resSubtotal').innerText      = fmt(subtotalSinDesc);
    document.getElementById('resTotalContrato').innerText = fmt(totalContrato);
    document.getElementById('resAnticipo').innerText      = '-' + fmt(anticipo);
    document.getElementById('resSaldoRestante').innerText = fmt(saldoRestante);
    document.getElementById('resPlanTexto').innerText     = `${numPagos} pagos (${frecuencia})`;
    document.getElementById('resCuotaTexto').innerText    = fmt(cuota);

    // Mostrar/ocultar fila de descuento directo
    const filaDesc = document.getElementById('filaResDescDirecto');
    if (aplicaAlTotal && totalDescuento > 0) {
        filaDesc.style.setProperty('display', 'flex', 'important');
        document.getElementById('resDescDirecto').innerText = '-' + fmt(totalDescuento);
    } else {
        filaDesc.style.setProperty('display', 'none', 'important');
    }

    // 5. Mensaje claro según cómo aplicó el descuento
    const alerta = document.getElementById('resAlertaDescuento');
    if (totalDescuento <= 0) {
        alerta.className = 'alert alert-secondary rounded-3 mb-3 p-3 small';
        alerta.innerHTML = `<i class="bi bi-info-circle-fill me-1"></i> <strong>Sin descuento aplicado:</strong> La venta se cerrará con su precio normal.`;
    } else if (tipoDesc === 'solo_pronto_pago') {
        alerta.className = 'alert alert-warning rounded-3 mb-3 p-3 small';
        alerta.innerHTML = `
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>Descuento de ${fmt(totalDescuento)} SOLO en Pronto Pago:</strong>
            NO se descuenta del Total del contrato (${fmt(totalContrato)}).
            El cliente solo recibe este ahorro si liquida antes del <strong>Mes ${plazoPromo}</strong>.
        `;
    } else {
        alerta.className = 'alert alert-success rounded-3 mb-3 p-3 small';
        alerta.innerHTML = `
            <i class="bi bi-check-circle-fill me-1"></i>
            <strong>Descuento de ${fmt(totalDescuento)} aplicado AL TOTAL:</strong>
            Ya se restó directamente del contrato. El cliente deberá cubrir únicamente <strong>${fmt(saldoRestante)}</strong> en abonos.
        `;
    }

    // 6. Abrir modal
    const modal = new bootstrap.Modal(document.getElementById('modalResumenVenta'));
    modal.show();
}

</script>


@endsection