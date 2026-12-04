<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class VentaPdfController extends Controller
{
    /**
     * Helper interno para convertir UTF-8 a ISO-8859-1 de forma segura en FPDF
     */
    private function txt($texto): string
    {
        return iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', (string) ($texto ?? ''));
    }

    /**
     * Documento 1: Ticket Resumen de la Venta estilo Nota Impresa Mueblería "Hernández"
     * (58mm ancho x alto dinámico + tabla de precios de 1 a 12 meses)
     */
    public function ticket($id)
    {
        // 1. Obtener los datos generales de la Venta
        $venta = DB::table('ventas')
            ->where(function ($q) use ($id) {
                $q->where('id', $id)
                  ->orWhere('folio', $id);
                if (Schema::hasColumn('ventas', 'venta_id_legacy')) {
                    $q->orWhere('venta_id_legacy', $id);
                }
            })
            ->first();

        if (!$venta) {
            abort(404, "No se encontró la venta con el identificador: {$id}");
        }

        // 2. Cliente y Vendedor
        $cliente = DB::table('clientes')->where('id', $venta->cliente_id)->first();
        $vendedor = DB::table('users')
            ->where('id', $venta->vendedor_id)
            ->orWhere('user_id_legacy', $venta->vendedor_id)
            ->first();

        // 3. Detalles de los artículos (incluyendo pcompra y pcontado para calcular plazos)
        $detalles = DB::table('venta_detalles as vd')
            ->select(
                'vd.*',
                'a.nombre as nombre_catalogo',
                'a.marca as marca_catalogo',
                'a.modelo as modelo_catalogo',
                'a.pcompra as articulo_pcompra',
                'a.pcontado as articulo_pcontado'
            )
            ->leftJoin('articulos as a', 'vd.articulo_id', '=', 'a.id')
            ->where('vd.venta_id', $venta->id)
            ->get();

        // 4. Calcular precios totales por plazo (1 a 12 meses) usando articulo_precios + respaldo histórico
        $articuloIds = $detalles->pluck('articulo_id')->filter()->unique();
        $preciosPorArticulo = DB::table('articulo_precios')
            ->whereIn('articulo_id', $articuloIds)
            ->get()
            ->groupBy('articulo_id');

        $utilidadesRespaldo = [
            1 => 40, 2 => 35, 3 => 30, 4 => 25, 5 => 20, 6 => 15,
            7 => 10, 8 => 5,  9 => 0, 10 => 0, 11 => 0, 12 => 0,
        ];

        $esCreditoVenta = strtolower($venta->tipo_venta ?? '') === 'credito';
        $plazoVenta     = intval($venta->num_pagos ?? 1);
        $anticipoVenta  = floatval($venta->anticipo ?? 0);
        $mostrarTabla   = !isset($venta->mostrar_tabla_ticket) || intval($venta->mostrar_tabla_ticket) === 1;
        $plazoPromo     = intval($venta->plazo_promocion_meses ?? 0);

        $planesMensuales = [];
        for ($m = 1; $m <= 12; $m++) {
            $totalPlazo = 0;

            foreach ($detalles as $det) {
                $cant          = max(1, intval($det->cantidad));
                $descuentoUnit = floatval($det->descuento ?? 0);
                $preciosArt    = $preciosPorArticulo->get($det->articulo_id) ?? collect();
                $precioMesObj  = $preciosArt->firstWhere('meses', $m);

                if ($esCreditoVenta && $m === $plazoVenta) {
                    $precioUnitPlazo = floatval($det->precio_unitario ?? 0);
                } elseif ($precioMesObj) {
                    $precioUnitPlazo = floatval($precioMesObj->precio_total);
                } else {
                    $pBase = floatval($det->articulo_pcompra ?? $det->precio_unitario ?? 0);
                    $pct   = $utilidadesRespaldo[$m] ?? 0;
                    $precioUnitPlazo = $pBase + ($pBase * ($pct / 100));
                }

                $netoUnit    = max(0, $precioUnitPlazo - $descuentoUnit);
                $totalPlazo += ($netoUnit * $cant);
            }

            $restantePlazo = max(0, $totalPlazo - $anticipoVenta);

            $planesMensuales[$m] = [
                'meses'     => $m,
                'total'     => $totalPlazo,
                'restante'  => $restantePlazo,
                'mensual'   => $restantePlazo / $m,
            ];
        }

        // Calcular altura dinámica del ticket para rollo térmico de 58mm
        $filasTabla   = $mostrarTabla ? 12 : 0;
        $altoPromo    = ($plazoPromo > 0) ? 10 : 0;
        $altoDinamico = max(165, 142 + ($detalles->count() * 11) + ($filasTabla * 3.8) + $altoPromo);
        $anchoTicket  = 58;
        $margen       = 3;
        $anchoUtil    = $anchoTicket - ($margen * 2); // 52mm útiles

        $pdf = new \FPDF('P', 'mm', [$anchoTicket, $altoDinamico]);
        $pdf->SetMargins($margen, 4, $margen);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(30, 30, 30);
        $pdf->SetLineWidth(0.25);

        // ENCABEZADO
        $logoPath = public_path('images/logo_Hernandez.png');
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 21, 3.5, 16, 9);
            $pdf->SetY(13.5);
        }

        $pdf->SetFont('Arial', 'B', 7.5);
        $pdf->Cell($anchoUtil, 3.5, $this->txt('MUEBLERÍA'), 0, 1, 'C');

        $pdf->SetFont('Arial', 'B', 11.5);
        $pdf->Cell($anchoUtil, 5, $this->txt('"HERNÁNDEZ"'), 0, 1, 'C');

        $pdf->SetFont('Arial', '', 5.8);
        $pdf->MultiCell(
            $anchoUtil,
            2.8,
            $this->txt('Artículos para el hogar, refrigeradores, lavadoras, roperos, colchones, estufas, etc.'),
            0,
            'C'
        );

        $pdf->Ln(1);
        $pdf->SetFillColor(240, 240, 240);
        $pdf->SetFont('Arial', 'B', 6);
        $pdf->MultiCell(
            $anchoUtil,
            3.1,
            $this->txt('Carretera salida a Morelia Cutzeo, frente a la gasolinera (cerca del cuartel militar)'),
            'TB',
            'C',
            true
        );

        $pdf->SetFont('Arial', 'B', 6.3);
        $pdf->Cell($anchoUtil, 3.6, $this->txt('TEL: 435 103 31 52'), 0, 1, 'C');
        $pdf->Ln(0.5);

        // FECHA Y FOLIO
        $fechaCarbon = Carbon::parse($venta->fecha_venta);
        $mesesEs = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
        ];
        $diaStr  = $fechaCarbon->format('d');
        $mesStr  = $mesesEs[(int) $fechaCarbon->format('m')];
        $anioStr = $fechaCarbon->format('y');

        $pdf->SetFont('Arial', 'B', 6.2);
        $pdf->Cell($anchoUtil, 3.6, $this->txt("HUETAMO MICH, A {$diaStr} DE " . strtoupper($mesStr) . " DEL 20{$anioStr}"), 0, 1, 'L');

        $tipoVenta = strtoupper($venta->tipo_venta ?? 'CREDITO');
        $pdf->SetFont('Arial', 'B', 7);
        $pdf->Cell($anchoUtil / 2, 4, $this->txt('FOLIO: #' . $venta->folio), 0, 0, 'L');
        $pdf->Cell($anchoUtil / 2, 4, $this->txt($tipoVenta), 0, 1, 'R');

        $pdf->Line($margen, $pdf->GetY(), $anchoTicket - $margen, $pdf->GetY());
        $pdf->Ln(1);

        // DATOS DEL CLIENTE
        $pdf->SetFont('Arial', 'B', 6);
        $pdf->Cell(12, 3.5, $this->txt('NOMBRE:'), 0, 0, 'L');
        $pdf->SetFont('Arial', '', 6);
        $pdf->MultiCell($anchoUtil - 12, 3.5, $this->txt($cliente->nombre ?? 'Público General'), 0, 'L');

        $direccionCliente = trim(implode(', ', array_filter([
            $cliente->calle ?? '',
            !empty($cliente->colonia) ? 'Col. ' . $cliente->colonia : '',
        ])));
        if ($direccionCliente !== '') {
            $pdf->SetFont('Arial', 'B', 6);
            $pdf->Cell(14, 3.5, $this->txt('DIRECCIÓN:'), 0, 0, 'L');
            $pdf->SetFont('Arial', '', 6);
            $pdf->MultiCell($anchoUtil - 14, 3.5, $this->txt($direccionCliente), 0, 'L');
        }

        if (!empty($cliente->referencias)) {
            $pdf->SetFont('Arial', 'B', 5.8);
            $pdf->Cell(10, 3.3, $this->txt('SEÑAS:'), 0, 0, 'L');
            $pdf->SetFont('Arial', 'I', 5.8);
            $pdf->MultiCell($anchoUtil - 10, 3.3, $this->txt($cliente->referencias), 0, 'L');
        }

        $lugarCliente = $cliente->ciudad ?? 'Huetamo, Mich.';
        $pdf->SetFont('Arial', 'B', 6);
        $pdf->Cell(10, 3.5, $this->txt('LUGAR:'), 0, 0, 'L');
        $pdf->SetFont('Arial', '', 6);
        $pdf->Cell(22, 3.5, $this->txt(mb_strimwidth($lugarCliente, 0, 16, '..')), 0, 0, 'L');

        $pdf->SetFont('Arial', 'B', 6);
        $pdf->Cell(6, 3.5, $this->txt('TEL:'), 0, 0, 'L');
        $pdf->SetFont('Arial', '', 6);
        $pdf->Cell(14, 3.5, $this->txt($cliente->telefono ?? 'S/N'), 0, 1, 'R');

        $pdf->SetFont('Arial', '', 5.8);
        $pdf->Cell($anchoUtil, 3.3, $this->txt('Atendió: ' . ($vendedor->username ?? 'S/A') . ' | Pago: ' . ($venta->forma_pago ?? 'Efectivo')), 0, 1, 'L');
        $pdf->Ln(1);

        // TABLA DE ARTÍCULOS
        $pdf->SetFillColor(235, 235, 235);
        $pdf->SetFont('Arial', 'B', 5.8);
        $pdf->Cell(7, 4.5, $this->txt('CANT.'), 1, 0, 'C', true);
        $pdf->Cell(25, 4.5, $this->txt('DESCRIPCIÓN'), 1, 0, 'C', true);
        $pdf->Cell(9.5, 4.5, $this->txt('PRECIO U.'), 1, 0, 'C', true);
        $pdf->Cell(10.5, 4.5, $this->txt('IMPORTE'), 1, 1, 'C', true);

        $pdf->SetFont('Arial', '', 5.8);
        $subtotalCalc = 0;

        foreach ($detalles as $va) {
            $precioNeto = max(0, floatval($va->precio_unitario) - floatval($va->descuento ?? 0));
            $importe    = $precioNeto * intval($va->cantidad);
            $subtotalCalc += $importe;

            $nombreArt   = $va->nombre_articulo ?? $va->nombre_catalogo ?? 'Artículo';
            $nombreCorto = mb_strimwidth($nombreArt, 0, 20, '..');

            $pdf->Cell(7, 4.2, $va->cantidad, 'LRB', 0, 'C');
            $pdf->Cell(25, 4.2, $this->txt(' ' . $nombreCorto), 'RB', 0, 'L');
            $pdf->Cell(9.5, 4.2, '$' . number_format($precioNeto, 0), 'RB', 0, 'R');
            $pdf->Cell(10.5, 4.2, '$' . number_format($importe, 2), 'RB', 1, 'R');

            if (!empty($va->numero_serie)) {
                $pdf->SetFont('Arial', 'I', 5.4);
                $pdf->Cell($anchoUtil, 3.2, $this->txt('  S/N: ' . $va->numero_serie), 'LRB', 1, 'L');
                $pdf->SetFont('Arial', '', 5.8);
            }
        }

        // TOTALES
        $totalVenta    = floatval($venta->total ?? $subtotalCalc);
        $anticipo      = floatval($venta->anticipo ?? 0);
        $saldoRestante = floatval($venta->saldo_restante ?? max(0, $totalVenta - $anticipo));

        $pdf->Ln(1);
        $pdf->SetFont('Arial', 'B', 7.5);
        $pdf->Cell(31, 4.5, $this->txt('TOTAL $'), 0, 0, 'R');
        $pdf->Cell(21, 4.5, '$' . number_format($totalVenta, 2), 1, 1, 'R');

        if ($anticipo > 0) {
            $pdf->SetFont('Arial', '', 6.2);
            $pdf->Cell(31, 3.8, $this->txt('Anticipo / Enganche:'), 0, 0, 'R');
            $pdf->Cell(21, 3.8, '-$' . number_format($anticipo, 2), 0, 1, 'R');

            $pdf->SetFont('Arial', 'B', 6.8);
            $pdf->Cell(31, 4, $this->txt('SALDO RESTANTE:'), 0, 0, 'R');
            $pdf->Cell(21, 4, '$' . number_format($saldoRestante, 2), 0, 1, 'R');
        }

        // AVISO DE TRATO PROMOCIONAL PACTADO (SI EXISTE)
        if ($plazoPromo > 0 && isset($planesMensuales[$plazoPromo])) {
            $planPromo = $planesMensuales[$plazoPromo];
            $fechaLimStr = !empty($venta->fecha_limite_promocion)
                ? Carbon::parse($venta->fecha_limite_promocion)->format('d/m/Y')
                : '';
            $pdf->Ln(1.5);
            $pdf->SetFillColor(235, 235, 235);
            $pdf->SetFont('Arial', 'B', 5.8);
            $etiquetaPromo = "PROMO PACTADA ({$plazoPromo}M): LIQUIDA CON $" . number_format($planPromo['total'], 2)
                . ($fechaLimStr ? " ANTES DEL {$fechaLimStr}" : "");
            $pdf->MultiCell($anchoUtil, 3.2, $this->txt($etiquetaPromo), 1, 'C', true);
        }

        // TABLA DE PRECIOS POR PLAZO (OPCIONAL, CON TÍTULO ARRIBA Y SALDO DESCONTANDO ANTICIPO)
        if ($mostrarTabla) {
            $pdf->Ln(2);
            $pdf->SetFillColor(30, 30, 30);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Arial', 'B', 6);
            $pdf->Cell($anchoUtil, 4.2, $this->txt('PRECIOS POR PLAZO (1 A 12 MESES)'), 1, 1, 'C', true);

            $pdf->SetFillColor(235, 235, 235);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Arial', 'B', 5.5);
            $pdf->Cell(16, 3.8, $this->txt('PLAZO'), 1, 0, 'C', true);
            $pdf->Cell(18, 3.8, $this->txt('PRECIO TOTAL'), 1, 0, 'R', true);
            $pdf->Cell(18, 3.8, $this->txt($anticipo > 0 ? 'POR LIQUIDAR' : 'PAGO MENSUAL'), 1, 1, 'R', true);

            foreach ($planesMensuales as $m => $plan) {
                $esResaltado = ($esCreditoVenta && ($plazoVenta === $m || $plazoPromo === $m));
                if ($esResaltado) {
                    $pdf->SetFillColor(238, 238, 238);
                    $pdf->SetFont('Arial', 'B', 5.8);
                } else {
                    $pdf->SetFont('Arial', '', 5.6);
                }

                $etiquetaMes = ($m === 1) ? '1 Mes' : "{$m} Meses";
                $colDerecha  = ($anticipo > 0)
                    ? ('$' . number_format($plan['restante'], 2))
                    : ('$' . number_format($plan['mensual'], 2));

                $pdf->Cell(16, 3.5, $this->txt($etiquetaMes), 'LRB', 0, 'L', $esResaltado);
                $pdf->Cell(18, 3.5, '$' . number_format($plan['total'], 2), 'RB', 0, 'R', $esResaltado);
                $pdf->Cell(18, 3.5, $colDerecha, 'RB', 1, 'R', $esResaltado);
            }
        }

        // PIE DE TICKET
        $pdf->Ln(2.5);
        $pdf->SetFont('Arial', 'B', 6.3);
        $pdf->Cell($anchoUtil, 3.5, $this->txt('¡GRACIAS POR SU PREFERENCIA!'), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 5.4);
        $pdf->Cell($anchoUtil, 3, $this->txt('Conserve este comprobante para cualquier aclaración.'), 0, 1, 'C');

        return response($pdf->Output('S'), 200)->header('Content-Type', 'application/pdf');
    }

    /**
     * Documento 2: Boleta de Cobro / Pagaré (10.5 cm ancho x 17.0 cm alto = 105mm x 170mm)
     */
    public function boleta($ventaId, $detalleId)
    {
        $venta = DB::table('ventas')
            ->where(function ($q) use ($ventaId) {
                $q->where('id', $ventaId)
                  ->orWhere('folio', $ventaId);
                if (Schema::hasColumn('ventas', 'venta_id_legacy')) {
                    $q->orWhere('venta_id_legacy', $ventaId);
                }
            })
            ->first();

        if (!$venta) {
            abort(404, "No se encontró la venta especificada: {$ventaId}");
        }

        $cliente = DB::table('clientes')->where('id', $venta->cliente_id)->first();
        $vendedor = DB::table('users')
            ->where('id', $venta->vendedor_id)
            ->orWhere('user_id_legacy', $venta->vendedor_id)
            ->first();

        $va = DB::table('venta_detalles as vd')
            ->select('vd.*', 'a.nombre as articulo_nombre', 'a.marca as articulo_marca', 'a.modelo as articulo_modelo')
            ->leftJoin('articulos as a', 'vd.articulo_id', '=', 'a.id')
            ->where('vd.id', $detalleId)
            ->where(function ($q) use ($venta) {
                $q->where('vd.venta_id', $venta->id);
                if (!empty($venta->folio)) {
                    $q->orWhere('vd.venta_id', $venta->folio);
                }
            })
            ->first();

        if (!$va) {
            abort(404, "No se encontró el detalle de la venta especificado.");
        }

        $fechaCarbon = Carbon::parse($venta->fecha_venta);
        $mesesEs = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
        ];
        $diaStr  = $fechaCarbon->format('d');
        $mesStr  = $mesesEs[(int) $fechaCarbon->format('m')];
        $anioStr = $fechaCarbon->format('y');

        $fechaLimiteStr = !empty($venta->fecha_final_pago)
            ? Carbon::parse($venta->fecha_final_pago)->format('d/m/Y')
            : (!empty($venta->fecha_proximo_pago) ? Carbon::parse($venta->fecha_proximo_pago)->format('d/m/Y') : '');

        $precioUnitarioNeto = max(0, floatval($va->precio_unitario) - floatval($va->descuento ?? 0));
        $importeArticulo    = $precioUnitarioNeto * intval($va->cantidad);

        $frecuencia = $venta->frecuencia_nombre ?? 'Semanal';
        $numPagos   = max(1, intval($venta->num_pagos ?? 1));

        $totalVenta    = floatval($venta->total) > 0 ? floatval($venta->total) : $importeArticulo;
        $proporcion    = $totalVenta > 0 ? ($importeArticulo / $totalVenta) : 1;
        $anticipoArt   = floatval($venta->anticipo ?? 0) * $proporcion;
        $saldoArt      = max(0, $importeArticulo - $anticipoArt);
        $abonoArticulo = $numPagos > 0 ? ($saldoArt / $numPagos) : $saldoArt;

        $pdf = new \FPDF('P', 'mm', [105, 170]);
        $pdf->SetMargins(6, 5, 6);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();

        $mIzq      = 6;
        $anchoUtil = 93;

        // BLOQUE 1: ENCABEZADO
        $logoPath = public_path('images/logo_Hernandez.png');
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 7, 6, 30, 17);
        } else {
            $pdf->SetDrawColor(110, 110, 110);
            $pdf->Rect(7, 6, 29, 16);
            $pdf->SetFont('Arial', 'B', 7);
            $pdf->SetTextColor(90, 90, 90);
            $pdf->SetXY(7, 11);
            $pdf->Cell(29, 3.5, $this->txt('MUEBLERÍA'), 0, 2, 'C');
            $pdf->Cell(29, 3.5, $this->txt('Hernandez'), 0, 0, 'C');
        }

        $pdf->SetTextColor(25, 25, 25);
        $pdf->SetFont('Arial', '', 9.5);
        $pdf->SetXY(39, 6);
        $pdf->Cell(60, 4, $this->txt('Muebles y Artículos'), 0, 2, 'C');
        $pdf->Cell(60, 4, $this->txt('para el Hogar'), 0, 2, 'C');

        $pdf->SetFont('Arial', 'B', 13.5);
        $pdf->Cell(60, 5.5, $this->txt('"Hernandez"'), 0, 2, 'C');

        $pdf->SetFont('Arial', 'B', 6.5);
        $pdf->Cell(60, 3.2, $this->txt('A SUS ÓRDENES EN:'), 0, 2, 'C');

        $pdf->SetFont('Arial', '', 6.8);
        $pdf->SetXY($mIzq, 24.5);
        $pdf->Cell($anchoUtil, 3.5, $this->txt('Carretera salida a Morelia Cutzeo, frente a la gasolinera'), 0, 1, 'C');

        $pdf->SetX($mIzq);
        $pdf->Cell(46, 3.5, $this->txt('Tel. 435 103 31 52'), 0, 0, 'L');
        $pdf->Cell(47, 3.5, $this->txt('Huetamo, Mich.'), 0, 1, 'R');

        $pdf->SetXY(52, 32.5);
        $pdf->SetFont('Arial', 'B', 6.8);
        $pdf->Cell(22, 4, $this->txt('CUENTA NÚM.'), 0, 0, 'R');
        $pdf->SetFont('Courier', 'B', 9.5);
        $pdf->SetTextColor(180, 20, 20);
        $pdf->Cell(25, 4, $this->txt($venta->folio), 'B', 1, 'C');
        $pdf->SetTextColor(25, 25, 25);

        $pdf->SetXY(33, 38.5);
        $pdf->SetFont('Arial', '', 7.8);
        $pdf->Cell(3, 4, 'a', 0, 0, 'L');
        $pdf->SetFont('Times', 'B', 8.5);
        $pdf->Cell(9, 4, $diaStr, 'B', 0, 'C');
        $pdf->SetFont('Arial', '', 7.8);
        $pdf->Cell(6, 4, 'de', 0, 0, 'C');
        $pdf->SetFont('Times', 'B', 8.5);
        $pdf->Cell(24, 4, $this->txt($mesStr), 'B', 0, 'C');
        $pdf->SetFont('Arial', '', 7.8);
        $pdf->Cell(8, 4, 'de 2', 0, 0, 'R');
        $pdf->SetFont('Times', 'B', 8.5);
        $pdf->Cell(16, 4, $anioStr, 'B', 1, 'C');

        // BLOQUE 2: DATOS DEL CLIENTE Y GARANTÍA
        $yActual = 44.5;
        $altoFila = 5.3;

        $campos = [
            ['label' => 'Sr.',                   'valor' => $cliente->nombre ?? ''],
            ['label' => 'Calle',                 'valor' => $cliente->calle ?? ''],
            ['label' => 'Colonia',               'valor' => $cliente->colonia ?? ''],
            ['label' => 'Pueblo ó Lugar',        'valor' => trim(($cliente->ciudad ?? '') . ' ' . ($cliente->estado ?? ''))],
            ['label' => 'Vendedor',              'valor' => $vendedor->username ?? ''],
            ['label' => 'Tiempo de Garantía',    'valor' => '30 Días (Defectos de fábrica)'],
            ['label' => 'Fecha Límite de Pago',  'valor' => $fechaLimiteStr],
            ['label' => 'Número de Serie',       'valor' => $va->numero_serie ?? 'S/N'],
        ];

        foreach ($campos as $campo) {
            $pdf->SetXY($mIzq, $yActual);
            $pdf->SetFont('Arial', '', 7.8);
            $anchoLabel = $pdf->GetStringWidth($this->txt($campo['label'])) + 2;
            $pdf->Cell($anchoLabel, 4.2, $this->txt($campo['label']), 0, 0, 'L');

            $pdf->SetFont('Times', 'B', 8.5);
            $anchoValor = $anchoUtil - $anchoLabel;
            $pdf->Cell($anchoValor, 4.2, $this->txt(mb_strimwidth($campo['valor'], 0, 48, '...')), 'B', 1, 'L');

            $yActual += $altoFila;
        }

        // BLOQUE 3: TABLA DE MERCANCÍA
        $yTabla = $yActual + 2;
        $colCant = 11;
        $colMerc = 62;
        $colImp  = 20;

        $pdf->SetDrawColor(30, 30, 30);
        $pdf->SetLineWidth(0.25);

        $pdf->SetXY($mIzq, $yTabla);
        $pdf->SetFont('Arial', 'B', 6.5);
        $pdf->Cell($colCant, 5, $this->txt('CANT.'), 1, 0, 'C');
        $pdf->Cell($colMerc, 5, $this->txt('MERCANCIA'), 1, 0, 'C');
        $pdf->Cell($colImp, 5, $this->txt('IMPORTE'), 1, 1, 'C');

        $nombreArt = $va->nombre_articulo ?? $va->articulo_nombre ?? 'Artículo';
        $marcaArt  = $va->articulo_marca ?? 'N/A';
        $modeloArt = $va->articulo_modelo ?? 'N/A';

        $renglones = [
            [
                'cant' => $va->cantidad,
                'desc' => mb_strimwidth($nombreArt, 0, 36, '...'),
                'imp'  => '$' . number_format($importeArticulo, 2),
            ],
            [
                'cant' => '',
                'desc' => 'Marca: ' . $marcaArt,
                'imp'  => '',
            ],
            [
                'cant' => '',
                'desc' => 'Modelo: ' . $modeloArt,
                'imp'  => '',
            ],
            [
                'cant' => '',
                'desc' => $anticipoArt > 0 ? ('Enganche: $' . number_format($anticipoArt, 2) . '  |  Saldo: $' . number_format($saldoArt, 2)) : '',
                'imp'  => '',
            ],
        ];

        $pdf->SetFont('Times', '', 8.2);
        foreach ($renglones as $idx => $r) {
            $pdf->SetX($mIzq);
            $pdf->Cell($colCant, 5.2, $this->txt($r['cant']), 1, 0, 'C');
            $pdf->Cell($colMerc, 5.2, $this->txt(' ' . $r['desc']), 1, 0, 'L');
            $pdf->SetFont('Times', $idx === 0 ? 'B' : '', 8.2);
            $pdf->Cell($colImp, 5.2, $this->txt($r['imp'] . ' '), 1, 1, 'R');
            $pdf->SetFont('Times', '', 8.2);
        }

        // BLOQUE 4: PAGARÉ LEGAL
        $yPagare = $pdf->GetY() + 3;
        $pdf->SetXY($mIzq, $yPagare);

        $pdf->SetFont('Arial', '', 7.3);
        $pdf->Cell(16, 3.8, '', 0, 0);
        $pdf->SetFont('Arial', 'B', 7.3);
        $pdf->Cell(26, 3.8, $this->txt('DEBO Y PAGARÉ'), 0, 0, 'L');
        $pdf->SetFont('Arial', '', 7.3);
        $pdf->Cell(22, 3.8, $this->txt('a la orden de'), 0, 0, 'L');
        $pdf->SetFont('Arial', 'B', 7.3);
        $pdf->Cell(29, 3.8, $this->txt('"MUEBLERÍA'), 0, 1, 'R');

        $pdf->SetX($mIzq);
        $pdf->SetFont('Arial', 'B', 7.3);
        $pdf->Cell(18, 3.8, $this->txt('Hernandez",'), 0, 0, 'L');
        $pdf->SetFont('Arial', '', 7.3);
        $pdf->Cell(21, 3.8, $this->txt('la cantidad de'), 0, 0, 'L');
        $pdf->SetFont('Times', 'B', 8.5);
        $pdf->Cell(54, 3.8, '$' . number_format($saldoArt, 2), 'B', 1, 'C');

        $pdf->SetX($mIzq);
        $pdf->SetFont('Arial', '', 7.2);
        $pdf->Cell($anchoUtil, 3.7, $this->txt('valor de mercancías recibidas en buen estado y a mi entera'), 0, 1, 'J');

        $pdf->SetX($mIzq);
        $pdf->Cell(54, 3.8, $this->txt('satisfacción, dicho pago lo haré en abonos de'), 0, 0, 'L');
        $pdf->SetFont('Times', 'B', 8.3);
        $pdf->Cell(39, 3.8, '$' . number_format($abonoArticulo, 2), 'B', 1, 'C');

        $pdf->SetX($mIzq);
        $pdf->SetFont('Times', 'B', 8);
        $pdf->Cell(25, 3.8, $this->txt($frecuencia), 'B', 0, 'C');
        $pdf->SetFont('Arial', '', 7.2);
        $pdf->Cell(68, 3.8, $this->txt('a partir de esta fecha, queda entendi-'), 0, 1, 'R');

        $pdf->SetX($mIzq);
        $pdf->SetFont('Arial', '', 7.1);
        $textoFinal = "do que por falta de pago de dos abonos me OBLIGO al inmediato pago de toda la cantidad o en su defecto devolver la mercancía SIN DERECHO A RECLAMAR LO ABONADO siempre que la casa lo crea conveniente.";
        $pdf->MultiCell($anchoUtil, 3.6, $this->txt($textoFinal), 0, 'J');

        return response($pdf->Output('S'), 200)->header('Content-Type', 'application/pdf');
    }
}