@extends('layouts.app')

@section('title', 'Módulo de Cierres de Caja - Muebles Hernandez')

@section('content')

    @php
        $puedeVerTodos = auth()->user()->tienePermiso('cierres.all');
        $colClass = $puedeVerTodos ? 'col-12 col-md-4' : 'col-12 col-md-6';
    @endphp

    <div class="container-fluid px-2 px-md-0" style="max-width: 1200px;">

        <div class="mb-3 mb-md-4">
            <h4 class="fw-bold text-dark mb-1"><i class="bi bi-safe2 text-primary me-2"></i>Cierres de Caja</h4>
            <p class="text-muted small mb-0">Consulta el corte diario, por rango de fechas, por cobrador o el reporte ejecutivo.</p>
        </div>

        <!-- TARJETAS CON ALTURA UNIFORME -->
        <div class="row g-3 g-md-4 align-items-stretch mb-3 mb-md-4">
            
            <!-- 1. CIERRE DIARIO -->
            <div class="{{ $colClass }}">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3 p-md-4 text-center d-flex flex-column justify-content-between">
                        <div>
                            <div class="bg-primary bg-opacity-10 text-primary p-3 rounded-circle d-inline-block mb-2 mb-md-3">
                                <i class="bi bi-calendar-check fs-2"></i>
                            </div>
                            <h5 class="fw-bold text-dark mb-1 mb-md-2">Cierre Diario</h5>
                            <p class="text-muted small mb-3 mb-md-4">
                                {{ $puedeVerTodos ? 'Genera el corte de caja global del día de hoy en tiempo real.' : 'Genera tu corte de caja personal del día de hoy en tiempo real.' }}
                            </p>
                        </div>

                        <div>
                            <div class="p-2 p-md-3 mb-3 bg-light rounded-3 text-muted small border border-dashed">
                                <i class="bi bi-clock-history me-1"></i> Fecha del reporte: <strong>{{ date('d/m/Y') }}</strong>
                            </div>
                            <a href="{{ route('cierres.pdf', ['fecha1' => date('Y-m-d'), 'fecha2' => date('Y-m-d')]) }}" class="btn btn-primary rounded-3 w-100 py-2 fw-bold shadow-sm">
                                <i class="bi bi-file-earmark-text me-1"></i> Ver Cierre de Hoy
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. CIERRE POR FECHAS -->
            <div class="{{ $colClass }}">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3 p-md-4 text-center d-flex flex-column justify-content-between">
                        <div>
                            <div class="bg-warning bg-opacity-10 text-warning p-3 rounded-circle d-inline-block mb-2 mb-md-3">
                                <i class="bi bi-calendar-range fs-2"></i>
                            </div>
                            <h5 class="fw-bold text-dark mb-1 mb-md-2">Cierre por Fechas</h5>
                            <p class="text-muted small mb-2">
                                {{ $puedeVerTodos ? 'Filtra por un rango específico de fechas de cobro.' : 'Filtra tus cobros en un rango específico de fechas.' }}
                            </p>

                            <!-- Atajos rápidos para móvil -->
                            <div class="d-flex justify-content-center gap-1 mb-3">
                                <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 fw-semibold" onclick="setRangoCierre('fechas', 'ayer')">Ayer</button>
                                <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 fw-semibold" onclick="setRangoCierre('fechas', 'semana')">Semana</button>
                                <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 fw-semibold" onclick="setRangoCierre('fechas', 'mes')">Mes</button>
                            </div>
                        </div>

                        <div class="w-100" id="bloqueCierreFechas">
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small text-muted text-uppercase fw-bold d-block text-start mb-1">Desde</label>
                                    <input type="date" id="fechas_fecha1" class="form-control" value="{{ date('Y-m-d') }}" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-muted text-uppercase fw-bold d-block text-start mb-1">Hasta</label>
                                    <input type="date" id="fechas_fecha2" class="form-control" value="{{ date('Y-m-d') }}" required>
                                </div>
                            </div>
                            <button type="button" onclick="abrirReporteFechas()" class="btn btn-warning text-dark rounded-3 w-100 py-2 fw-bold shadow-sm">
                                <i class="bi bi-search me-1"></i> Ver Reporte
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. CIERRE POR USUARIO (SOLO CON PERMISO cierres.all) -->
            @if($puedeVerTodos)
                <div class="col-12 col-md-4">
                    <div class="card border-0 shadow-sm rounded-4 h-100">
                        <div class="card-body p-3 p-md-4 text-center d-flex flex-column justify-content-between">
                            <div>
                                <div class="bg-info bg-opacity-10 text-info p-3 rounded-circle d-inline-block mb-2 mb-md-3">
                                    <i class="bi bi-person-badge fs-2"></i>
                                </div>
                                <h5 class="fw-bold text-dark mb-1 mb-md-2">Cierre por Usuario</h5>
                                <p class="text-muted small mb-3">Filtrar cobros realizados por un cobrador específico.</p>
                            </div>

                            <div class="w-100" id="bloqueCierreUsuario">
                                <div class="mb-2">
                                    <select id="usuario_cobrador_id" class="form-select">
                                        <option value="" selected>Seleccione Cobrador...</option>
                                        @foreach($cobradores as $cob)
                                            <option value="{{ $cob->id }}">{{ $cob->username }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <input type="date" id="usuario_fecha1" class="form-control" value="{{ date('Y-m-d') }}">
                                    </div>
                                    <div class="col-6">
                                        <input type="date" id="usuario_fecha2" class="form-control" value="{{ date('Y-m-d') }}">
                                    </div>
                                </div>
                                <button type="button" onclick="abrirReporteUsuario()" class="btn btn-info text-white rounded-3 w-100 py-2 fw-bold shadow-sm">
                                    <i class="bi bi-person-check me-1"></i> Filtrar Usuario
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

        </div>

        <!-- 4. CIERRE EJECUTIVO -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-3 p-md-4">
                <div class="row align-items-center g-3 g-md-4">
                    <div class="col-lg-5 d-flex align-items-start gap-3">
                        <div class="bg-dark text-white p-3 rounded-4 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                            <i class="bi bi-bar-chart-line-fill fs-2"></i>
                        </div>
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <h5 class="fw-bold text-dark mb-0">Cierre Ejecutivo</h5>
                                <span class="badge bg-success bg-opacity-10 text-success border border-success rounded-pill">Detallado</span>
                            </div>
                            <p class="text-muted small mb-0">
                                Reporte gerencial con indicadores de efectividad, desglose por usuario (cobrado vs. pendiente), métodos de pago y arqueo consolidado.
                            </p>
                        </div>
                    </div>

                    <div class="col-lg-7">
                        <div class="d-flex flex-wrap gap-1 mb-2">
                            <small class="text-muted fw-bold me-1 align-self-center">Rápido:</small>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 fw-semibold" onclick="setRangoCierre('ejec', 'hoy')">Hoy</button>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 fw-semibold" onclick="setRangoCierre('ejec', 'ayer')">Ayer</button>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 fw-semibold" onclick="setRangoCierre('ejec', 'semana')">Semana</button>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 fw-semibold" onclick="setRangoCierre('ejec', 'mes')">Mes</button>
                        </div>

                        <div class="row g-2 align-items-end">
                            <div class="{{ $puedeVerTodos ? 'col-6 col-md-3' : 'col-6 col-md-4' }}">
                                <label class="form-label small text-muted text-uppercase fw-bold mb-1">Desde</label>
                                <input type="date" id="ejec_fecha1" class="form-control" value="{{ date('Y-m-d') }}">
                            </div>

                            <div class="{{ $puedeVerTodos ? 'col-6 col-md-3' : 'col-6 col-md-4' }}">
                                <label class="form-label small text-muted text-uppercase fw-bold mb-1">Hasta</label>
                                <input type="date" id="ejec_fecha2" class="form-control" value="{{ date('Y-m-d') }}">
                            </div>

                            @if($puedeVerTodos)
                                <div class="col-12 col-md-3">
                                    <label class="form-label small text-muted text-uppercase fw-bold mb-1">Usuario</label>
                                    <select id="ejec_cobrador_id" class="form-select">
                                        <option value="">Todos los usuarios</option>
                                        @foreach($cobradores as $cob)
                                            <option value="{{ $cob->id }}">{{ $cob->username }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif

                            <div class="{{ $puedeVerTodos ? 'col-12 col-md-3' : 'col-12 col-md-4' }}">
                                <button type="button" onclick="abrirReporteEjecutivo()" class="btn btn-dark rounded-3 w-100 py-2 fw-bold shadow-sm">
                                    <i class="bi bi-file-earmark-bar-graph me-1"></i> Ver Ejecutivo
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <script>
        function setRangoCierre(prefijo, rango) {
            const hoy = new Date();
            const pad = n => String(n).padStart(2, '0');
            const fmt = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

            let inicio = new Date(hoy);
            let fin = new Date(hoy);

            if (rango === 'ayer') {
                inicio.setDate(hoy.getDate() - 1);
                fin.setDate(hoy.getDate() - 1);
            } else if (rango === 'semana') {
                const dia = hoy.getDay() || 7;
                inicio.setDate(hoy.getDate() - dia + 1);
            } else if (rango === 'mes') {
                inicio = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
            }

            const el1 = document.getElementById(`${prefijo}_fecha1`);
            const el2 = document.getElementById(`${prefijo}_fecha2`);
            if (el1) el1.value = fmt(inicio);
            if (el2) el2.value = fmt(fin);
        }

        function abrirReporteFechas() {
            const f1 = document.getElementById('fechas_fecha1').value;
            const f2 = document.getElementById('fechas_fecha2').value;
            if (!f1 || !f2) {
                alert('Selecciona ambas fechas para generar el reporte.');
                return;
            }
            window.location.href = `{{ route('cierres.pdf') }}?fecha1=${encodeURIComponent(f1)}&fecha2=${encodeURIComponent(f2)}`;
        }

        function abrirReporteUsuario() {
            const cobradorId = document.getElementById('usuario_cobrador_id').value;
            const f1 = document.getElementById('usuario_fecha1').value;
            const f2 = document.getElementById('usuario_fecha2').value;
            if (!cobradorId) {
                alert('Por favor selecciona un cobrador de la lista.');
                document.getElementById('usuario_cobrador_id').focus();
                return;
            }
            window.location.href = `{{ route('cierres.pdf') }}?cobrador_id=${encodeURIComponent(cobradorId)}&fecha1=${encodeURIComponent(f1)}&fecha2=${encodeURIComponent(f2)}`;
        }

        function abrirReporteEjecutivo() {
            const f1 = document.getElementById('ejec_fecha1').value;
            const f2 = document.getElementById('ejec_fecha2').value;
            const selectCob = document.getElementById('ejec_cobrador_id');
            const cobradorId = selectCob ? selectCob.value : '';
            if (!f1 || !f2) {
                alert('Selecciona ambas fechas para generar el reporte ejecutivo.');
                return;
            }
            let url = `{{ route('cierres.ejecutivo') }}?fecha1=${encodeURIComponent(f1)}&fecha2=${encodeURIComponent(f2)}`;
            if (cobradorId) {
                url += `&cobrador_id=${encodeURIComponent(cobradorId)}`;
            }
            window.location.href = url;
        }
    </script>

@endsection