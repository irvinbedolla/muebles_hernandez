<?php

use App\Http\Controllers\AbonoController;
use App\Http\Controllers\ArticuloController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CierreController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GastoController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RutaCobroController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\VentaPdfController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\ImpersonateController;

// Rutas Públicas (Login)
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Ticket y Boleta Públicos (para compartir enlace directo al cliente)
Route::get('/ventas/{id}/pdf-ticket', [VentaPdfController::class, 'ticket'])->name('ventas.pdf.ticket');
Route::get('/ventas/{id}/pdf-boleta/{detalleId}', [VentaPdfController::class, 'boleta'])->name('ventas.pdf.boleta');
Route::get('/ventas/{id}/pdf-boleta-pc/{detalleId}', [VentaPdfController::class, 'boletaPC'])->name('ventas.pdf.boleta_pc');
Route::get('/ventas/{id}/pdf-boleta-movil/{detalleId}', [VentaPdfController::class, 'boletaMovil'])->name('ventas.pdf.boleta_movil');

Route::middleware(['auth'])->group(function () {

    // 1. SIEMPRE PRIMERO la ruta fija 'leave' (fuera de middleware de admin)
    Route::post('/impersonate/leave', [ImpersonateController::class, 'leave'])
        ->name('impersonate.leave');

    // 2. DESPUÉS la ruta dinámica con parámetro '{user}'
    Route::post('/impersonate/{user}', [ImpersonateController::class, 'start'])
        ->name('impersonate.start');

    Route::get('/', [DashboardController::class, 'index']);
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::put('/profile/password', [AuthController::class, 'updatePassword'])->name('profile.password');

    // Catálogos y Administración
    Route::resource('roles', RoleController::class)->except(['show']);
    Route::resource('users', UserController::class)->except(['show']);
    Route::resource('clientes', ClienteController::class)->except(['show']);
    Route::resource('articulos', ArticuloController::class)->except(['show']);

    // Inventario, Traspasos y Kardex
    Route::get('/inventario/traspaso', [ArticuloController::class, 'traspasoForm'])->name('articulos.traspaso');
    Route::post('/inventario/traspaso', [ArticuloController::class, 'procesarTraspaso'])->name('articulos.traspaso.store');
    Route::get('/inventario/kardex', [ArticuloController::class, 'kardex'])->name('articulos.kardex');
    Route::post('/inventario/surtir-almacen', [ArticuloController::class, 'surtirAlmacen'])->name('articulos.surtir');
    Route::get('/inventario/bajo-stock', [ArticuloController::class, 'bajoStock'])->name('articulos.bajo_stock');

    // Ventas y POS (Rutas fijas PRIMERO, rutas con {id}/{venta} DESPUÉS)
    Route::get('/ventas', [VentaController::class, 'index'])->name('ventas.index');
    Route::get('/ventas/pos', [VentaController::class, 'pos'])->name('ventas.pos');
    Route::post('/ventas', [VentaController::class, 'store'])->name('ventas.store');
    Route::get('/ventas/clientes/buscar', [VentaController::class, 'buscarClientesAjax'])->name('ventas.clientes.buscar');
    Route::post('/ventas/clientes/ajax-store', [VentaController::class, 'storeClienteAjax'])->name('ventas.clientes.storeAjax');
    Route::post('/ventas/detalles/{id}/update-serie', [VentaController::class, 'updateNumeroSerie'])->name('ventas.detalles.update_serie');

    Route::get('/ventas/{venta}', [VentaController::class, 'show'])->name('ventas.show');
    Route::get('/ventas/{id}/editar', [VentaController::class, 'edit'])->name('ventas.edit');
    Route::put('/ventas/{id}', [VentaController::class, 'update'])->name('ventas.update');
    Route::put('/ventas/{venta}/status', [VentaController::class, 'updateStatus'])->name('ventas.update_status');
    Route::post('/ventas/{id}/cambiar-estatus', [VentaController::class, 'cambiarEstatusStatus'])->name('ventas.cambiar_estatus');
    Route::get('/ventas/{id}/continuar', [VentaController::class, 'continuarPOS'])->name('ventas.continuar');
    Route::patch('/ventas/{id}/pendiente', [VentaController::class, 'pasarAPendiente'])->name('ventas.pendiente');
    Route::delete('/ventas/{id}/descartar', [VentaController::class, 'descartar'])->name('ventas.descartar');
    Route::get('/ventas/{id}/detalles-ajax', [VentaController::class, 'getDetallesAjax'])->name('ventas.detalles.ajax');
    Route::get('/ventas/{id}/historial-ajax', [VentaController::class, 'getHistorialAjax'])->name('ventas.historial.ajax');
    Route::get('/ventas/{venta}/inventario-vendedor', [VentaController::class, 'obtenerInventarioVendedorAjax'])->name('ventas.inventario_vendedor');
    Route::post('/ventas/{venta}/cambiar-articulo', [VentaController::class, 'cambiarArticuloVenta'])->name('ventas.cambiar_articulo');

   
    // Cobranza Móvil (Offline IndexedDB) y Agenda de Rutas
    Route::get('/cobrador/mi-ruta', [RutaCobroController::class, 'miRutaCobrador'])->name('cobrador.mi_ruta');
    Route::post('/api/cobrador/sincronizar-abonos', [RutaCobroController::class, 'sincronizarAbonosOffline'])->name('cobrador.sincronizar');
    Route::get('/rutas', [RutaCobroController::class, 'index'])->name('rutas.index');
    Route::post('/rutas/reagendar-masivo', [RutaCobroController::class, 'reagendarMasivo'])->name('rutas.reagendarMasivo');
    Route::post('/rutas/{venta}/reagendar', [RutaCobroController::class, 'reagendar'])->name('rutas.reagendar');
    Route::post('/rutas/{venta}/asignar-cobrador', [RutaCobroController::class, 'asignarCobrador'])->name('rutas.asignar_cobrador');

    // Abonos y Modales AJAX
    Route::get('/abonos', [AbonoController::class, 'index'])->name('abonos.index');
    Route::get('/abonos-buscar-ajax', [AbonoController::class, 'buscarVentasAjax'])->name('abonos.buscar.ajax');
    Route::post('/abonos/store', [AbonoController::class, 'store'])->name('abonos.store');
    Route::post('/abonos/cambiar-cobrador', [AbonoController::class, 'cambiarCobrador'])->name('abonos.cambiarCobrador');
    Route::post('/abonos/guardar-notas', [AbonoController::class, 'guardarNotas'])->name('abonos.guardarNotas');
    Route::post('/abonos/notas', [AbonoController::class, 'guardarNotas'])->name('abonos.notas.store');
    Route::post('/abonos/actualizar-telefono', [AbonoController::class, 'actualizarTelefono'])->name('abonos.telefono.update');
    Route::post('/abonos/fijar-gps', [AbonoController::class, 'fijarGps'])->name('abonos.gps.store');
    Route::post('/abonos/subir-evidencia', [AbonoController::class, 'subirEvidencia'])->name('abonos.evidencia.store');
    Route::post('/abonos/reagendar', [AbonoController::class, 'reagendarVisita'])->name('abonos.reagendar.store');
    Route::post('/abonos/descuento', [AbonoController::class, 'aplicarDescuento'])->name('abonos.descuento.store');
    Route::post('/abonos/reasignar-cobrador', [AbonoController::class, 'reasignarCobrador'])->name('abonos.cobrador.update');
    Route::get('/abonos/{id}', [AbonoController::class, 'show'])->name('abonos.show');
    Route::delete('/abonos/{id}', [VentaController::class, 'destroy'])->name('abonos.destroy');

    // Cierres y Reportes
    Route::get('/cierres', [CierreController::class, 'index'])->name('cierres.index');
    Route::get('/cierres/reporte-pdf', [CierreController::class, 'generarPdf'])->name('cierres.pdf');
    Route::get('/cierres/ejecutivo', [CierreController::class, 'generarPdfEjecutivo'])->name('cierres.ejecutivo');

    Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
    Route::get('/reportes/buscar-cliente-ajax', [ReporteController::class, 'buscarClienteAjax'])->name('reportes.cliente.ajax');
    Route::get('/reportes/obtener-datos', [ReporteController::class, 'obtenerDatosReporte'])->name('reportes.datos');
    Route::get('/reportes/exportar-pdf', [ReporteController::class, 'exportarPdf'])->name('reportes.exportar.pdf');

    // Gastos Operativos y Préstamos
    Route::get('/gastos', [GastoController::class, 'index'])->name('gastos.index');
    Route::post('/gastos/store', [GastoController::class, 'storeGasto'])->name('gastos.store');
    Route::get('/gastos/consultar-ajax', [GastoController::class, 'consultarGastosAjax'])->name('gastos.consultar.ajax');
    Route::get('/gastos/prestamos-ajax', [GastoController::class, 'obtenerPrestamosAjax'])->name('gastos.prestamos.ajax');
    Route::post('/gastos/prestamos/store', [GastoController::class, 'storePrestamo'])->name('gastos.prestamos.store');
    Route::post('/gastos/prestamos/abonar', [GastoController::class, 'abonarPrestamo'])->name('gastos.prestamos.abonar');
    Route::get('/gastos/prestamos/historial/{id}', [GastoController::class, 'historialAbonosPrestamo'])->name('gastos.prestamos.historial');
    Route::delete('/gastos/eliminar', [GastoController::class, 'eliminarRegistro'])->name('gastos.eliminar');

    Route::get('/rutas/{ruta}/ordenar', [RutaCobroController::class, 'ordenar'])->name('rutas.ordenar');
    Route::post('/rutas/{ruta}/ordenar', [RutaCobroController::class, 'guardarOrden'])->name('rutas.guardarOrden');
    Route::get('/rutas/ordenar-agenda', [RutaCobroController::class, 'ordenarAgenda'])->name('rutas.ordenarAgenda');

    Route::get('/ver-archivo/{path}', function ($path) {
        $path = ltrim($path, '/');

        // Evitar traversal de directorios (../)
        if (str_contains($path, '..')) {
            abort(403);
        }

        $rutaReal = storage_path('app/public/' . $path);

        if (!file_exists($rutaReal)) {
            // Respaldo por si quedó en storage/app/
            $rutaAlterna = storage_path('app/' . $path);
            if (file_exists($rutaAlterna)) {
                $rutaReal = $rutaAlterna;
            } else {
                abort(404);
            }
        }

        return response()->file($rutaReal);
    })->where('path', '.*')->name('archivo.ver');

    Route::delete('/abonos/evidencia/{id}', [AbonoController::class, 'eliminarEvidencia'])->name('abonos.evidencia.destroy');
    Route::post('/abonos/liquidar-promocion', [AbonoController::class, 'liquidarConPromocion'])->name('abonos.liquidar_promocion');
    
});