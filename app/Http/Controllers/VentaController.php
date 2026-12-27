<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\Kardex;
use App\Models\Cliente;
use App\Models\User;
use App\Models\Articulo;
use App\Models\InventarioStock;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class VentaController extends Controller
{
    /**
     * Muestra la pantalla del Punto de Venta (POS)
     */
    public function pos(Request $request)
    {
        $usuarioLogueado = auth()->user();
        $esAdmin = $usuarioLogueado->hasRole('admin') || $usuarioLogueado->role === 1;

        $vendedorIdEfectivo = ($esAdmin && $request->get('vendedor_id')) 
            ? $request->get('vendedor_id') 
            : $usuarioLogueado->id;

        $ultimoFolio = Venta::max('folio') ?? 1000;
        $nuevoFolio = $ultimoFolio + 1;

        $hasReferencias = Schema::hasColumn('clientes', 'referencias');
        $columnasCliente = ['id', 'nombre', 'telefono', 'calle', 'colonia', 'ciudad'];
        if ($hasReferencias) {
            $columnasCliente[] = 'referencias';
        }

        $clientes = DB::table('clientes')
            ->select($columnasCliente)
            ->where('status', 'Activo')
            ->whereNull('deleted_at')
            ->orderBy('nombre')
            ->limit(30)
            ->get();

        $cobradores = User::where('is_active', true)->orderBy('username')->get();
        $vendedores = User::where('is_active', true)->orderBy('username')->get();

        $articulosEnStock = Articulo::with(['precios', 'stocks' => function($q) use ($vendedorIdEfectivo) {
                $q->where('user_id', $vendedorIdEfectivo);
            }])
            ->whereHas('stocks', function($q) use ($vendedorIdEfectivo) {
                $q->where('user_id', $vendedorIdEfectivo)->where('cantidad', '>', 0);
            })
            ->get()
            ->map(function($art) {
                $stockItem = $art->stocks->first();
                $art->stock_vendedor = $stockItem ? $stockItem->cantidad : 0;
                return $art;
            });

        if ($request->ajax()) {
            return response()->json([
                'articulos' => $articulosEnStock
            ]);
        }

        return view('ventas.pos', compact(
            'nuevoFolio', 'clientes', 'cobradores', 'vendedores', 
            'usuarioLogueado', 'vendedorIdEfectivo', 'articulosEnStock', 'esAdmin'
        ));
    }

    /**
     * Guarda la venta en BD, descuenta inventario y genera movimientos en Kardex.
     */
    public function store(Request $request)
    {
        $request->validate([
            'cliente_id'                  => 'required|exists:clientes,id',
            'vendedor_id'                 => 'required|exists:users,id',
            'tipo_venta'                  => 'required|in:Contado,Credito',
            'referencias_domicilio'       => 'nullable|string|max:1000',
            'articulos'                   => 'required|array|min:1',
            'articulos.*.id'              => 'required|exists:articulos,id',
            'articulos.*.cantidad'        => 'required|integer|min:1',
            'articulos.*.precio_unitario' => 'required|numeric',
        ]);

        try {
            DB::beginTransaction();

            $fechaVenta = $request->fecha_venta ?? date('Y-m-d');

            // CANDADO ANTI-DUPLICADOS
            $firmaNueva = collect($request->articulos)
                ->groupBy('id')
                ->map(fn ($items, $artId) => $artId . ':' . $items->sum('cantidad'))
                ->sortKeys()
                ->values()
                ->implode('|');

            $ventasMismoDiaCliente = Venta::with('detalles')
                ->where('cliente_id', $request->cliente_id)
                ->whereDate('fecha_venta', $fechaVenta)
                ->whereNotIn('status', ['Eliminar', 'Devolucion', 'Recogido'])
                ->lockForUpdate()
                ->get();

            foreach ($ventasMismoDiaCliente as $vExistente) {
                $firmaExistente = $vExistente->detalles
                    ->groupBy('articulo_id')
                    ->map(fn ($dets, $artId) => $artId . ':' . $dets->sum('cantidad'))
                    ->sortKeys()
                    ->values()
                    ->implode('|');

                if ($firmaExistente === $firmaNueva) {
                    DB::rollBack();
                    return response()->json([
                        'status'  => 'error',
                        'message' => "⚠️ Venta duplicada detectada: ya existe el Folio #{$vExistente->folio} para este mismo cliente, en la misma fecha ({$fechaVenta}) y con los mismos artículos."
                    ], 422);
                }
            }

            // Actualizar referencias / pistas del domicilio en el cliente si aplica
            if (Schema::hasColumn('clientes', 'referencias') && $request->has('referencias_domicilio')) {
                $refTexto = trim((string) $request->referencias_domicilio);
                DB::table('clientes')
                    ->where('id', $request->cliente_id)
                    ->update([
                        'referencias' => $refTexto !== '' ? $refTexto : null,
                        'updated_at'  => now(),
                    ]);
            }

            $ultimoFolio = DB::table('ventas')->lockForUpdate()->max('folio');
            $folio = ($ultimoFolio && $ultimoFolio >= 1000) ? ($ultimoFolio + 1) : 1001;

            $montoAnticipo   = floatval($request->anticipo ?? 0);
            $montoTotal      = floatval($request->total ?? 0);
            $subtotal        = floatval($request->subtotal ?? $montoTotal);
            $saldoRestante   = max(0, $montoTotal - $montoAnticipo);
            $fechaPrimerPago = $request->fecha_primer_pago ?? date('Y-m-d', strtotime('+7 days'));

            $estatusVenta = 'Pendiente';
            if ($request->tipo_venta === 'Contado' || $saldoRestante <= 0) {
                $estatusVenta = 'Pagado';
            }

            $venta = new Venta();
            $venta->folio = $folio;
            $venta->cliente_id = $request->cliente_id;
            $venta->vendedor_id = $request->vendedor_id;
            $venta->cobrador_id = $request->cobrador_id ?? null;
            $venta->tipo_venta = $request->tipo_venta;
            $venta->fecha_venta = $fechaVenta;
            $venta->hora_venta = date('H:i:s');
            $venta->forma_pago = $request->forma_pago ?? 'Efectivo';
            $venta->subtotal = $subtotal;
            $venta->total = $montoTotal;
            $venta->anticipo = $montoAnticipo;
            $venta->saldo_restante = $saldoRestante;
            $venta->frecuencia_nombre = $request->frecuencia_nombre ?? 'Semanal';
            $venta->frecuencia_dias = ($request->frecuencia_nombre === 'Quincenal') ? 15 : (($request->frecuencia_nombre === 'Mensual') ? 30 : 7);
            $venta->num_pagos = $request->num_pagos ?? 1;
            $venta->pago_cuota = $request->cuota_pago ?? 0;
            $venta->fecha_primer_pago = $fechaPrimerPago;
            $venta->fecha_final_pago  = $fechaPrimerPago;
            $venta->dia_semana        = $request->dia_semana ?? null;
            $venta->status = $estatusVenta;




            $plazoPromo = $request->filled('plazo_promocion_meses') ? intval($request->plazo_promocion_meses) : null;
            $venta->plazo_promocion_meses  = ($request->tipo_venta === 'Credito' && $plazoPromo && $plazoPromo < intval($venta->num_pagos)) ? $plazoPromo : null;
            $venta->fecha_limite_promocion = $venta->plazo_promocion_meses
                ? Carbon::parse($fechaVenta)->addMonths($venta->plazo_promocion_meses)->format('Y-m-d')
                : null;
            $venta->mostrar_tabla_ticket   = $request->boolean('mostrar_tabla_ticket', true) ? 1 : 0;

            $venta->tipo_descuento = $request->input('tipo_descuento', 'solo_pronto_pago');
            $venta->descuento      = collect($request->articulos)->sum(fn($i) => floatval($i['descuento'] ?? 0));
            $venta->save();

            if ($montoAnticipo > 0) {
                $hoy = now()->format('Y-m-d H:i:s');
                $usuarioCobrador = auth()->user()->username ?? auth()->user()->id;

                DB::table('abonos')->insert([
                    'id'            => (string) \Illuminate\Support\Str::uuid(),
                    'a_id'          => null,
                    'a_venta'       => (string) $venta->folio,
                    'venta_id'      => (string) $venta->id,
                    'a_pago'        => $montoAnticipo,
                    'a_fecha'       => $hoy,
                    'a_npago'       => 1,
                    'a_cobrador'    => $usuarioCobrador,
                    'a_tipopago'    => $request->forma_pago ?? 'Efectivo',
                    'a_tipo'        => 'Anticipo',
                    'a_hora'        => $hoy,
                    'observaciones' => 'Pago inicial / Enganche de la venta',
                    'created_at'    => $hoy,
                    'updated_at'    => $hoy
                ]);
            }

            $vendedorId = $request->vendedor_id;

            foreach ($request->articulos as $item) {
                $articuloBD = Articulo::find($item['id']);
                $detalle = new VentaDetalle();
                $detalle->venta_id = $venta->id;
                $detalle->articulo_id = $item['id'];
                $detalle->cantidad = $item['cantidad'];
                $detalle->numero_serie = $item['n_serie'] ?? null;
                $detalle->precio_unitario = $item['precio_unitario'];
                $detalle->descuento = $item['descuento'] ?? 0;
                $detalle->subtotal = $item['subtotal'];
                $detalle->nombre_articulo = $articuloBD ? $articuloBD->nombre : 'Sin Nombre';
                $detalle->save();

                $stock = InventarioStock::where('user_id', $vendedorId)
                              ->where('articulo_id', $item['id'])
                              ->first();

                $stockAnterior = $stock ? $stock->cantidad : 0;
                $nuevoStock = max(0, $stockAnterior - $item['cantidad']);

                if ($stock) {
                    $stock->cantidad = $nuevoStock;

                    if (Schema::hasColumn('inventario_stock', 'condicion')) {
                        $stock->condicion = 'Vendido';
                    } elseif (Schema::hasColumn('inventario_stock', 'status')) {
                        $stock->status = 'Vendido';
                    }

                    if (Schema::hasColumn('inventario_stock', 'numero_venta')) {
                        $stock->numero_venta = $venta->folio;
                    }
                    $stock->save();
                }

                $kardex = new Kardex();
                $kardex->articulo_id = $item['id'];
                $kardex->user_id = $vendedorId;
                $kardex->cantidad = $item['cantidad'];
                $kardex->stock_anterior = $stockAnterior;
                $kardex->stock_nuevo = $nuevoStock;
                $kardex->tipo_movimiento = "Venta Folio #" . $venta->folio;
                $kardex->observaciones = "Salida por venta realizada en POS";
                $kardex->save();
            }

            DB::commit();

            return response()->json([
                'status'   => 'success',
                'message'  => '¡Venta registrada exitosamente!',
                'folio'    => $venta->folio,
                'venta_id' => $venta->id,
                'detalles' => VentaDetalle::where('venta_id', $venta->id)->pluck('id')
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Ocurrió un error al procesar la venta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Muestra el listado / consulta general de ventas
     */
    public function index(Request $request)
    {
        $filtro      = $request->get('filtro', 'Abierta');
        $busqueda    = trim($request->get('buscar', ''));
        $fechaInicio = $request->get('fecha_inicio');
        $fechaFin    = $request->get('fecha_fin');
        $porPagina   = $request->get('per_page', 10);

        $query = DB::table('ventas as v')
            ->select('v.*')
            ->orderBy('v.created_at', 'desc');

        switch ($filtro) {
            case 'Abierta':
            case 'V_ABIERTAS':
                $query->where('v.status', 'Abierta');
                break;
            case 'Pendiente':
            case 'V_PENDIENTES':
                $query->where('v.status', 'Pendiente');
                break;
            case 'Pagado':
            case 'V_PAGADAS':
                $query->where('v.status', 'Pagado');
                break;
            case 'V_CREDITO':
                $query->where('v.tipo_venta', 'Credito');
                break;
            case 'Eliminar':
            case 'V_ELIMINADAS':
                $query->where('v.status', 'Eliminar');
                break;
            case 'Validar':
                $query->where('v.status', 'Validar');
                break;
            case 'Devolucion':
                $query->where('v.status', 'Devolucion');
                break;
            case 'Recogido':
                $query->where('v.status', 'Recogido');
                break;
            case 'Fuga':
                $query->where('v.status', 'Fuga');
                break;
            case 'LISTA_NEGRA':
                $query->whereIn('v.status', ['Fuga', 'Recogido', 'Devolucion', 'Problema', 'Descompuesto']);
                break;
            case 'Problema':
                $query->where('v.status', 'Problema');
                break;
            case 'Descompuesto':
                $query->where('v.status', 'Descompuesto');
                break;
            case 'TODAS':
            default:
                break;
        }

        if (!empty($busqueda)) {
            $query->where(function($q) use ($busqueda) {
                $q->where('v.folio', 'like', "%{$busqueda}%")
                  ->orWhere('v.id', $busqueda);

                $q->orWhereIn('v.cliente_id', function($subQuery) use ($busqueda) {
                    $subQuery->select('id')
                             ->from('clientes')
                             ->where('nombre', 'like', "%{$busqueda}%");
                    
                    if (Schema::hasColumn('clientes', 'cliente_id')) {
                        $subQuery->orWhere('cliente_id', 'like', "%{$busqueda}%");
                    }
                });
            });
        }

        if (!empty($fechaInicio)) {
            $fInicio = date('Y-m-d', strtotime(str_replace('/', '-', $fechaInicio)));
            $query->whereRaw("DATE(v.fecha_venta) >= ?", [$fInicio]);
        }
        if (!empty($fechaFin)) {
            $fFin = date('Y-m-d', strtotime(str_replace('/', '-', $fechaFin)));
            $query->whereRaw("DATE(v.fecha_venta) <= ?", [$fFin]);
        }


        // ==========================================
        // RESUMEN DESGLOSADO DE VENTAS (SIN ELIMINADAS)
        // ==========================================
        $baseResumen = (clone $query)->where('v.status', '!=', 'Eliminar');

        $contadoQuery = (clone $baseResumen)->where('v.tipo_venta', 'Contado');
        $creditoQuery = (clone $baseResumen)->where('v.tipo_venta', 'Credito');

        $contadoTotal    = (float) (clone $contadoQuery)->sum('v.total');
        $contadoCant     = (clone $contadoQuery)->count();

        $creditoTotal    = (float) (clone $creditoQuery)->sum('v.total');
        $creditoCant     = (clone $creditoQuery)->count();
        $creditoAnticipo = (float) (clone $creditoQuery)->sum('v.anticipo');
        $creditoSaldo    = (float) (clone $creditoQuery)->sum('v.saldo_restante');

        // Desglose por Forma de Pago (sin eliminadas)
        $efectivoTotal      = (float) (clone $baseResumen)->where('v.forma_pago', 'Efectivo')->sum('v.total');
        $tarjetaTotal       = (float) (clone $baseResumen)->where('v.forma_pago', 'Tarjeta')->sum('v.total');
        $transferenciaTotal = (float) (clone $baseResumen)->where('v.forma_pago', 'Transferencia')->sum('v.total');

        $resumenVentas = [
            'contado_total'       => $contadoTotal,
            'contado_cant'        => $contadoCant,
            'credito_total'       => $creditoTotal,
            'credito_cant'        => $creditoCant,
            'credito_anticipo'    => $creditoAnticipo,
            'credito_saldo'       => $creditoSaldo,
            'efectivo_total'      => $efectivoTotal,
            'tarjeta_total'       => $tarjetaTotal,
            'transferencia_total' => $transferenciaTotal,
            'total_formas_pago'   => $efectivoTotal + $tarjetaTotal + $transferenciaTotal,
            'gran_total'          => $contadoTotal + $creditoTotal,
        ];

        $ventasPaginadas = $query->paginate($porPagina)->appends($request->all());

        $ventaIds = collect($ventasPaginadas->items())->pluck('id');
        
        $ventasCollection = Venta::with(['vendedor', 'cobrador', 'detalles.articulo'])
            ->whereIn('id', $ventaIds)
            ->get()
            ->keyBy('id');

        $clienteIds = $ventasCollection->pluck('cliente_id')->filter()->unique();
        $clientesMap = DB::table('clientes')
            ->whereIn('id', $clienteIds)
            ->when(Schema::hasColumn('clientes', 'cliente_id'), function($q) use ($clienteIds) {
                $q->orWhereIn('cliente_id', $clienteIds);
            })
            ->get()
            ->keyBy(function($item) {
                return (string) $item->id;
            });

        $itemsTransformados = collect($ventasPaginadas->items())->map(function($rawItem) use ($ventasCollection, $clientesMap) {
            $model = $ventasCollection->get($rawItem->id) ?? (object)$rawItem;
            
            $key = (string) $rawItem->cliente_id;
            if (isset($clientesMap[$key])) {
                $model->cliente_obj = $clientesMap[$key];
            } else {
                $model->cliente_obj = $clientesMap->first(function($c) use ($rawItem) {
                    return isset($c->cliente_id) && (string)$c->cliente_id === (string)$rawItem->cliente_id;
                });
            }
            return $model;
        });

        $ventas = $ventasPaginadas->setCollection($itemsTransformados);

        return view('ventas.index', compact('ventas', 'filtro', 'busqueda', 'resumenVentas'));
    }

    public function continuarPOS($id)
    {
        return redirect()->route('ventas.pos', ['venta_id' => $id]);
    }

    public function pasarAPendiente($id)
    {
        $venta = Venta::findOrFail($id);
        $venta->status = 'Pendiente';
        $venta->save();

        return redirect()->back()->with('success', "Venta Folio #{$venta->folio} pasada a Pendiente correctamente.");
    }

    public function descartar($id)
    {
        $venta = Venta::findOrFail($id);
        $venta->status = 'Eliminar';
        $venta->save();

        return redirect()->back()->with('success', "Venta Folio #{$venta->folio} descartada.");
    }

    public function getDetallesAjax($id)
    {
        $venta = Venta::with(['detalles.articulo'])->findOrFail($id);
        return response()->json([
            'folio' => $venta->folio,
            'detalles' => $venta->detalles
        ]);
    }

    public function updateNumeroSerie(Request $request, $id)
    {
        $request->validate([
            'numero_serie' => 'required|string|max:100'
        ]);

        $detalle = VentaDetalle::findOrFail($id);
        $detalle->numero_serie = $request->numero_serie;
        $detalle->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Número de serie actualizado correctamente',
            'numero_serie' => $detalle->numero_serie
        ]);
    }

    public function getHistorialAjax($id)
    {
        try {
            $venta = Venta::with(['cliente'])->findOrFail($id);

            $ventaUuid = trim((string) $venta->id);
            $ventaFolio = trim((string) ($venta->folio ?? ''));

            $abonosRaw = DB::table('abonos')
                ->where(function ($q) use ($ventaUuid, $ventaFolio) {
                    $q->where('venta_id', $ventaUuid)
                      ->orWhere('a_venta', $ventaUuid);
                    if ($ventaFolio !== '') {
                        $q->orWhere('a_venta', $ventaFolio);
                    }
                })
                ->orderBy('a_npago', 'asc')
                ->orderBy('a_fecha', 'asc')
                ->orderBy('created_at', 'asc')
                ->get();

            $cobradorIds = $abonosRaw->pluck('a_cobrador')->filter()->unique();
            $usuariosMap = DB::table('users')
                ->whereIn('id', $cobradorIds)
                ->pluck('username', 'id');

            $abonos = $abonosRaw->map(function ($ab) use ($usuariosMap) {
                $cobKey = (string) ($ab->a_cobrador ?? '');
                $ab->nombre_cobrador = $usuariosMap[$cobKey] ?? ($cobKey !== '' ? $cobKey : 'Sistema');
                return $ab;
            });

            return response()->json([
                'venta_id'       => $venta->id,
                'folio'          => $venta->folio ?? $venta->venta_id_legacy,
                'cliente'        => $venta->cliente->nombre ?? 'Sin Cliente',
                'total'          => floatval($venta->total),
                'saldo_restante' => floatval($venta->saldo_restante),
                'abonos'         => $abonos
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error'   => true,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function cambiarEstatusStatus(Request $request, $id)
    {
        $request->validate([
            'nuevo_estatus' => 'required|string',
        ]);

        $nuevoEstatus = $request->nuevo_estatus;

        try {
            DB::transaction(function () use ($id, $nuevoEstatus) {
                $venta = Venta::with(['detalles.articulo', 'cliente'])->findOrFail($id);
                $estatusAnterior = $venta->status;
                $vendedorId = $venta->vendedor_id ?? $venta->user_id ?? auth()->id();

                switch ($nuevoEstatus) {
                    case 'Pagado':
                        $venta->status = 'Pagado';
                        $venta->saldo_restante = 0;
                        break;

                    case 'Devolucion':
                    case 'Recogido':
                        $venta->status = $nuevoEstatus;
                        $condicionReingreso = ($nuevoEstatus === 'Devolucion') ? 'Devolución' : 'Recogido';

                        foreach ($venta->detalles as $detalle) {
                            $stockItem = InventarioStock::firstOrNew([
                                'user_id'     => $vendedorId,
                                'articulo_id' => $detalle->articulo_id,
                                'condicion'   => $condicionReingreso,
                            ]);

                            $stockAnterior = $stockItem->exists ? $stockItem->cantidad : 0;
                            $stockItem->cantidad = $stockAnterior + $detalle->cantidad;
                            $stockItem->save();

                            Kardex::create([
                                'articulo_id'      => $detalle->articulo_id,
                                'user_id'          => $vendedorId,
                                'tipo_movimiento'  => 'ENTRADA_DEVOLUCION',
                                'cantidad'         => $detalle->cantidad,
                                'stock_anterior'   => $stockAnterior,
                                'stock_nuevo'      => $stockItem->cantidad,
                                'referencia'       => "Devolución/Recogido de Venta #" . $venta->folio,
                                'observaciones'    => "Mercancía reintegrada con condición '{$condicionReingreso}'",
                                'fecha_movimiento' => now()
                            ]);
                        }

                        if ($nuevoEstatus === 'Recogido' && $venta->cliente) {
                            $venta->cliente->status = 'Recogido';
                            $venta->cliente->save();
                        }
                        break;

                    case 'Fuga':
                    case 'Problema':
                        $venta->status = $nuevoEstatus;

                        if ($venta->cliente) {
                            $venta->cliente->status = $nuevoEstatus;
                            $venta->cliente->save();
                        }

                        foreach ($venta->detalles as $detalle) {
                            Kardex::create([
                                'articulo_id'      => $detalle->articulo_id,
                                'user_id'          => $vendedorId,
                                'tipo_movimiento'  => ($nuevoEstatus === 'Fuga') ? 'INCIDENCIA_FUGA' : 'INCIDENCIA_PROBLEMA',
                                'cantidad'         => $detalle->cantidad,
                                'stock_anterior'   => 0,
                                'stock_nuevo'      => 0,
                                'referencia'       => "Incidencia Venta Folio #" . $venta->folio,
                                'observaciones'    => "Detalle de venta actualizado con estatus '{$nuevoEstatus}'",
                                'fecha_movimiento' => now()
                            ]);
                        }
                        break;

                    case 'Eliminar':
                        $venta->status = 'Eliminar';

                        foreach ($venta->detalles as $detalle) {
                            $condicionRetorno = 'Nuevo';

                            $stockExistente = InventarioStock::where('user_id', $vendedorId)
                                ->where('articulo_id', $detalle->articulo_id)
                                ->where('condicion', $condicionRetorno)
                                ->first();

                            $stockAnterior = $stockExistente ? $stockExistente->cantidad : 0;
                            $nuevoStock = $stockAnterior + $detalle->cantidad;

                            InventarioStock::updateOrCreate(
                                [
                                    'user_id'     => $vendedorId,
                                    'articulo_id' => $detalle->articulo_id,
                                    'condicion'   => $condicionRetorno,
                                ],
                                [
                                    'cantidad'    => $nuevoStock
                                ]
                            );

                            Kardex::create([
                                'articulo_id'      => $detalle->articulo_id,
                                'user_id'          => $vendedorId,
                                'tipo_movimiento'  => 'CANCELACION_VENTA',
                                'cantidad'         => $detalle->cantidad,
                                'stock_anterior'   => $stockAnterior,
                                'stock_nuevo'      => $nuevoStock,
                                'referencia'       => "Cancelación Venta #" . $venta->folio,
                                'observaciones'    => "Artículo reintegrado al inventario en condición '{$condicionRetorno}' por eliminación de la venta",
                                'fecha_movimiento' => now()
                            ]);
                        }
                        break;

                    case 'Pendiente':
                        if (in_array($estatusAnterior, ['Validar', 'Abierta'])) {
                            $venta->status = 'Pendiente';
                            break;
                        }

                        $sumaAbonos = (float) DB::table('abonos')
                            ->where(function ($q) use ($venta) {
                                $q->where('venta_id', (string) $venta->id)
                                  ->orWhere('a_venta', (string) $venta->id)
                                  ->orWhere('a_venta', (string) $venta->folio);
                            })
                            ->sum('a_pago');

                        if ($sumaAbonos == 0 && (float) ($venta->anticipo ?? 0) > 0) {
                            $sumaAbonos = (float) $venta->anticipo;
                        }

                        $totalVenta = (float) $venta->total;

                        if ($sumaAbonos > $totalVenta) {
                            throw new \Exception(
                                "No se puede pasar a Pendiente: la suma de abonos ($" . number_format($sumaAbonos, 2) . ") es mayor al total de la venta ($" . number_format($totalVenta, 2) . ")."
                            );
                        }

                        $venta->saldo_restante = round($totalVenta - $sumaAbonos, 2);

                        $estatusConStockDevuelto = ['Devolucion', 'Recogido', 'Eliminar', 'Descompuesto'];

                        if (in_array($estatusAnterior, $estatusConStockDevuelto)) {
                            $condicionBuscada = ($estatusAnterior === 'Devolucion') ? 'Devolución' : (($estatusAnterior === 'Recogido') ? 'Recogido' : 'Nuevo');

                            foreach ($venta->detalles as $detalle) {
                                $stockItem = InventarioStock::where('user_id', $vendedorId)
                                    ->where('articulo_id', $detalle->articulo_id)
                                    ->where('condicion', $condicionBuscada)
                                    ->first();

                                $disponible = $stockItem ? $stockItem->cantidad : 0;

                                if ($disponible < $detalle->cantidad) {
                                    $nombreProd = $detalle->nombre_articulo ?? ($detalle->articulo->nombre ?? 'Artículo');
                                    throw new \Exception("Stock insuficiente para reactivar. El vendedor solo cuenta con {$disponible} pza(s) de '{$nombreProd}' en condición '{$condicionBuscada}', pero se requieren {$detalle->cantidad} pza(s).");
                                }
                            }

                            foreach ($venta->detalles as $detalle) {
                                $stockItem = InventarioStock::where('user_id', $vendedorId)
                                    ->where('articulo_id', $detalle->articulo_id)
                                    ->where('condicion', $condicionBuscada)
                                    ->first();

                                $stockAnterior = $stockItem->cantidad;
                                $nuevoStock = max(0, $stockAnterior - $detalle->cantidad);

                                $stockItem->cantidad = $nuevoStock;
                                $stockItem->numero_venta = $venta->folio;
                                $stockItem->save();

                                Kardex::create([
                                    'articulo_id'      => $detalle->articulo_id,
                                    'user_id'          => $vendedorId,
                                    'tipo_movimiento'  => 'SALIDA_REACTIVACION_VENTA',
                                    'cantidad'         => $detalle->cantidad,
                                    'stock_anterior'   => $stockAnterior,
                                    'stock_nuevo'      => $nuevoStock,
                                    'referencia'       => "Reactivación Venta #" . $venta->folio,
                                    'observaciones'    => "Salida de inventario por reactivación a estatus Pendiente",
                                    'fecha_movimiento' => now()
                                ]);
                            }
                        } else {
                            if (Schema::hasColumn('venta_detalles', 'status')) {
                                foreach ($venta->detalles as $detalle) {
                                    $detalle->status = 'Vendido';
                                    $detalle->save();
                                }
                            } elseif (Schema::hasColumn('venta_detalles', 'condicion')) {
                                foreach ($venta->detalles as $detalle) {
                                    $detalle->condicion = 'Vendido';
                                    $detalle->save();
                                }
                            }
                        }

                        if ($venta->cliente && in_array($venta->cliente->status, ['Recogido', 'Fuga', 'Problema'])) {
                            $venta->cliente->status = 'Activo';
                            $venta->cliente->save();
                        }

                        $venta->status = 'Pendiente';
                        break;

                    default:
                        $venta->status = $nuevoEstatus;
                        break;
                }

                $venta->save();
            });

            return redirect()->back()->with('success', "Estatus de venta y control de inventario actualizados correctamente.");

        } catch (\Exception $e) {
            return redirect()->back()->with('error', "❌ Ocurrió un inconveniente: " . $e->getMessage());
        }
    }

    public function cambiarArticuloVenta(Request $request, $ventaId)
    {
        $request->validate([
            'detalle_id'        => 'required|exists:venta_detalles,id',
            'nuevo_articulo_id' => 'required|exists:articulos,id',
            'nuevo_precio'      => 'required|numeric|min:0',
            'motivo'            => 'nullable|string|max:255'
        ]);

        try {
            DB::beginTransaction();

            $venta = Venta::with('detalles')->findOrFail($ventaId);
            $vendedorId = $venta->vendedor_id;

            $detalle = VentaDetalle::where('venta_id', $ventaId)
                ->where('id', $request->detalle_id)
                ->firstOrFail();

            $articuloAnteriorId = $detalle->articulo_id;
            $nuevoArticuloId = $request->nuevo_articulo_id;
            $cantidad = $detalle->cantidad;

            if ($articuloAnteriorId != $nuevoArticuloId) {
                $stockNuevoItem = InventarioStock::where('user_id', $vendedorId)
                    ->where('articulo_id', $nuevoArticuloId)
                    ->first();

                if (!$stockNuevoItem || $stockNuevoItem->cantidad < $cantidad) {
                    return response()->json([
                        'status'  => 'error',
                        'message' => 'El vendedor asignado no tiene stock suficiente de este nuevo artículo.'
                    ], 422);
                }

                $stockAnteriorItem = InventarioStock::where('user_id', $vendedorId)
                    ->where('articulo_id', $articuloAnteriorId)
                    ->first();

                $stockAntViejo = $stockAnteriorItem ? $stockAnteriorItem->cantidad : 0;
                $stockAntNuevo = $stockAntViejo + $cantidad;

                if ($stockAnteriorItem) {
                    $stockAnteriorItem->cantidad = $stockAntNuevo;
                    $stockAnteriorItem->save();
                } else {
                    InventarioStock::create([
                        'user_id'     => $vendedorId,
                        'articulo_id' => $articuloAnteriorId,
                        'cantidad'    => $cantidad
                    ]);
                }

                Kardex::create([
                    'articulo_id'      => $articuloAnteriorId,
                    'user_id'          => $vendedorId,
                    'tipo_movimiento'  => 'RETORNO_CAMBIO_ARTICULO',
                    'cantidad'         => $cantidad,
                    'stock_anterior'   => $stockAntViejo,
                    'stock_nuevo'      => $stockAntNuevo,
                    'referencia'       => "Cambio de artículo en Venta Folio #" . $venta->folio,
                    'observaciones'    => "Entrada por devolución al sustituir artículo en venta. Motivo: " . ($request->motivo ?? 'Cambio directo'),
                    'fecha_movimiento' => now()
                ]);

                $stockNueViejo = $stockNuevoItem->cantidad;
                $stockNueNuevo = max(0, $stockNueViejo - $cantidad);

                $stockNuevoItem->cantidad = $stockNueNuevo;
                $stockNuevoItem->save();

                Kardex::create([
                    'articulo_id'      => $nuevoArticuloId,
                    'user_id'          => $vendedorId,
                    'tipo_movimiento'  => 'SALIDA_CAMBIO_ARTICULO',
                    'cantidad'         => $cantidad,
                    'stock_anterior'   => $stockNueViejo,
                    'stock_nuevo'      => $stockNueNuevo,
                    'referencia'       => "Cambio de artículo en Venta Folio #" . $venta->folio,
                    'observaciones'    => "Salida por entrega de nuevo artículo sustituto en venta. Motivo: " . ($request->motivo ?? 'Cambio directo'),
                    'fecha_movimiento' => now()
                ]);

                $nuevoArticuloBD = Articulo::find($nuevoArticuloId);
                $detalle->articulo_id = $nuevoArticuloId;
                $detalle->nombre_articulo = $nuevoArticuloBD ? $nuevoArticuloBD->nombre : 'Sin Nombre';
            }

            $nuevoPrecioUnitario = $request->nuevo_precio;
            $nuevoSubtotal = ($nuevoPrecioUnitario - ($detalle->descuento ?? 0)) * $cantidad;

            $detalle->precio_unitario = $nuevoPrecioUnitario;
            $detalle->subtotal = $nuevoSubtotal;
            $detalle->save();

            $subtotalVentaNuevo = VentaDetalle::where('venta_id', $ventaId)->sum('subtotal');
            $totalVentaNuevo = $subtotalVentaNuevo;

            $montoAbonado = $venta->total - $venta->saldo_restante;
            $nuevoSaldoRestante = max(0, $totalVentaNuevo - $montoAbonado);

            $venta->subtotal = $subtotalVentaNuevo;
            $venta->total = $totalVentaNuevo;
            $venta->saldo_restante = $nuevoSaldoRestante;
            $venta->save();

            DB::commit();

            return response()->json([
                'status'      => 'success',
                'message'     => '¡Artículo cambiado exitosamente y montos/stocks actualizados!',
                'venta_id'    => $venta->id,
                'nuevo_total' => $venta->total,
                'nuevo_saldo' => $venta->saldo_restante
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Ocurrió un error al realizar el cambio de artículo: ' . $e->getMessage()
            ], 500);
        }
    }

    public function obtenerInventarioVendedorAjax($ventaId)
    {
        try {
            $venta = Venta::findOrFail($ventaId);
            $vendedorId = $venta->vendedor_id ?? $venta->user_id ?? auth()->id();

            $stocks = InventarioStock::where('user_id', $vendedorId)
                ->where('cantidad', '>', 0)
                ->get()
                ->map(function($st) {
                    $articulo = Articulo::find($st->articulo_id);

                    $nombreArticulo = $articulo ? $articulo->nombre : 'Artículo sin nombre';
                    $codigoArticulo = $articulo ? ($articulo->barras ?? $articulo->codigo ?? 'S/C') : 'S/C';
                    $precioArticulo = $articulo ? ($articulo->pcontado ?? $articulo->pcompra ?? 0) : 0;

                    return [
                        'id'        => $st->articulo_id,
                        'stock_id'  => $st->id,
                        'nombre'    => $nombreArticulo . " (" . $st->condicion . ")",
                        'codigo'    => $codigoArticulo,
                        'precio'    => (float)$precioArticulo,
                        'stock'     => (int)$st->cantidad,
                        'condicion' => $st->condicion
                    ];
                });

            return response()->json([
                'status'      => 'success',
                'vendedor_id' => $vendedorId,
                'articulos'   => $stocks
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al consultar inventario: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Registra un cliente nuevo vía AJAX y devuelve sus datos para asignación inmediata en el POS.
     */
    public function storeClienteAjax(Request $request)
    {
        $request->validate([
            'nombre'      => 'required|string|max:255',
            'telefono'    => 'nullable|string|max:20',
            'calle'       => 'nullable|string|max:255',
            'referencias' => 'nullable|string|max:1000',
            'colonia'     => 'nullable|string|max:255',
            'ciudad'      => 'nullable|string|max:255',
        ]);

        try {
            $clienteId = (string) \Illuminate\Support\Str::uuid();
            $hoy = now()->format('Y-m-d H:i:s');
            $refTexto = trim((string) $request->referencias);

            $dataInsert = [
                'id'         => $clienteId,
                'nombre'     => trim($request->nombre),
                'telefono'   => trim((string) $request->telefono),
                'calle'      => trim((string) $request->calle),
                'colonia'    => trim((string) $request->colonia),
                'ciudad'     => trim((string) $request->ciudad),
                'status'     => 'Activo',
                'created_at' => $hoy,
                'updated_at' => $hoy,
            ];

            if (Schema::hasColumn('clientes', 'referencias')) {
                $dataInsert['referencias'] = $refTexto !== '' ? $refTexto : null;
            }

            DB::table('clientes')->insert($dataInsert);

            return response()->json([
                'status'  => 'success',
                'message' => '¡Cliente registrado y asignado correctamente!',
                'cliente' => [
                    'id'          => $clienteId,
                    'nombre'      => trim($request->nombre),
                    'telefono'    => trim((string) $request->telefono),
                    'colonia'     => trim((string) $request->colonia),
                    'ciudad'      => trim((string) $request->ciudad),
                    'calle'       => trim((string) $request->calle),
                    'referencias' => $refTexto,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Ocurrió un error al guardar el cliente: ' . $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $id)
    {
        if (!auth()->user()->isAdmin()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Solo el administrador puede eliminar abonos.'], 403);
            }
            abort(403, 'Solo el administrador puede eliminar abonos.');
        }

        try {
            DB::beginTransaction();

            $abono = DB::table('abonos')->where('id', $id)->lockForUpdate()->first();

            if (!$abono) {
                DB::rollBack();
                $msg = 'No se encontró el abono especificado.';
                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $msg], 404)
                    : back()->with('error', $msg);
            }

            $ventaUuid = $abono->venta_id ?: $abono->a_venta;
            $venta = DB::table('ventas')->where('id', $ventaUuid)->lockForUpdate()->first();

            $montoEliminado = floatval($abono->a_pago ?? 0);

            DB::table('abonos')->where('id', $abono->id)->delete();

            $nuevoSaldo = 0;

            if ($venta) {
                $saldoActual = floatval($venta->saldo_restante ?? $venta->venta_restante ?? 0);
                $totalVenta  = floatval($venta->total ?? 0);
                $descuento   = floatval($venta->descuento ?? 0);

                $nuevoSaldo = min(max(0, $totalVenta - $descuento), $saldoActual + $montoEliminado);

                $dataUpdate = [
                    'status'     => ($nuevoSaldo > 0) ? 'Pendiente' : 'Pagado',
                    'updated_at' => now(),
                ];

                if (Schema::hasColumn('ventas', 'saldo_restante')) {
                    $dataUpdate['saldo_restante'] = $nuevoSaldo;
                }
                if (Schema::hasColumn('ventas', 'venta_restante')) {
                    $dataUpdate['venta_restante'] = $nuevoSaldo;
                }
                if ($nuevoSaldo > 0 && empty($venta->fecha_proximo_pago) && Schema::hasColumn('ventas', 'fecha_proximo_pago')) {
                    $proxima = now()->addDays(max(1, intval($venta->frecuencia_dias ?? 7)))->format('Y-m-d');
                    $dataUpdate['fecha_proximo_pago'] = $proxima;
                    if (Schema::hasColumn('ventas', 'fecha_final_pago')) {
                        $dataUpdate['fecha_final_pago'] = $proxima;
                    }
                }

                DB::table('ventas')->where('id', $venta->id)->update($dataUpdate);

                $abonosRestantes = DB::table('abonos')
                    ->where('venta_id', $venta->id)
                    ->orderBy('a_fecha', 'asc')
                    ->orderBy('created_at', 'asc')
                    ->get();

                $contador = 1;
                foreach ($abonosRestantes as $abRest) {
                    DB::table('abonos')
                        ->where('id', $abRest->id)
                        ->update(['a_npago' => $contador++]);
                }
            }

            DB::commit();

            $mensaje = 'Abono de $' . number_format($montoEliminado, 2) . ' eliminado y saldo restaurado correctamente.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success'     => true,
                    'message'     => $mensaje,
                    'nuevo_saldo' => $nuevoSaldo,
                ]);
            }

            return back()->with('success', $mensaje);

        } catch (\Exception $e) {
            DB::rollBack();
            $err = 'Error al eliminar el abono: ' . $e->getMessage();
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err], 500)
                : back()->with('error', $err);
        }
    }

    public function edit($id)
    {
        $usuarioLogueado = auth()->user();
        $esAdmin = $usuarioLogueado->isAdmin();

        $ventaEditar = Venta::with(['detalles.articulo.precios', 'cliente', 'vendedor', 'cobrador'])->findOrFail($id);

        if ($ventaEditar->status !== 'Pendiente') {
            return redirect()->route('ventas.index', ['filtro' => 'Pendiente'])
                ->with('error', 'Solo se pueden editar ventas que se encuentren en estatus Pendiente.');
        }

        $nuevoFolio         = $ventaEditar->folio;
        $vendedorIdEfectivo = $ventaEditar->vendedor_id;

        $hasReferencias = Schema::hasColumn('clientes', 'referencias');
        $columnasCliente = ['id', 'nombre', 'telefono', 'calle', 'colonia', 'ciudad'];
        if ($hasReferencias) {
            $columnasCliente[] = 'referencias';
        }

        $clientes = DB::table('clientes')
            ->select($columnasCliente)
            ->where('status', 'Activo')
            ->whereNull('deleted_at')
            ->orderBy('nombre')
            ->limit(30)
            ->get();

        $cobradores = User::where('is_active', true)->orderBy('username')->get();
        $vendedores = User::where('is_active', true)->orderBy('username')->get();

        $cantidadesEnVenta = $ventaEditar->detalles->groupBy('articulo_id')->map->sum('cantidad');

        $articulosEnStock = Articulo::with(['precios', 'stocks' => function ($q) use ($vendedorIdEfectivo) {
                $q->where('user_id', $vendedorIdEfectivo);
            }])
            ->where(function ($query) use ($vendedorIdEfectivo, $cantidadesEnVenta) {
                $query->whereHas('stocks', function ($q) use ($vendedorIdEfectivo) {
                    $q->where('user_id', $vendedorIdEfectivo)->where('cantidad', '>', 0);
                })->orWhereIn('id', $cantidadesEnVenta->keys());
            })
            ->get()
            ->map(function ($art) use ($cantidadesEnVenta) {
                $stockItem = $art->stocks->first();
                $stockActual = $stockItem ? (int) $stockItem->cantidad : 0;
                $enEstaVenta = (int) ($cantidadesEnVenta[$art->id] ?? 0);
                $art->stock_vendedor = $stockActual + $enEstaVenta;
                $art->condicion = $stockItem->condicion ?? 'Nuevo';
                return $art;
            })
            ->values();

        $carritoInicial = $ventaEditar->detalles->map(function ($det) use ($articulosEnStock) {
            $artStock = $articulosEnStock->firstWhere('id', $det->articulo_id);
            $artModel = $det->articulo;
            return [
                'id'                       => $det->articulo_id,
                'nombre'                   => $det->nombre_articulo ?? ($artModel->nombre ?? 'Artículo'),
                'pcompra'                  => floatval($artModel->pcompra ?? 0),
                'pcontado'                 => floatval($artModel->pcontado ?? $det->precio_unitario),
                'precio_unitario_original' => floatval($det->precio_unitario),
                'precios_credito'          => $artModel ? $artModel->precios : [],
                'cantidad'                 => (int) $det->cantidad,
                'n_serie'                  => $det->numero_serie ?? '',
                'descuento'                => floatval($det->descuento ?? 0),
                'stock_max'                => $artStock ? (int) $artStock->stock_vendedor : (int) $det->cantidad,
            ];
        })->values();

        $abonosPrevios = DB::table('abonos')
            ->where(function ($q) use ($ventaEditar) {
                $q->where('venta_id', (string) $ventaEditar->id)
                  ->orWhere('a_venta', (string) $ventaEditar->id)
                  ->orWhere('a_venta', (string) $ventaEditar->folio);
            })
            ->where('a_tipo', '!=', 'Anticipo')
            ->sum('a_pago');

        return view('ventas.pos', compact(
            'nuevoFolio', 'clientes', 'cobradores', 'vendedores',
            'usuarioLogueado', 'vendedorIdEfectivo', 'articulosEnStock', 'esAdmin',
            'ventaEditar', 'carritoInicial', 'abonosPrevios'
        ));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'cliente_id'                  => 'required|exists:clientes,id',
            'vendedor_id'                 => 'required|exists:users,id',
            'tipo_venta'                  => 'required|in:Contado,Credito',
            'referencias_domicilio'       => 'nullable|string|max:1000',
            'articulos'                   => 'required|array|min:1',
            'articulos.*.id'              => 'required|exists:articulos,id',
            'articulos.*.cantidad'        => 'required|integer|min:1',
            'articulos.*.precio_unitario' => 'required|numeric|min:0',
        ]);

        try {
            DB::beginTransaction();

            $venta = Venta::with('detalles')->lockForUpdate()->findOrFail($id);

            if ($venta->status !== 'Pendiente') {
                throw new \Exception('Esta venta ya no se encuentra en estatus Pendiente.');
            }

            if (Schema::hasColumn('clientes', 'referencias') && $request->has('referencias_domicilio')) {
                $refTexto = trim((string) $request->referencias_domicilio);
                DB::table('clientes')
                    ->where('id', $request->cliente_id)
                    ->update([
                        'referencias' => $refTexto !== '' ? $refTexto : null,
                        'updated_at'  => now(),
                    ]);
            }

            $vendedorAnteriorId = $venta->vendedor_id;
            $vendedorNuevoId    = $request->vendedor_id;

            foreach ($venta->detalles as $detAnterior) {
                $stockAnt = InventarioStock::firstOrCreate(
                    [
                        'user_id'     => $vendedorAnteriorId,
                        'articulo_id' => $detAnterior->articulo_id,
                        'condicion'   => 'Nuevo',
                    ],
                    ['cantidad' => 0]
                );

                $cantAntes = $stockAnt->cantidad;
                $stockAnt->cantidad = $cantAntes + $detAnterior->cantidad;
                $stockAnt->save();

                Kardex::create([
                    'articulo_id'      => $detAnterior->articulo_id,
                    'user_id'          => $vendedorAnteriorId,
                    'tipo_movimiento'  => 'EDICION_VENTA_RETORNO',
                    'cantidad'         => $detAnterior->cantidad,
                    'stock_anterior'   => $cantAntes,
                    'stock_nuevo'      => $stockAnt->cantidad,
                    'referencia'       => "Edición Venta Folio #" . $venta->folio,
                    'observaciones'    => "Retorno temporal de stock por edición de venta",
                    'fecha_movimiento' => now(),
                ]);
            }

            VentaDetalle::where('venta_id', $venta->id)->delete();

            $nuevoTotal = 0;

            foreach ($request->articulos as $item) {
                $articuloBD = Articulo::findOrFail($item['id']);
                $cant       = (int) $item['cantidad'];
                $precioU    = (float) $item['precio_unitario'];
                $descuento  = (float) ($item['descuento'] ?? 0);
                $subLinea   = isset($item['subtotal']) ? (float) $item['subtotal'] : max(0, ($precioU * $cant) - $descuento);
                $nuevoTotal += $subLinea;

                $detalle = new VentaDetalle();
                $detalle->venta_id        = $venta->id;
                $detalle->articulo_id     = $articuloBD->id;
                $detalle->nombre_articulo = $articuloBD->nombre;
                $detalle->cantidad        = $cant;
                $detalle->numero_serie    = $item['n_serie'] ?? ($item['numero_serie'] ?? null);
                $detalle->precio_unitario = $precioU;
                $detalle->descuento       = $descuento;
                $detalle->subtotal        = $subLinea;
                $detalle->save();

                $stockNuevo = InventarioStock::where('user_id', $vendedorNuevoId)
                    ->where('articulo_id', $articuloBD->id)
                    ->where('cantidad', '>=', $cant)
                    ->first();

                if (!$stockNuevo) {
                    throw new \Exception("Stock insuficiente para '{$articuloBD->nombre}' en el inventario del vendedor.");
                }

                $antesDesc = $stockNuevo->cantidad;
                $stockNuevo->cantidad = $antesDesc - $cant;
                if (Schema::hasColumn('inventario_stock', 'numero_venta')) {
                    $stockNuevo->numero_venta = $venta->folio;
                }
                $stockNuevo->save();

                Kardex::create([
                    'articulo_id'      => $articuloBD->id,
                    'user_id'          => $vendedorNuevoId,
                    'tipo_movimiento'  => 'EDICION_VENTA_SALIDA',
                    'cantidad'         => $cant,
                    'stock_anterior'   => $antesDesc,
                    'stock_nuevo'      => $stockNuevo->cantidad,
                    'referencia'       => "Edición Venta Folio #" . $venta->folio,
                    'observaciones'    => "Salida actualizada por edición de venta",
                    'fecha_movimiento' => now(),
                ]);
            }

            $nuevoAnticipo = floatval($request->anticipo ?? 0);
            $fechaVenta    = $request->fecha_venta ?? $venta->fecha_venta;

            $abonosPosteriores = DB::table('abonos')
                ->where(function ($q) use ($venta) {
                    $q->where('venta_id', (string) $venta->id)
                      ->orWhere('a_venta', (string) $venta->id)
                      ->orWhere('a_venta', (string) $venta->folio);
                })
                ->where('a_tipo', '!=', 'Anticipo')
                ->sum('a_pago');

            $abonoAnticipo = DB::table('abonos')
                ->where(function ($q) use ($venta) {
                    $q->where('venta_id', (string) $venta->id)
                      ->orWhere('a_venta', (string) $venta->id)
                      ->orWhere('a_venta', (string) $venta->folio);
                })
                ->where('a_tipo', 'Anticipo')
                ->first();

            if ($nuevoAnticipo > 0) {
                if ($abonoAnticipo) {
                    DB::table('abonos')->where('id', $abonoAnticipo->id)->update([
                        'a_pago'     => $nuevoAnticipo,
                        'a_tipopago' => $request->forma_pago ?? 'Efectivo',
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('abonos')->insert([
                        'id'            => (string) \Illuminate\Support\Str::uuid(),
                        'a_venta'       => (string) $venta->folio,
                        'venta_id'      => (string) $venta->id,
                        'a_pago'        => $nuevoAnticipo,
                        'a_fecha'       => $fechaVenta . ' ' . date('H:i:s'),
                        'a_npago'       => 1,
                        'a_cobrador'    => auth()->user()->username ?? auth()->id(),
                        'a_tipopago'    => $request->forma_pago ?? 'Efectivo',
                        'a_tipo'        => 'Anticipo',
                        'a_hora'        => now(),
                        'observaciones' => 'Pago inicial / Enganche de la venta',
                        'created_at'    => now(),
                        'updated_at'    => now(),
                    ]);
                }
            } elseif ($abonoAnticipo) {
                DB::table('abonos')->where('id', $abonoAnticipo->id)->delete();
            }

            $nuevoSaldo = max(0, $nuevoTotal - $nuevoAnticipo - floatval($abonosPosteriores));

            // Solo actualizar la próxima fecha de cobro si realmente cambiaron la fecha de primer pago
            $primerPagoAnterior = $venta->fecha_primer_pago ? Carbon::parse($venta->fecha_primer_pago)->format('Y-m-d') : null;
            $primerPagoNuevo    = $request->fecha_primer_pago ?? $primerPagoAnterior;

            $venta->cliente_id        = $request->cliente_id;
            $venta->vendedor_id       = $vendedorNuevoId;
            $venta->cobrador_id       = $request->cobrador_id ?? null;
            $venta->tipo_venta        = $request->tipo_venta;
            $venta->fecha_venta       = $fechaVenta;
            $venta->forma_pago        = $request->forma_pago ?? 'Efectivo';
            $venta->subtotal          = $nuevoTotal;
            $venta->total             = $nuevoTotal;
            $venta->anticipo          = $nuevoAnticipo;
            $venta->saldo_restante    = $nuevoSaldo;
            $venta->frecuencia_nombre = $request->frecuencia_nombre ?? 'Semanal';
            $venta->frecuencia_dias   = ($request->frecuencia_nombre === 'Quincenal') ? 15 : (($request->frecuencia_nombre === 'Mensual') ? 30 : 7);
            $venta->num_pagos         = $request->num_pagos ?? $venta->num_pagos;
            $venta->pago_cuota        = $request->cuota_pago ?? $venta->pago_cuota;
            $venta->fecha_primer_pago = $primerPagoNuevo;

            if ($primerPagoNuevo !== $primerPagoAnterior || empty($venta->fecha_proximo_pago)) {
                $venta->fecha_proximo_pago = $primerPagoNuevo;
                if (Schema::hasColumn('ventas', 'fecha_final_pago')) {
                    $venta->fecha_final_pago = $primerPagoNuevo;
                }
            }

            $venta->dia_semana        = $request->dia_semana ?? $venta->dia_semana;
            $venta->status            = ($request->tipo_venta === 'Contado' || $nuevoSaldo <= 0) ? 'Pagado' : 'Pendiente';

            $plazoPromo = $request->filled('plazo_promocion_meses') ? intval($request->plazo_promocion_meses) : null;
            $venta->plazo_promocion_meses  = ($request->tipo_venta === 'Credito' && $plazoPromo && $plazoPromo < intval($venta->num_pagos)) ? $plazoPromo : null;
            $venta->fecha_limite_promocion = $venta->plazo_promocion_meses
                ? Carbon::parse($fechaVenta)->addMonths($venta->plazo_promocion_meses)->format('Y-m-d')
                : null;
            $venta->mostrar_tabla_ticket   = $request->boolean('mostrar_tabla_ticket', true) ? 1 : 0;

            $venta->tipo_descuento = $request->input('tipo_descuento', 'solo_pronto_pago');
            $venta->descuento      = collect($request->articulos)->sum(fn($i) => floatval($i['descuento'] ?? 0));
            $venta->save();

            DB::commit();

            return response()->json([
                'status'   => 'success',
                'message'  => "¡Venta Folio #{$venta->folio} actualizada exitosamente!",
                'folio'    => $venta->folio,
                'venta_id' => $venta->id,
                'detalles' => VentaDetalle::where('venta_id', $venta->id)->pluck('id')
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Ocurrió un error al actualizar la venta: ' . $e->getMessage()
            ], 500);
        }
    }

    public function buscarClientesAjax(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $hasReferencias = Schema::hasColumn('clientes', 'referencias');

        $columnas = ['id', 'nombre', 'telefono', 'calle', 'colonia', 'ciudad'];
        if ($hasReferencias) {
            $columnas[] = 'referencias';
        }

        $clientes = DB::table('clientes')
            ->select($columnas)
            ->where('status', 'Activo')
            ->whereNull('deleted_at')
            ->when($q !== '', function ($query) use ($q, $hasReferencias) {
                $query->where(function ($sub) use ($q, $hasReferencias) {
                    $sub->where('nombre', 'like', "%{$q}%")
                        ->orWhere('telefono', 'like', "%{$q}%")
                        ->orWhere('colonia', 'like', "%{$q}%")
                        ->orWhere('ciudad', 'like', "%{$q}%");
                    if ($hasReferencias) {
                        $sub->orWhere('referencias', 'like', "%{$q}%");
                    }
                });
            })
            ->orderBy('nombre')
            ->limit(25)
            ->get();

        return response()->json($clientes);
    }
}