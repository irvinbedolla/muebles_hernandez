@extends('layouts.app')

@section('title', 'Mi Ruta de Cobro - Muebles Hernandez')

@section('content')
<div class="container-fluid px-1 px-md-2 pb-5">

    <!-- BARRA DE ESTADO DE CONEXIÓN Y CORTE RÁPIDO -->
    <div class="card border-0 shadow-sm rounded-4 mb-3" id="card_conexion_status">
        <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center">
                    <span id="dot_conexion" class="spinner-grow spinner-grow-sm text-success me-2" role="status"></span>
                    <div>
                        <strong class="d-block lh-1 text-dark" id="txt_conexion">En línea (Sincronización automática)</strong>
                        <small class="text-muted" id="txt_pendientes_sync">Todo guardado en el sistema</small>
                    </div>
                </div>
                <button type="button" id="btn_sync_manual" class="btn btn-sm btn-outline-primary rounded-3 fw-bold" onclick="sincronizarAbonos(false)">
                    <i class="bi bi-cloud-arrow-up me-1"></i> Enviar ahora
                </button>
            </div>

            <!-- Resumen rápido del cobrador en calle -->
            <div class="row g-2 mt-2 pt-2 border-top text-center">
                <div class="col-6">
                    <small class="text-muted d-block" style="font-size: 0.72rem;">COBRADO EN ESTA RUTA</small>
                    <strong class="text-success fs-6" id="lbl_total_cobrado_hoy">$0.00</strong>
                </div>
                <div class="col-6 border-start">
                    <small class="text-muted d-block" style="font-size: 0.72rem;">POR COBRAR HOY</small>
                    <strong class="text-primary fs-6" id="lbl_total_pendiente_hoy">$0.00</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- ENCABEZADO DE LA RUTA -->
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="fw-bold m-0 text-dark">
            <i class="bi bi-map text-primary me-2"></i>
            <span id="lbl_nombre_ruta">Mi Ruta ({{ \Carbon\Carbon::parse($hoy ?? date('Y-m-d'))->format('d/m/Y') }})</span>
        </h5>
        <span class="badge bg-primary rounded-pill px-3 py-2" id="lbl_total_clientes">0 Clientes</span>
    </div>

    <!-- BUSCADOR INSTANTÁNEO OFFLINE -->
    <div class="mb-2">
        <div class="input-group shadow-sm rounded-4 overflow-hidden">
            <span class="input-group-text bg-white border-0 text-muted"><i class="bi bi-search"></i></span>
            <input type="text" id="input_buscar_ruta_movil" class="form-control border-0 py-2" placeholder="Buscar cliente, folio, colonia o señas..." oninput="filtrarTarjetasMovil()">
            <button type="button" id="btn_clear_search" class="btn bg-white border-0 text-muted d-none" onclick="limpiarBuscadorMovil()">
                <i class="bi bi-x-circle-fill"></i>
            </button>
        </div>
    </div>

    <!-- BOTONES DE GPS Y RUTA -->
    <div class="d-flex gap-2 mb-3">
        <button type="button" class="btn btn-outline-primary btn-sm rounded-3 fw-bold flex-grow-1" id="btn_ordenar_cerca" onclick="ordenarRutaPorCercania()">
            <i class="bi bi-crosshair me-1"></i> Ordenar del más cercano
        </button>
        <button type="button" class="btn btn-dark btn-sm rounded-3 fw-bold d-none" id="btn_abrir_ruta_maps" onclick="abrirRutaMultipuntoMaps()">
            <i class="bi bi-map me-1"></i> Ruta Maps
        </button>
    </div>

    <!-- PESTAÑAS / NAVEGACIÓN -->
    <ul class="nav nav-pills nav-fill bg-white p-1 rounded-4 shadow-sm mb-3 border" id="pills-tab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active rounded-3 fw-bold py-2 px-2 small" id="tab-hoy-tab" data-bs-toggle="pill" data-bs-target="#tab-hoy" type="button" role="tab">
                <i class="bi bi-calendar-check me-1"></i> Hoy (<span id="cnt_hoy">0</span>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-3 fw-bold py-2 px-2 small text-danger" id="tab-atrasados-tab" data-bs-toggle="pill" data-bs-target="#tab-atrasados" type="button" role="tab">
                <i class="bi bi-exclamation-circle me-1"></i> Atrasados (<span id="cnt_atrasados">0</span>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-3 fw-bold py-2 px-2 small text-success" id="tab-cubiertos-tab" data-bs-toggle="pill" data-bs-target="#tab-cubiertos" type="button" role="tab">
                <i class="bi bi-check-circle me-1"></i> Visitados (<span id="cnt_cubiertos">0</span>)
            </button>
        </li>
    </ul>

    <!-- CONTENIDO DE LAS PESTAÑAS -->
    <div class="tab-content" id="pills-tabContent">
        <div class="tab-pane fade show active" id="tab-hoy" role="tabpanel">
            <div class="row g-2" id="contenedor_hoy"></div>
        </div>
        <div class="tab-pane fade" id="tab-atrasados" role="tabpanel">
            <div class="row g-2" id="contenedor_atrasados"></div>
        </div>
        <div class="tab-pane fade" id="tab-cubiertos" role="tabpanel">
            <div class="row g-2" id="contenedor_cubiertos"></div>
        </div>
    </div>
</div>

<!-- MODAL MÓVIL PARA CAPTURAR EL ABONO -->
<div class="modal fade" id="modalCapturaCobro" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-dark">Registrar Visita / Pago</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded-3 mb-3 border">
                    <small class="text-muted fw-bold d-block">CLIENTE:</small>
                    <strong class="text-dark d-block" id="lbl_modal_cliente">---</strong>

                    <div id="contenedor_modal_referencias" class="mt-2 pt-2 border-top" style="display: none;">
                        <span class="badge text-dark border text-wrap text-start px-2 py-1" style="background-color: #F7F3E8; border-color: #8E5B32 !important;">
                            <i class="bi bi-signpost-split-fill me-1" style="color: #8E5B32;"></i>
                            <strong>Señas:</strong> <span id="lbl_modal_referencias"></span>
                        </span>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold text-muted small">¿Qué pasó en la visita?</label>
                    <select id="modal_select_status" class="form-select form-select-lg border-2" onchange="toggleMontoInput(this.value)">
                        @if(auth()->user()->tienePermiso('cobranza.register'))
                            <option value="Cobrado">🟢 Sí abonó (Cobrado)</option>
                        @endif
                        <option value="No_Encontrado">🟠 No estaba en casa</option>
                        <option value="Promesa_Pago">🔵 Prometió pagar otro día</option>
                    </select>
                </div>

                @if(auth()->user()->tienePermiso('cobranza.register'))
                    <div class="mb-3" id="div_monto_input">
                        <label class="form-label fw-bold text-muted small">¿Cuánto entregó? ($):</label>
                        <input type="number" inputmode="decimal" step="0.01" id="modal_input_monto" class="form-control form-control-lg border-2 text-success fw-bold fs-4" placeholder="0.00">
                    </div>
                @endif

                <div class="mb-0">
                    <label class="form-label fw-bold text-muted small">Nota rápida (opcional):</label>
                    <textarea id="modal_input_obs" class="form-control border-2" rows="2" placeholder="Ej. Pasa el viernes por la tarde..."></textarea>
                </div>
            </div>

            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light rounded-3 fw-bold" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success rounded-3 px-4 fw-bold shadow-sm py-2" id="btn_guardar_cobro" onclick="guardarCobroInstantaneo()">
                    <i class="bi bi-check-circle me-1"></i> Guardar
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register("{{ asset('sw-cobrador.js') }}", {
                scope: '/sistema/public/'
            })
            .catch(err => console.warn('SW no registrado:', err));
        });
    }

    let db;
    let ventaActiva = null;
    let clienteActivo = null;
    let sincronizandoAhora = false;
    let paradasOrdenadasMaps = [];

    const puedeCobrar = @json(auth()->user()->tienePermiso('cobranza.register'));
    const cuentasHoySrv = @json($cuentasHoy ?? []);
    const cuentasAtrasadasSrv = @json($cuentasAtrasadas ?? []);

    const cuentasServidor = [
        ...cuentasHoySrv.map(c => ({ ...c, _grupo: 'hoy' })),
        ...cuentasAtrasadasSrv.map(c => ({ ...c, _grupo: 'atrasados' }))
    ];

    window.addEventListener('online', () => {
        actualizarIndicadorRed();
        sincronizarAbonos(true);
    });
    window.addEventListener('offline', actualizarIndicadorRed);

    function actualizarIndicadorRed() {
        const txtConn = document.getElementById('txt_conexion');
        const dotConn = document.getElementById('dot_conexion');

        if (navigator.onLine) {
            txtConn.innerText = 'En línea (Envío automático activo)';
            txtConn.className = 'd-block lh-1 text-dark';
            dotConn.className = 'spinner-grow spinner-grow-sm text-success me-2';
        } else {
            txtConn.innerText = 'Sin señal (Guardando en el teléfono)';
            txtConn.className = 'd-block lh-1 text-warning fw-bold';
            dotConn.className = 'spinner-grow spinner-grow-sm text-warning me-2';
        }
    }

    const request = indexedDB.open("MueblesHernandezCobrosDB", 6);

    request.onupgradeneeded = function(e) {
        db = e.target.result;
        if (!db.objectStoreNames.contains("cobros_pendientes")) {
            db.createObjectStore("cobros_pendientes", { keyPath: "venta_id" });
        }
        if (!db.objectStoreNames.contains("ruta_cache")) {
            db.createObjectStore("ruta_cache", { keyPath: "id" });
        }
    };

    request.onsuccess = function(e) {
        db = e.target.result;
        actualizarIndicadorRed();
        inicializarModuloRuta();
        actualizarConteoPendientesOffline();
        if (navigator.onLine) {
            sincronizarAbonos(true);
        }
    };

    function inicializarModuloRuta() {
        const txRead = db.transaction(["ruta_cache"], "readonly");
        const reqRead = txRead.objectStore("ruta_cache").get("cuentas_ruta");

        reqRead.onsuccess = function() {
            const cachePrevio = (reqRead.result && Array.isArray(reqRead.result.datos)) ? reqRead.result.datos : [];

            if (navigator.onLine && Array.isArray(cuentasServidor)) {
                const mapVisitados = {};
                cachePrevio.forEach(item => {
                    if (item._visitado) {
                        mapVisitados[item.venta_id] = {
                            _visitado: true,
                            _status_local: item._status_local,
                            _monto_local: item._monto_local || 0
                        };
                    }
                });

                const fusionados = cuentasServidor.map(c => {
                    if (mapVisitados[c.venta_id]) {
                        return { ...c, ...mapVisitados[c.venta_id] };
                    }
                    return c;
                });

                const txWrite = db.transaction(["ruta_cache"], "readwrite");
                txWrite.objectStore("ruta_cache").put({ id: "cuentas_ruta", datos: fusionados });
                txWrite.oncomplete = () => renderizarListaClientes(fusionados);
            } else if (cachePrevio.length > 0) {
                renderizarListaClientes(cachePrevio);
            } else {
                document.getElementById('contenedor_hoy').innerHTML = `
                    <div class="col-12 text-center py-4 text-muted">
                        <i class="bi bi-wifi-off fs-1 d-block mb-2 text-secondary"></i>
                        Sin ruta descargada. Conéctate a Wi-Fi o datos una vez para descargar tus clientes del día.
                    </div>`;
            }
        };
    }

    function renderizarListaClientes(listaCuentas) {
        const contenedorHoy = document.getElementById('contenedor_hoy');
        const contenedorAtrasados = document.getElementById('contenedor_atrasados');
        const contenedorCubiertos = document.getElementById('contenedor_cubiertos');

        contenedorHoy.innerHTML = '';
        contenedorAtrasados.innerHTML = '';
        contenedorCubiertos.innerHTML = '';

        document.getElementById('lbl_total_clientes').innerText = `${listaCuentas.length} Clientes`;

        const tx = db.transaction(["cobros_pendientes"], "readonly");
        const getAllReq = tx.objectStore("cobros_pendientes").getAll();

        getAllReq.onsuccess = function() {
            const cobrosLocales = {};
            getAllReq.result.forEach(item => {
                cobrosLocales[item.venta_id] = item;
            });

            let countHoy = 0;
            let countAtrasados = 0;
            let countCubiertos = 0;
            let totalCobradoHoy = 0;
            let totalPendienteHoy = 0;
            let siguienteMarcado = false;

            listaCuentas.forEach(cta => {
                const local = cobrosLocales[cta.venta_id];
                const estaCubierto = Boolean(local || cta._visitado);
                const esAtrasado = (cta._grupo === 'atrasados');
                const diasAtraso = parseInt(cta.dias_atraso || 0);
                const ordenNum = parseInt(cta.orden_cobro || 0);
                const badgeOrden = ordenNum > 0
                    ? `<span class="badge bg-primary rounded-pill me-1">#${ordenNum}</span>`
                    : '';

                const esSiguiente = !estaCubierto && !esAtrasado && !siguienteMarcado;
                if (esSiguiente) siguienteMarcado = true;

                const claseBordeCard = esSiguiente
                    ? 'border border-2 border-primary shadow'
                    : 'border-0 shadow-sm';

                const badgeSiguiente = esSiguiente
                    ? `<span class="badge bg-success bg-opacity-10 text-success border border-success rounded-pill ms-1">SIGUIENTE</span>`
        : '';

                if (local && local.status === 'Cobrado') {
                    totalCobradoHoy += parseFloat(local.monto || 0);
                } else if (cta._visitado && cta._status_local === 'Cobrado') {
                    totalCobradoHoy += parseFloat(cta._monto_local || 0);
                } else if (!estaCubierto && !esAtrasado) {
                    totalPendienteHoy += parseFloat(cta.pago_cuota || 0);
                }

                let statusMostrar = 'Toca Hoy';
                let badgeClass = 'bg-primary bg-opacity-10 text-primary border-primary';

                if (local) {
                    statusMostrar = `${local.status === 'Cobrado' ? 'Cobrado $' + parseFloat(local.monto).toFixed(2) : local.status} (En teléfono)`;
                    badgeClass = 'bg-warning text-dark border-warning';
                } else if (cta._visitado) {
                    statusMostrar = cta._status_local === 'Cobrado'
                        ? `Cobrado $${parseFloat(cta._monto_local || 0).toFixed(2)} ✓`
                        : (cta._status_local || 'Visitado ✓');
                    badgeClass = 'bg-success text-white';
                } else if (esAtrasado) {
                    statusMostrar = `Atrasado ${diasAtraso} ${diasAtraso === 1 ? 'día' : 'días'}`;
                    badgeClass = 'bg-danger bg-opacity-10 text-danger border-danger';
                }

                const folio = cta.venta_id_legacy || cta.folio || 'S/F';
                const referenciasStr = (cta.cliente_referencias || cta.referencias || '').trim();
                const nombreSeguro = (cta.cliente_nombre || 'Cliente').replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/\r?\n/g, ' ');
                const referenciasSeguras = referenciasStr.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/\r?\n/g, ' ');
                const searchData = `${cta.cliente_nombre || ''} ${folio} ${cta.colonia || ''} ${cta.calle || ''} ${referenciasStr}`.toLowerCase();

                // Extraer coordenadas (latitud/longitud o string ubicacion "lat,lng")
                let latC = parseFloat(cta.latitud);
                let lngC = parseFloat(cta.longitud);
                if ((isNaN(latC) || isNaN(lngC)) && cta.ubicacion && cta.ubicacion.includes(',')) {
                    const partes = cta.ubicacion.split(',');
                    latC = parseFloat(partes[0]);
                    lngC = parseFloat(partes[1]);
                }
                const tieneGps = !isNaN(latC) && !isNaN(lngC);
                const coordsStr = tieneGps ? `${latC},${lngC}` : '';

                // Distancia si ya se ordenó por GPS
                const distTexto = (typeof cta._distancia_km === 'number' && cta._distancia_km < 9999)
                    ? (cta._distancia_km < 1 ? `${Math.round(cta._distancia_km * 1000)} m` : `${cta._distancia_km.toFixed(1)} km`)
                    : '';

                // Teléfono limpio para WhatsApp
                let telLimpio = (cta.telefono || '').replace(/\D/g, '');
                if (telLimpio.length === 10) telLimpio = '52' + telLimpio;
                const msgCamino = encodeURIComponent(`Hola ${cta.cliente_nombre || 'cliente'}, te aviso que ya voy en camino de Muebles Hernández para tu visita de cobranza.`);

                const htmlCard = `
                    <div class="col-12 tarjeta-ruta-movil" id="card_venta_${cta.venta_id}" data-search="${searchData}">
                        <div class="card ${claseBordeCard} rounded-4 p-3 bg-white">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    ${badgeOrden}<span class="badge bg-light text-dark border mb-1">Vta #${folio}</span>${badgeSiguiente}
                                    <h6 class="fw-bold text-dark m-0">${cta.cliente_nombre || 'Cliente No Registrado'}</h6>
                                </div>
                                <span class="badge ${badgeClass} border rounded-pill px-3 py-1">
                                    ${statusMostrar}
                                </span>
                            </div>

                            <div class="small text-muted mb-2">
                                <i class="bi bi-geo-alt-fill text-danger me-1"></i> ${cta.calle || ''}${cta.colonia ? ', Col. ' + cta.colonia : ''}
                            </div>

                            ${referenciasStr ? `
                                <div class="mb-2">
                                    <span class="badge text-dark border text-wrap text-start px-2 py-1" style="background-color: #F7F3E8; border-color: #8E5B32 !important;">
                                        <i class="bi bi-signpost-split-fill me-1" style="color: #8E5B32;"></i>
                                        <strong>Señas:</strong> ${referenciasStr}
                                    </span>
                                </div>
                            ` : ''}

                            ${cta.nota_cobranza ? `<div class="alert alert-warning py-1 px-2 small mb-2 rounded-3"><i class="bi bi-chat-left-text me-1"></i>${cta.nota_cobranza}</div>` : ''}

                            <div class="p-2 bg-light rounded-3 d-flex justify-content-between align-items-center mb-2">
                                <div>
                                    <small class="text-muted d-block fw-bold" style="font-size: 0.75rem;">SALDO PENDIENTE</small>
                                    <strong class="text-danger fs-6">$${parseFloat(cta.saldo_restante || 0).toFixed(2)}</strong>
                                </div>
                                <div class="text-end">
                                    <small class="text-muted d-block fw-bold" style="font-size: 0.75rem;">CUOTA</small>
                                    <strong class="text-primary fs-6">$${parseFloat(cta.pago_cuota || 0).toFixed(2)}</strong>
                                </div>
                            </div>

                            ${(tieneGps || telLimpio.length >= 12) ? `
                                <div class="d-flex gap-2 mb-2">
                                    ${tieneGps ? `
                                        <a href="https://www.google.com/maps/dir/?api=1&destination=${coordsStr}&travelmode=driving"
                                           target="_blank"
                                           class="btn btn-sm btn-outline-primary rounded-3 fw-bold flex-grow-1">
                                            <i class="bi bi-geo-alt-fill me-1"></i> Ir en Maps ${distTexto ? `(${distTexto})` : ''}
                                        </a>
                                    ` : ''}
                                    ${telLimpio.length >= 12 ? `
                                        <a href="https://api.whatsapp.com/send?phone=${telLimpio}&text=${msgCamino}"
                                           target="_blank"
                                           class="btn btn-sm btn-outline-success rounded-3 fw-bold flex-grow-1">
                                            <i class="bi bi-whatsapp me-1"></i> En camino
                                        </a>
                                    ` : ''}
                                </div>
                            ` : ''}

                            <div class="d-flex gap-2">
                                <button type="button" class="btn ${estaCubierto ? 'btn-outline-secondary' : 'btn-success'} flex-grow-1 rounded-3 fw-bold py-2 shadow-sm"
                                    onclick="abrirModalRegistrarCobro('${cta.venta_id}', '${cta.cliente_id || ''}', '${nombreSeguro}', '${cta.saldo_restante}', '${cta.pago_cuota}', '${referenciasSeguras}')">
                                    <i class="bi bi-cash-coin me-1"></i> ${estaCubierto ? 'Corregir Registro' : (puedeCobrar ? 'Registrar Cobro / Visita' : 'Registrar Visita')}
                                </button>
                                ${local ? `
                                    <button type="button" class="btn btn-outline-danger rounded-3 px-3" title="Cancelar registro antes de enviar" onclick="eliminarCobroLocal('${cta.venta_id}')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                ` : ''}
                            </div>
                        </div>
                    </div>
                `;

                if (estaCubierto) {
                    contenedorCubiertos.innerHTML += htmlCard;
                    countCubiertos++;
                } else if (esAtrasado) {
                    contenedorAtrasados.innerHTML += htmlCard;
                    countAtrasados++;
                } else {
                    contenedorHoy.innerHTML += htmlCard;
                    countHoy++;
                }
            });

            document.getElementById('cnt_hoy').innerText = countHoy;
            document.getElementById('cnt_atrasados').innerText = countAtrasados;
            document.getElementById('cnt_cubiertos').innerText = countCubiertos;
            document.getElementById('lbl_total_cobrado_hoy').innerText = `$${totalCobradoHoy.toFixed(2)}`;
            document.getElementById('lbl_total_pendiente_hoy').innerText = `$${totalPendienteHoy.toFixed(2)}`;

            if (countHoy === 0) {
                contenedorHoy.innerHTML = `<div class="col-12 text-center py-4 text-success fw-bold"><i class="bi bi-check-circle-fill fs-2 d-block mb-2"></i>¡Listo! Ya cubriste todos los cobros de hoy.</div>`;
            }
            if (countAtrasados === 0) {
                contenedorAtrasados.innerHTML = `<div class="col-12 text-center py-4 text-muted">No tienes cuentas atrasadas pendientes.</div>`;
            }
            if (countCubiertos === 0) {
                contenedorCubiertos.innerHTML = `<div class="col-12 text-center py-4 text-muted">Aún no has registrado visitas hoy.</div>`;
            }

            filtrarTarjetasMovil();
        };
    }

    function calcularDistanciaKm(lat1, lon1, lat2, lon2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLon / 2) * Math.sin(dLon / 2);
        return R * (2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
    }

    function ordenarRutaPorCercania() {
        if (!navigator.geolocation) {
            alert('Tu dispositivo no soporta GPS.');
            return;
        }

        const btn = document.getElementById('btn_ordenar_cerca');
        if (btn) btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Ubicando...';

        navigator.geolocation.getCurrentPosition(pos => {
            const miLat = pos.coords.latitude;
            const miLng = pos.coords.longitude;

            const tx = db.transaction(["ruta_cache"], "readwrite");
            const store = tx.objectStore("ruta_cache");
            const req = store.get("cuentas_ruta");

            req.onsuccess = function() {
                if (!req.result || !Array.isArray(req.result.datos)) return;

                let lista = req.result.datos.map(cta => {
                    let latC = parseFloat(cta.latitud);
                    let lngC = parseFloat(cta.longitud);
                    if ((isNaN(latC) || isNaN(lngC)) && cta.ubicacion && cta.ubicacion.includes(',')) {
                        const p = cta.ubicacion.split(',');
                        latC = parseFloat(p[0]);
                        lngC = parseFloat(p[1]);
                    }
                    const dist = (!isNaN(latC) && !isNaN(lngC))
                        ? calcularDistanciaKm(miLat, miLng, latC, lngC)
                        : 99999;
                    return { ...cta, _distancia_km: dist, _lat_calc: latC, _lng_calc: lngC };
                });

                lista.sort((a, b) => a._distancia_km - b._distancia_km);

                paradasOrdenadasMaps = lista
                    .filter(c => !c._visitado && c._distancia_km < 99999)
                    .slice(0, 10)
                    .map(c => `${c._lat_calc},${c._lng_calc}`);

                const btnMaps = document.getElementById('btn_abrir_ruta_maps');
                if (btnMaps) {
                    btnMaps.classList.toggle('d-none', paradasOrdenadasMaps.length < 2);
                }

                store.put({ id: "cuentas_ruta", datos: lista });
                renderizarListaClientes(lista);

                if (btn) btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> Ordenado por cercanía';
            };
        }, () => {
            if (btn) btn.innerHTML = '<i class="bi bi-crosshair me-1"></i> Ordenar del más cercano';
            alert('No se pudo obtener tu ubicación. Activa el GPS y permite el acceso.');
        }, { enableHighAccuracy: true, timeout: 10000 });
    }

    function abrirRutaMultipuntoMaps() {
        if (paradasOrdenadasMaps.length < 2) return;
        const destino = paradasOrdenadasMaps[paradasOrdenadasMaps.length - 1];
        const waypoints = paradasOrdenadasMaps.slice(0, -1).join('|');
        const url = `https://www.google.com/maps/dir/?api=1&destination=${destino}&waypoints=${encodeURIComponent(waypoints)}&travelmode=driving`;
        window.open(url, '_blank');
    }

    function filtrarTarjetasMovil() {
        const input = document.getElementById('input_buscar_ruta_movil');
        const btnClear = document.getElementById('btn_clear_search');
        const q = (input?.value || '').toLowerCase().trim();

        if (btnClear) btnClear.classList.toggle('d-none', q.length === 0);

        document.querySelectorAll('.tarjeta-ruta-movil').forEach(card => {
            const texto = card.getAttribute('data-search') || '';
            card.style.display = texto.includes(q) ? '' : 'none';
        });
    }

    function limpiarBuscadorMovil() {
        const input = document.getElementById('input_buscar_ruta_movil');
        if (input) {
            input.value = '';
            filtrarTarjetasMovil();
        }
    }

    function generarUUID() {
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
            const r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
            return v.toString(16);
        });
    }

    function guardarCobroInstantaneo() {
        const status = document.getElementById('modal_select_status').value;
        const inputMonto = document.getElementById('modal_input_monto');
        const monto = (status === 'Cobrado' && puedeCobrar && inputMonto) ? parseFloat(inputMonto.value || 0) : 0;
        const obs = document.getElementById('modal_input_obs').value;

        if (status === 'Cobrado' && monto <= 0) {
            alert('Por favor escribe un monto mayor a $0.00');
            return;
        }

        const ahora = new Date();
        const fechaFormateada = ahora.getFullYear() + '-' +
            String(ahora.getMonth() + 1).padStart(2, '0') + '-' +
            String(ahora.getDate()).padStart(2, '0') + ' ' +
            String(ahora.getHours()).padStart(2, '0') + ':' +
            String(ahora.getMinutes()).padStart(2, '0') + ':' +
            String(ahora.getSeconds()).padStart(2, '0');

        const ventaIdActual = ventaActiva;
        const registro = {
            venta_id: ventaIdActual,
            cliente_id: clienteActivo,
            offline_uuid: generarUUID(),
            monto: monto,
            status: status,
            observaciones: obs,
            fecha_local: fechaFormateada,
            coordenadas_gps: null
        };

        const tx = db.transaction(["cobros_pendientes", "ruta_cache"], "readwrite");
        tx.objectStore("cobros_pendientes").put(registro);

        const storeCache = tx.objectStore("ruta_cache");
        const reqCache = storeCache.get("cuentas_ruta");
        reqCache.onsuccess = function() {
            if (reqCache.result && reqCache.result.datos) {
                let listaActual = reqCache.result.datos;
                let cuenta = listaActual.find(c => c.venta_id === ventaIdActual);
                if (cuenta) {
                    cuenta._visitado = true;
                    cuenta._status_local = status;
                    cuenta._monto_local = monto;
                    storeCache.put({ id: "cuentas_ruta", datos: listaActual });
                }
            }
        };

        tx.oncomplete = function() {
            const modalEl = document.getElementById('modalCapturaCobro');
            const modalInst = bootstrap.Modal.getInstance(modalEl);
            if (modalInst) modalInst.hide();

            actualizarConteoPendientesOffline();

            const txRead = db.transaction(["ruta_cache"], "readonly");
            const reqRead = txRead.objectStore("ruta_cache").get("cuentas_ruta");
            reqRead.onsuccess = function() {
                if (reqRead.result && reqRead.result.datos) {
                    renderizarListaClientes(reqRead.result.datos);
                }
            };

            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    function(pos) {
                        const coords = pos.coords.latitude + ',' + pos.coords.longitude;
                        const txGps = db.transaction(["cobros_pendientes"], "readwrite");
                        const st = txGps.objectStore("cobros_pendientes");
                        const getReg = st.get(ventaIdActual);
                        getReg.onsuccess = function() {
                            if (getReg.result) {
                                getReg.result.coordenadas_gps = coords;
                                st.put(getReg.result);
                            }
                            if (navigator.onLine) sincronizarAbonos(true);
                        };
                    },
                    function() {
                        if (navigator.onLine) sincronizarAbonos(true);
                    },
                    { enableHighAccuracy: false, timeout: 2500, maximumAge: 60000 }
                );
            } else if (navigator.onLine) {
                sincronizarAbonos(true);
            }
        };
    }

    function eliminarCobroLocal(ventaId) {
        if (!confirm('¿Deseas cancelar este registro antes de enviarlo al servidor?')) return;

        const tx = db.transaction(["cobros_pendientes", "ruta_cache"], "readwrite");
        tx.objectStore("cobros_pendientes").delete(ventaId);

        const storeCache = tx.objectStore("ruta_cache");
        const reqCache = storeCache.get("cuentas_ruta");
        reqCache.onsuccess = function() {
            if (reqCache.result && reqCache.result.datos) {
                let listaActual = reqCache.result.datos;
                let cuenta = listaActual.find(c => c.venta_id === ventaId);
                if (cuenta) {
                    delete cuenta._visitado;
                    delete cuenta._status_local;
                    delete cuenta._monto_local;
                    storeCache.put({ id: "cuentas_ruta", datos: listaActual });
                }
            }
        };

        tx.oncomplete = function() {
            actualizarConteoPendientesOffline();
            const txRead = db.transaction(["ruta_cache"], "readonly");
            const reqRead = txRead.objectStore("ruta_cache").get("cuentas_ruta");
            reqRead.onsuccess = function() {
                if (reqRead.result && reqRead.result.datos) {
                    renderizarListaClientes(reqRead.result.datos);
                }
            };
        };
    }

    function abrirModalRegistrarCobro(ventaId, clienteId, nombreCliente, saldoRestante, montoSugerido, referencias = '') {
        ventaActiva = ventaId;
        clienteActivo = clienteId;

        document.getElementById('lbl_modal_cliente').innerText = nombreCliente;

        const contRef = document.getElementById('contenedor_modal_referencias');
        const lblRef  = document.getElementById('lbl_modal_referencias');
        if (contRef && lblRef) {
            if (referencias && referencias.trim() !== '') {
                lblRef.innerText = referencias;
                contRef.style.display = 'block';
            } else {
                lblRef.innerText = '';
                contRef.style.display = 'none';
            }
        }

        const selectStatus = document.getElementById('modal_select_status');
        selectStatus.value = puedeCobrar ? 'Cobrado' : 'No_Encontrado';

        const inputMonto = document.getElementById('modal_input_monto');
        if (inputMonto) inputMonto.value = montoSugerido || '0.00';
        document.getElementById('modal_input_obs').value = '';

        toggleMontoInput(selectStatus.value);

        const modalElement = document.getElementById('modalCapturaCobro');
        const modalInstance = bootstrap.Modal.getOrCreateInstance(modalElement);
        modalInstance.show();
    }

    function toggleMontoInput(status) {
        const divMonto = document.getElementById('div_monto_input');
        if (!divMonto) return;
        if (status === 'Cobrado') {
            divMonto.style.display = 'block';
        } else {
            divMonto.style.display = 'none';
            const inputMonto = document.getElementById('modal_input_monto');
            if (inputMonto) inputMonto.value = '0.00';
        }
    }

    function actualizarConteoPendientesOffline() {
        if (!db) return;
        const transaction = db.transaction(["cobros_pendientes"], "readonly");
        const countRequest = transaction.objectStore("cobros_pendientes").count();
        countRequest.onsuccess = function() {
            const total = countRequest.result || 0;
            const txtPendientes = document.getElementById('txt_pendientes_sync');
            const btnSync = document.getElementById('btn_sync_manual');

            if (txtPendientes) {
                if (total === 0) {
                    txtPendientes.innerText = '✓ Todo enviado al sistema';
                    txtPendientes.className = 'text-success fw-semibold';
                } else {
                    txtPendientes.innerText = `⏳ ${total} ${total === 1 ? 'registro guardado' : 'registros guardados'} en este teléfono`;
                    txtPendientes.className = 'text-warning text-dark fw-bold';
                }
            }
            if (btnSync) {
                btnSync.classList.toggle('btn-warning', total > 0);
                btnSync.classList.toggle('btn-outline-primary', total === 0);
            }
        };
    }

    function sincronizarAbonos(silencioso = true) {
        if (!navigator.onLine || !db || sincronizandoAhora) {
            if (!navigator.onLine && !silencioso && typeof Swal !== 'undefined') {
                Swal.fire('Sin señal', 'No te preocupes, tus cobros están seguros en el teléfono y se enviarán solos cuando tengas internet.', 'info');
            }
            return;
        }

        const tx = db.transaction(["cobros_pendientes"], "readonly");
        const getAllReq = tx.objectStore("cobros_pendientes").getAll();

        getAllReq.onsuccess = function() {
            const abonosPendientes = getAllReq.result;

            if (!abonosPendientes || abonosPendientes.length === 0) {
                if (!silencioso && typeof Swal !== 'undefined') {
                    Swal.fire('Al día', 'Todos tus cobros ya están enviados en el sistema.', 'success');
                }
                return;
            }

            sincronizandoAhora = true;
            const txtPendientes = document.getElementById('txt_pendientes_sync');
            if (txtPendientes) txtPendientes.innerText = 'Enviando cobros al servidor...';

            fetch(`{{ route('cobrador.sincronizar') }}`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(abonosPendientes)
            })
            .then(async response => {
                const isJson = response.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await response.json() : null;
                if (!response.ok) {
                    throw new Error((data && data.message) || response.statusText);
                }
                return data;
            })
            .then(data => {
                sincronizandoAhora = false;
                if (data && (data.status === 'success' || data.success)) {
                    const transaction = db.transaction(["cobros_pendientes"], "readwrite");
                    transaction.objectStore("cobros_pendientes").clear();

                    transaction.oncomplete = function() {
                        actualizarConteoPendientesOffline();
                        const txRead = db.transaction(["ruta_cache"], "readonly");
                        const reqRead = txRead.objectStore("ruta_cache").get("cuentas_ruta");
                        reqRead.onsuccess = function() {
                            if (reqRead.result && reqRead.result.datos) {
                                renderizarListaClientes(reqRead.result.datos);
                            }
                        };
                        if (!silencioso && typeof Swal !== 'undefined') {
                            Swal.fire('¡Enviado!', 'Todos los cobros se registraron en el sistema.', 'success');
                        }
                    };
                }
            })
            .catch(err => {
                sincronizandoAhora = false;
                actualizarConteoPendientesOffline();
                if (!silencioso && typeof Swal !== 'undefined') {
                    Swal.fire('Error al enviar', err.message || 'Se volverá a intentar automáticamente.', 'error');
                }
            });
        };
    }
</script>
@endsection