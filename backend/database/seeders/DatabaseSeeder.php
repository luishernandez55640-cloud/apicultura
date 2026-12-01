<?php

namespace Database\Seeders;

use App\Models\Alimentacion;
use App\Models\Apiario;
use App\Models\CatalogoInsumo;
use App\Models\Cliente;
use App\Models\Colmena;
use App\Models\Cosecha;
use App\Models\Gasto;
use App\Models\Inspeccion;
use App\Models\Inventario;
use App\Models\Proveedor;
use App\Models\Tratamiento;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Usuarios / Empleados (3 roles exactos de RG-01)
        $admin = User::create([
            'nombre' => 'Luis Antonio Hernández',
            'telefono' => '442-100-2001',
            'usuario' => 'admin',
            'email' => 'admin@apiariosdelvalle.mx',
            'password' => 'Admin1234!',
            'rol' => User::ROL_ADMIN,
            'estado' => 'Activo',
            'aviso_privacidad_aceptado_at' => now(),
        ]);

        $apicultor = User::create([
            'nombre' => 'Carlos Méndez Rivera',
            'telefono' => '442-100-2002',
            'usuario' => 'apicultor',
            'email' => 'campo@apiariosdelvalle.mx',
            'password' => 'Campo1234!',
            'rol' => User::ROL_APICULTOR,
            'estado' => 'Activo',
            'aviso_privacidad_aceptado_at' => now(),
        ]);

        $vendedor = User::create([
            'nombre' => 'María Fernanda López',
            'telefono' => '442-100-2003',
            'usuario' => 'vendedor',
            'email' => 'ventas@apiariosdelvalle.mx',
            'password' => 'Ventas1234!',
            'rol' => User::ROL_VENDEDOR,
            'estado' => 'Activo',
            'aviso_privacidad_aceptado_at' => now(),
        ]);

        // 2. Apiarios (RF-01)
        $apiarioNorte = Apiario::create([
            'nombre' => 'Apiario Sierra Alta',
            'ubicacion' => '20.7214, -100.3892 - Ejido El Paraíso, Qro.',
            'latitud' => 20.7214,
            'longitud' => -100.3892,
            'capacidad_maxima' => 25,
            'flora_predominante' => 'Mezquite y Huizache',
            'estado' => 'Activo',
        ]);

        $apiarioSur = Apiario::create([
            'nombre' => 'Apiario Valle Florido',
            'ubicacion' => '20.5110, -100.2518 - Huimilpan, Qro.',
            'latitud' => 20.5110,
            'longitud' => -100.2518,
            'capacidad_maxima' => 15,
            'flora_predominante' => 'Multiflora y Aceitilla',
            'estado' => 'Activo',
        ]);

        // 3. Colmenas (RN-01, RN-02, RN-04)
        $colmena1 = Colmena::create([
            'numero_colmena' => 'SA-01',
            'id_apiario' => $apiarioNorte->id,
            'genetica_reina' => 'Italiana',
            'anio_reina' => 2025,
            'estado' => 'Activa',
            'ultimo_tratamiento_varroa_at' => Carbon::today()->subDays(12)->toDateString(),
            'estado_sanitario' => 'Sana',
        ]);

        // Triggers RN-02 alert (> 30 days without Varroa treatment)
        $colmena2 = Colmena::create([
            'numero_colmena' => 'SA-02',
            'id_apiario' => $apiarioNorte->id,
            'genetica_reina' => 'Cárnica',
            'anio_reina' => 2024,
            'estado' => 'Activa',
            'ultimo_tratamiento_varroa_at' => Carbon::today()->subDays(45)->toDateString(),
            'estado_sanitario' => 'Alerta Varroa',
        ]);

        $colmena3 = Colmena::create([
            'numero_colmena' => 'VF-01',
            'id_apiario' => $apiarioSur->id,
            'genetica_reina' => 'Italiana',
            'anio_reina' => 2025,
            'estado' => 'Activa',
            'ultimo_tratamiento_varroa_at' => Carbon::today()->subDays(38)->toDateString(),
            'estado_sanitario' => 'Alerta Varroa',
        ]);

        // 4. Inspecciones (RF-02)
        Inspeccion::create([
            'id_colmena' => $colmena1->id,
            'user_id' => $apicultor->id,
            'fecha' => Carbon::today()->subDays(3)->toDateString(),
            'cuadros_cria' => 6,
            'cuadros_miel' => 4,
            'presencia_reina' => true,
            'estado_general' => 'Fuerte',
            'observaciones' => 'Excelente postura de reina y buena reserva de polen.',
        ]);

        Inspeccion::create([
            'id_colmena' => $colmena2->id,
            'user_id' => $apicultor->id,
            'fecha' => Carbon::today()->subDays(2)->toDateString(),
            'cuadros_cria' => 3,
            'cuadros_miel' => 2,
            'presencia_reina' => true,
            'estado_general' => 'Regular',
            'observaciones' => 'Se observa ligera carga de Varroa; programar tratamiento.',
        ]);

        // 5. Tratamientos (RF-03)
        Tratamiento::create([
            'id_colmena' => $colmena1->id,
            'user_id' => $apicultor->id,
            'enfermedad' => 'Varroa',
            'medicamento' => 'Ácido Oxálico 3.5%',
            'fecha_aplicacion' => Carbon::today()->subDays(12)->toDateString(),
            'fecha_retiro' => Carbon::today()->subDays(5)->toDateString(),
            'observaciones' => 'Aplicación preventiva por goteo.',
        ]);

        // 6. Catálogo de Insumos e Inventario (RF-04, RN-03)
        $articulos = [
            ['nombre' => 'Miel Multiflora 1kg', 'categoria' => 'Producto Terminado', 'unidad_medida' => 'Frasco 1kg', 'precio_referencia' => 180.00, 'cant' => 85, 'min' => 20],
            ['nombre' => 'Polen Seco 250g', 'categoria' => 'Producto Terminado', 'unidad_medida' => 'Bolsa 250g', 'precio_referencia' => 140.00, 'cant' => 12, 'min' => 15], // Critical stock!
            ['nombre' => 'Propóleo Tintura 30ml', 'categoria' => 'Producto Terminado', 'unidad_medida' => 'Gotero 30ml', 'precio_referencia' => 120.00, 'cant' => 30, 'min' => 10],
            ['nombre' => 'Azúcar Estándar', 'categoria' => 'Insumo', 'unidad_medida' => 'Kg', 'precio_referencia' => 28.00, 'cant' => 18, 'min' => 25], // Critical stock!
            ['nombre' => 'Cera Estampada Langstroth', 'categoria' => 'Material', 'unidad_medida' => 'Lámina', 'precio_referencia' => 35.00, 'cant' => 120, 'min' => 30],
        ];

        $catalogoIds = [];
        foreach ($articulos as $item) {
            $art = CatalogoInsumo::create([
                'nombre' => $item['nombre'],
                'categoria' => $item['categoria'],
                'unidad_medida' => $item['unidad_medida'],
                'precio_referencia' => $item['precio_referencia'],
            ]);
            $catalogoIds[] = $art->id;

            Inventario::create([
                'id_articulo' => $art->id,
                'cantidad_disponible' => $item['cant'],
                'stock_minimo' => $item['min'],
                'alerta_stock' => $item['cant'] <= $item['min'],
            ]);
        }

        // 7. Clientes y Ventas (RF-05)
        $cliente1 = Cliente::create([
            'nombre' => 'Tienda Naturista El Girasol',
            'telefono' => '442-310-5500',
            'direccion' => 'Av. Universidad 210, Centro, Qro.',
            'tipo_cliente' => 'Tiendas naturistas',
            'consentimiento_privacidad' => true,
        ]);

        $cliente2 = Cliente::create([
            'nombre' => 'Distribuidora Orgánica del Bajío',
            'telefono' => '442-488-9012',
            'direccion' => 'Parque Industrial Bernardo Quintana, Nave 4',
            'tipo_cliente' => 'Mayoristas',
            'consentimiento_privacidad' => true,
        ]);

        $venta = Venta::create([
            'id_cliente' => $cliente1->id,
            'user_id' => $vendedor->id,
            'fecha' => Carbon::today()->subDays(1)->toDateString(),
            'total' => 1800.00,
            'estado_pagos' => 'Pagado',
        ]);

        VentaDetalle::create([
            'id_venta' => $venta->id,
            'id_articulo' => $catalogoIds[0],
            'cantidad' => 10,
            'precio_unitario' => 180.00,
            'subtotal' => 1800.00,
        ]);

        // 8. Alimentación
        Alimentacion::create([
            'id_apiario' => $apiarioNorte->id,
            'id_colmena' => $colmena2->id,
            'user_id' => $apicultor->id,
            'fecha' => Carbon::today()->subDays(4)->toDateString(),
            'tipo' => 'Jarabe',
            'cantidad' => 4.5,
            'unidad' => 'Litros',
            'observaciones' => 'Jarabe estimulante 1:1 para fortalecer cámara de cría.',
        ]);

        // 9. Cosechas (RN-05 + datos comparativos para gráfica)
        $cosechasSeed = [
            [$apiarioNorte->id, 'Miel', 145.5, 'Primavera 2026', 60],
            [$apiarioSur->id, 'Miel', 98.0, 'Primavera 2026', 58],
            [$apiarioNorte->id, 'Polen', 18.5, 'Verano 2026', 30],
            [$apiarioNorte->id, 'Miel', 190.0, 'Otoño 2026', 10],
            [$apiarioSur->id, 'Miel', 132.0, 'Otoño 2026', 8],
        ];
        foreach ($cosechasSeed as [$apiarioId, $prod, $kg, $temp, $daysAgo]) {
            Cosecha::create([
                'id_apiario' => $apiarioId,
                'user_id' => $apicultor->id,
                'fecha' => Carbon::today()->subDays($daysAgo)->toDateString(),
                'producto' => $prod,
                'cantidad_kg' => $kg,
                'temporada' => $temp,
            ]);
        }

        // 10. Proveedores
        Proveedor::create([
            'empresa' => 'Maderas y Cajas Apícolas del Centro',
            'telefono' => '442-220-1144',
            'correo' => 'ventas@cajasapicolas.mx',
            'direccion' => 'Carretera a Celaya Km 12',
            'tipo_insumo' => 'Cajas',
        ]);

        Proveedor::create([
            'empresa' => 'Laboratorios VetBee México',
            'telefono' => '55-5123-8899',
            'correo' => 'contacto@vetbee.mx',
            'direccion' => 'Av. Insurgentes Sur 1400, CDMX',
            'tipo_insumo' => 'Medicamentos',
        ]);

        // 11. Gastos Operativos
        Gasto::create([
            'user_id' => $admin->id,
            'concepto' => 'Combustible camioneta reparto a Sierra Alta',
            'categoria' => 'Combustible',
            'monto' => 1450.00,
            'fecha' => Carbon::today()->subDays(5)->toDateString(),
        ]);

        Gasto::create([
            'user_id' => $admin->id,
            'concepto' => 'Compra de 200 frascos de vidrio 1kg con tapa twist-off',
            'categoria' => 'Envases',
            'monto' => 2800.00,
            'fecha' => Carbon::today()->subDays(2)->toDateString(),
        ]);
    }
}
