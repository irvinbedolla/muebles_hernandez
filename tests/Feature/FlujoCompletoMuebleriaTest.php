<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Cliente;
use App\Models\InventarioStock;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class FlujoCompletoMuebleriaTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected User $vendedor;
    protected User $cobrador;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Crear usuarios de prueba con UUIDs
        $this->admin = User::create([
            'id'        => (string) Str::uuid(),
            'username'  => 'admin_qa_' . Str::random(4),
            'email'     => 'admin_qa_' . Str::random(4) . '@test.com',
            'password'  => Hash::make('password123'),
            'role'      => 1,
            'is_active' => true,
        ]);

        $this->vendedor = User::create([
            'id'        => (string) Str::uuid(),
            'username'  => 'vendedor_qa_' . Str::random(4),
            'email'     => 'vendedor_qa_' . Str::random(4) . '@test.com',
            'password'  => Hash::make('password123'),
            'role'      => 2,
            'is_active' => true,
        ]);

        $this->cobrador = User::create([
            'id'        => (string) Str::uuid(),
            'username'  => 'cobrador_qa_' . Str::random(4),
            'email'     => 'cobrador_qa_' . Str::random(4) . '@test.com',
            'password'  => Hash::make('password123'),
            'role'      => 3,
            'is_active' => true,
        ]);
    }

    /** @test */
    public function test_1_clientes_alta_y_eliminacion_logica_no_visible_en_index()
    {
        $this->actingAs($this->admin);

        // 1. Registrar cliente vía formulario
        $nombreCliente = 'CLIENTE QA ' . strtoupper(Str::random(5));
        $response = $this->post(route('clientes.store'), [
            'nombre'   => $nombreCliente,
            'telefono' => '4431234567',
            'email'    => 'cliente_qa@test.com',
            'calle'    => 'Av. Madero 100',
            'colonia'  => 'Centro',
            'ciudad'   => 'Morelia',
            'ubicacion'=> 'https://maps.google.com/?q=19.70078,-101.18443',
            'status'   => 'Activo',
        ]);

        $response->assertRedirect(route('clientes.index'));

        $cliente = Cliente::where('nombre', $nombreCliente)->first();
        $this->assertNotNull($cliente, 'El cliente no se guardó en la base de datos.');
        $this->assertEquals(19.70078, (float) $cliente->latitud);

        // 2. Eliminar cliente (SoftDelete) y comprobar que NO aparezca en el listado ni en el buscador POS
        $this->delete(route('clientes.destroy', $cliente->id))
             ->assertRedirect(route('clientes.index'));

        $this->assertSoftDeleted('clientes', ['id' => $cliente->id]);

        $this->get(route('clientes.index', ['buscar' => $nombreCliente]))
        ->assertSee('No se encontraron registros de clientes.');

        $this->getJson(route('ventas.clientes.buscar', ['q' => $nombreCliente]))
             ->assertJsonCount(0);
    }

    /** @test */
    public function test_2_inventario_surtido_y_traspaso_a_vendedor()
    {
        $this->actingAs($this->admin);

        $nombreArt = 'SALA ESQUINERA QA ' . strtoupper(Str::random(4));
        $barras    = 'QA' . rand(100000, 999999);

        // 1. Crear artículo con 10 piezas iniciales en Almacén General
        $this->post(route('articulos.store'), [
            'nombre'        => $nombreArt,
            'marca'         => 'HERNANDEZ',
            'modelo'        => '2026',
            'barras'        => $barras,
            'pcompra'       => 4500,
            'pcontado'      => 6800,
            'pcredito'      => 8500,
            'stock_inicial' => 10,
            'stock_min'     => 2,
        ])->assertRedirect(route('articulos.index'));

        $articulo = Articulo::where('barras', $barras)->firstOrFail();

        $this->assertDatabaseHas('inventario_stock', [
            'articulo_id' => $articulo->id,
            'user_id'     => null,
            'cantidad'    => 10,
        ]);

        // 2. Surtir 5 piezas más al Almacén General
        $this->post(route('articulos.surtir'), [
            'articulo_id'   => $articulo->id,
            'cantidad_suma' => 5,
            'motivo'        => 'Compra proveedor QA',
        ])->assertRedirect();

        $this->assertDatabaseHas('inventario_stock', [
            'articulo_id' => $articulo->id,
            'user_id'     => null,
            'cantidad'    => 15,
        ]);

        // 3. Traspasar 4 piezas de Almacén General al Vendedor
        $this->post(route('articulos.traspaso.store'), [
            'articulo_id'   => $articulo->id,
            'origen'        => 'almacen',
            'destino'       => $this->vendedor->id,
            'cantidad'      => 4,
            'observaciones' => 'Asignación ruta QA',
        ])->assertRedirect(route('articulos.index'));

        // Almacén debe quedar en 11 y Vendedor en 4
        $this->assertDatabaseHas('inventario_stock', [
            'articulo_id' => $articulo->id,
            'user_id'     => null,
            'cantidad'    => 11,
        ]);
        $this->assertDatabaseHas('inventario_stock', [
            'articulo_id' => $articulo->id,
            'user_id'     => $this->vendedor->id,
            'cantidad'    => 4,
        ]);
    }

    /** @test */
    public function test_3_venta_credito_candado_duplicados_y_ciclo_de_abonos()
    {
        $this->actingAs($this->admin);

        // Preparar cliente, artículo y stock del vendedor
        $cliente = Cliente::create([
            'id'     => (string) Str::uuid(),
            'nombre' => 'CLIENTE VENTA QA ' . strtoupper(Str::random(4)),
            'status' => 'Activo',
        ]);

        $articulo = Articulo::create([
            'id'         => (string) Str::uuid(),
            'nombre'     => 'COMEDOR 6 SILLAS QA',
            'pcompra'    => 3000,
            'pcontado'   => 4500,
            'pcredito'   => 5000,
            'porcentaje' => 66.67,
            'stock_min'  => 1,
        ]);

        InventarioStock::create([
            'id'          => (string) Str::uuid(),
            'articulo_id' => $articulo->id,
            'user_id'     => $this->vendedor->id,
            'cantidad'    => 3,
        ]);

        $payloadVenta = [
            'cliente_id'        => $cliente->id,
            'vendedor_id'       => $this->vendedor->id,
            'cobrador_id'       => $this->cobrador->id,
            'tipo_venta'        => 'Credito',
            'fecha_venta'       => date('Y-m-d'),
            'forma_pago'        => 'Efectivo',
            'subtotal'          => 5000,
            'total'             => 5000,
            'anticipo'          => 1000,
            'frecuencia_nombre' => 'Semanal',
            'num_pagos'         => 8,
            'cuota_pago'        => 500,
            'fecha_primer_pago' => date('Y-m-d', strtotime('+7 days')),
            'dia_semana'        => 'Miércoles',
            'articulos'         => [
                [
                    'id'              => $articulo->id,
                    'cantidad'        => 1,
                    'precio_unitario' => 5000,
                    'descuento'       => 0,
                    'subtotal'        => 5000,
                ]
            ],
        ];

        // 1. Registrar venta a crédito con $1,000 de anticipo -> Saldo esperado: $4,000
        $resVenta = $this->postJson(route('ventas.store'), $payloadVenta);
        $resVenta->assertStatus(200)->assertJson(['status' => 'success']);

        $ventaId = $resVenta->json('venta_id');
        $venta   = Venta::findOrFail($ventaId);

        $this->assertEquals('Pendiente', $venta->status);
        $this->assertEquals(4000.00, (float) $venta->saldo_restante);

        // Verificar descuento de inventario (3 -> 2)
        $this->assertDatabaseHas('inventario_stock', [
            'articulo_id' => $articulo->id,
            'user_id'     => $this->vendedor->id,
            'cantidad'    => 2,
        ]);

        // 2. Probar candado anti-duplicados (mismo cliente, misma fecha, mismo artículo)
        $this->postJson(route('ventas.store'), $payloadVenta)
             ->assertStatus(422)
             ->assertJson(['status' => 'error']);

        // 3. Registrar primer abono regular de $1,500 (Saldo baja de $4,000 a $2,500)
        $this->postJson(route('abonos.store'), [
            'id'             => $venta->id,
            'abono'          => 1500,
            'fecha'          => date('Y-m-d'),
            'fpago'          => 'Efectivo',
            'tipo'           => 1,
            'tipo_reagendar' => 'auto',
            'npago'          => 2,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->assertDatabaseHas('ventas', [
            'id'             => $venta->id,
            'saldo_restante' => 2500.00,
            'status'         => 'Pendiente',
        ]);

        // 4. Liquidar el saldo restante ($2,500) con tipo = 2
        $this->postJson(route('abonos.store'), [
            'id'    => $venta->id,
            'abono' => 2500,
            'fecha' => date('Y-m-d'),
            'fpago' => 'Efectivo',
            'tipo'  => 2,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->assertDatabaseHas('ventas', [
            'id'             => $venta->id,
            'saldo_restante' => 0.00,
            'status'         => 'Pagado',
        ]);
    }

    /** @test */
    public function test_4_gastos_y_prestamos_con_abono()
    {
        $this->actingAs($this->admin);

        // 1. Registrar gasto operativo (línea 274)
        $this->postJson(route('gastos.store'), [
            'descripcion' => 'Gasolina camioneta reparto QA',
            'costo'       => 450.50,
            'fecha'       => date('Y-m-d'),
        ])->assertStatus(200)->assertJson(['success' => true]);

        // 2. Registrar préstamo a cobrador y abonarle
        $this->postJson(route('gastos.prestamos.store'), [
            'descripcion' => 'Préstamo nómina QA',
            'monto'       => 1200.00,
            'fecha'       => date('Y-m-d'),
            'user_id'     => $this->cobrador->id,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $prestamo = DB::table('prestamos')
            ->where('descripcion', 'Préstamo nómina QA')
            ->first();

        $this->assertNotNull($prestamo);

        $this->postJson(route('gastos.prestamos.abonar'), [
            'prestamo_id' => $prestamo->id,
            'monto_abono' => 400.00,
            'fecha_abono' => date('Y-m-d'),
        ])->assertStatus(200)->assertJson(['success' => true]);
    }
}