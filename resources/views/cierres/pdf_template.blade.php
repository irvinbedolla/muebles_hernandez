<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Cierre de Caja</title>
    <style>
        @page { margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #000; margin: 0; background: #f3f4f6; }
        .page-container { max-width: 900px; margin: 0 auto; background: #fff; padding: 16px; min-height: 100vh; }

        /* Barra de acciones móvil/web (oculta al imprimir/PDF) */
        .mobile-toolbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: #1f2937;
            color: #fff;
            padding: 10px 14px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }
        .btn-tool {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 12.5px;
            font-weight: bold;
            text-decoration: none;
            border: none;
            cursor: pointer;
            color: #fff;
        }
        .btn-back { background: #4b5563; }
        .btn-wa   { background: #16a34a; }
        .btn-pdf  { background: #2563eb; }

        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .fw-bold { font-weight: bold; }
        .header-title { font-size: 18px; font-weight: bold; margin-bottom: 2px; }
        .header-sub { font-size: 10px; margin-bottom: 10px; color: #444; }
        .divider { border-bottom: 1.5px solid #000; margin: 8px 0; }
        
        .table-scroll { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #999; padding: 5px 6px; font-size: 10px; }
        th { background-color: #f0f0f0; text-transform: uppercase; white-space: nowrap; }
        
        .box-total { border: 1.5px solid #000; background-color: #f0f0f0; padding: 10px; font-size: 13px; font-weight: bold; text-align: center; margin-top: 12px; }
        .signatures { margin-top: 40px; }
        .signatures td { border: none; text-align: center; }

        /* Tarjetas resumen rápidas en celular */
        .resumen-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px;
            margin-top: 12px;
        }
        .resumen-item {
            border: 1px solid #ccc;
            background: #fafafa;
            padding: 8px;
            border-radius: 6px;
        }
        .resumen-item small { display: block; font-size: 9px; color: #555; text-transform: uppercase; }
        .resumen-item strong { font-size: 12px; color: #000; }

        @media (min-width: 640px) {
            .resumen-grid { grid-template-columns: repeat(3, 1fr); }
        }

        @media print {
            body { background: #fff; margin: 0; }
            .page-container { padding: 0; max-width: 100%; }
            .no-print { display: none !important; }
            .table-scroll { overflow: visible; }
        }
    </style>
</head>
<body>

    @php
        $textoWhatsApp = "*MUEBLES HERNÁNDEZ - CIERRE DE CAJA*\n"
            . "Periodo: {$fecha1} al {$fecha2}\n"
            . "Generado por: {$nombreVendedor}\n"
            . "------------------------\n"
            . "Enganches ({$cantEnganches}): $" . number_format($totalEnganches, 2) . "\n"
            . "Abonos ({$cantAbonos}): $" . number_format($totalAbonos, 2) . "\n"
            . "Efectivo: $" . number_format($totalEfectivo, 2) . "\n"
            . "Tarjetas/Bancos: $" . number_format($totalTarjeta, 2) . "\n"
            . "Pendientes periodo: " . number_format($totalPendientes) . "\n"
            . "------------------------\n"
            . "*TOTAL RECAUDADO: $" . number_format($totalGeneral, 2) . "*";
    @endphp

    <!-- BARRA DE ACCIONES PARA MÓVIL -->
    <div class="mobile-toolbar no-print">
        <a href="{{ route('cierres.index') }}" class="btn-tool btn-back">← Volver</a>
        <div style="display: flex; gap: 6px;">
            <a href="https://wa.me/?text={{ urlencode($textoWhatsApp) }}" target="_blank" class="btn-tool btn-wa">
                WhatsApp
            </a>
            <button type="button" onclick="window.print()" class="btn-tool btn-pdf">
                Guardar PDF
            </button>
        </div>
    </div>

    <div class="page-container">
        <div class="text-center">
            <div class="header-title">MUEBLES Hernandez</div>
            <div class="header-sub">Calle Revolución #104 | Col. Heberto Castillo | Cd. Altamirano Gro.</div>
        </div>

        <div class="divider"></div>

        <table style="border:none; margin-bottom: 8px; margin-top: 0;">
            <tr style="border:none;">
                <td style="border:none; padding: 2px 0;" class="fw-bold">REPORTE GENERAL DE INGRESOS POR PERIODO</td>
                <td style="border:none; padding: 2px 0;" class="text-end">Fecha: {{ date('d/m/Y') }} | {{ $horaActual }}</td>
            </tr>
            <tr style="border:none;">
                <td style="border:none; padding: 2px 0;">Generado por: <strong>{{ $nombreVendedor }}</strong></td>
                <td style="border:none; padding: 2px 0;" class="text-end">Periodo: <strong>{{ $fecha1 }} al {{ $fecha2 }}</strong></td>
            </tr>
        </table>

        <!-- TABLA DE DETALLES DE ABONOS -->
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>ID Vta</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Pago</th>
                        <th>Método</th>
                        <th class="text-end">Abono</th>
                        <th class="text-end">S. Ant.</th>
                        <th class="text-end">S. Rest.</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($abonos as $ab)
                        <tr>
                            <td class="text-center fw-bold">{{ $ab->venta_numero ?? 'S/F' }}</td>
                            <td class="text-center">{{ \Carbon\Carbon::parse($ab->a_fecha)->format('d/m/Y') }}</td>
                            <td>{{ Str::limit($ab->cliente_nombre ?? 'N/A', 28) }}</td>
                            <td class="text-center">#{{ $ab->a_npago }}</td>
                            <td class="text-center">{{ $ab->metodo_imprimir }}</td>
                            <td class="text-end fw-bold">${{ number_format($ab->a_pago, 2) }}</td>
                            <td class="text-end">${{ number_format($ab->saldo_anterior, 2) }}</td>
                            <td class="text-end">${{ number_format($ab->saldo_restante, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center" style="padding: 14px;">No existen movimientos registrados en el periodo seleccionado.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="margin-top: 15px;">
            <div class="fw-bold" style="border-bottom: 1px solid #000; padding-bottom: 3px;">RESUMEN GENERAL DEL PERIODO FILTRADO</div>
            <div class="resumen-grid">
                <div class="resumen-item">
                    <small>Total en Efectivo</small>
                    <strong>${{ number_format($totalEfectivo, 2) }}</strong>
                </div>
                <div class="resumen-item">
                    <small>Tarjetas / Bancos</small>
                    <strong>${{ number_format($totalTarjeta, 2) }}</strong>
                </div>
                <div class="resumen-item">
                    <small>Ventas Pendientes</small>
                    <strong>{{ number_format($totalPendientes) }}</strong>
                </div>
                <div class="resumen-item">
                    <small>Enganches ({{ $cantEnganches }})</small>
                    <strong>${{ number_format($totalEnganches, 2) }}</strong>
                </div>
                <div class="resumen-item">
                    <small>Abonos ({{ $cantAbonos }})</small>
                    <strong>${{ number_format($totalAbonos, 2) }}</strong>
                </div>
            </div>
        </div>

        <div class="box-total">
            TOTAL BRUTO RECAUDADO EN CAJA: ${{ number_format($totalGeneral, 2) }}
        </div>

        <!-- FIRMAS DE CONTROL -->
        <table class="signatures">
            <tr>
                <td style="width: 50%;">
                    ___________________________<br>
                    Firma de Encargado de Caja
                </td>
                <td style="width: 50%;">
                    ___________________________<br>
                    Sello / Auditoría de Cierre
                </td>
            </tr>
        </table>
    </div>

</body>
</html>