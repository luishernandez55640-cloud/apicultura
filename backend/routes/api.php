<?php

use App\Http\Controllers\Api\AlimentacionController;
use App\Http\Controllers\Api\ApiarioController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\CatalogoInsumoController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\ColmenaController;
use App\Http\Controllers\Api\CosechaController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\GastoController;
use App\Http\Controllers\Api\ImportarExcelController;
use App\Http\Controllers\Api\InspeccionController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\MedicamentoController;
use App\Http\Controllers\Api\PagoController;
use App\Http\Controllers\Api\PrivacidadArcoController;
use App\Http\Controllers\Api\ProveedorController;
use App\Http\Controllers\Api\ReinaController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\TratamientoController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VentaController;
use Illuminate\Support\Facades\Route;

// Public endpoints (Auth + Password Recovery + LFPDPPP Privacy Notice & ARCO intake)
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/auth/lookup-account', [AuthController::class, 'lookupAccount'])->middleware(['throttle:login', 'throttle:account-lookup']);
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware(['throttle:login', 'throttle:account-lookup']);
Route::post('/auth/verify-reset-code', [AuthController::class, 'verifyResetCode'])->middleware(['throttle:login', 'throttle:account-lookup']);
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware(['throttle:login', 'throttle:account-lookup']);
Route::get('/privacidad/aviso', [PrivacidadArcoController::class, 'avisoPrivacidad']);
Route::post('/privacidad/arco', [PrivacidadArcoController::class, 'crearSolicitudArco'])->middleware('throttle:arco-public');
// Webhook oficial de pasarela bancaria (verificado por firma criptográfica HMAC-SHA256)
Route::post('/webhooks/mercadopago', [PagoController::class, 'webhookMercadoPago'])->middleware('throttle:api');

// Protected API routes (RG-01: JWT + RBAC + Rate Limiting)
Route::middleware(['jwt.auth', 'throttle:api'])->group(function () {
    // Session endpoints (all authenticated roles)
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/aceptar-privacidad', [AuthController::class, 'aceptarPrivacidad']);

    // Dashboard (all roles, scoped metrics inside controller)
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Field & Production Modules: Administrador + Apicultor de campo
    Route::middleware('role:Administrador,Apicultor de campo')->group(function () {
        // RF-01: Apiarios y Colmenas
        Route::get('/apiarios', [ApiarioController::class, 'index']);
        Route::post('/apiarios', [ApiarioController::class, 'store']);
        Route::get('/apiarios/{id}', [ApiarioController::class, 'show']);
        Route::put('/apiarios/{apiario}', [ApiarioController::class, 'update']);
        Route::delete('/apiarios/{id}', [ApiarioController::class, 'destroy'])->middleware('role:Administrador');

        Route::get('/colmenas', [ColmenaController::class, 'index']);
        Route::post('/colmenas', [ColmenaController::class, 'store']);
        Route::put('/colmenas/{id}', [ColmenaController::class, 'update']);
        Route::delete('/colmenas/{id}', [ColmenaController::class, 'destroy'])->middleware('role:Administrador');

        // Control e Historial de Reinas (RN-04)
        Route::get('/reinas', [ReinaController::class, 'index']);
        Route::post('/reinas', [ReinaController::class, 'store']);
        Route::put('/reinas/{id}', [ReinaController::class, 'update']);
        Route::patch('/reinas/{id}/estado', [ReinaController::class, 'updateEstado']);
        Route::delete('/reinas/{id}', [ReinaController::class, 'destroy'])->middleware('role:Administrador');

        // RF-02: Inspecciones de campo
        Route::get('/inspecciones', [InspeccionController::class, 'index']);
        Route::post('/inspecciones', [InspeccionController::class, 'store']);
        Route::put('/inspecciones/{id}', [InspeccionController::class, 'update']);
        Route::delete('/inspecciones/{id}', [InspeccionController::class, 'destroy'])->middleware('role:Administrador');

        // Catálogo Veterinario de Medicamentos (SENASICA)
        Route::get('/medicamentos', [MedicamentoController::class, 'index']);
        Route::post('/medicamentos', [MedicamentoController::class, 'store']);
        Route::put('/medicamentos/{id}', [MedicamentoController::class, 'update']);
        Route::delete('/medicamentos/{id}', [MedicamentoController::class, 'destroy'])->middleware('role:Administrador');

        // RF-03: Sanidad y Tratamientos
        Route::get('/tratamientos', [TratamientoController::class, 'index']);
        Route::post('/tratamientos', [TratamientoController::class, 'store']);
        Route::put('/tratamientos/{id}', [TratamientoController::class, 'update']);
        Route::delete('/tratamientos/{id}', [TratamientoController::class, 'destroy'])->middleware('role:Administrador');
        Route::get('/alertas_sanitarias', [TratamientoController::class, 'alertasSanitarias']);

        // Alimentación
        Route::get('/alimentaciones', [AlimentacionController::class, 'index']);
        Route::post('/alimentaciones', [AlimentacionController::class, 'store']);
        Route::put('/alimentaciones/{id}', [AlimentacionController::class, 'update']);
        Route::delete('/alimentaciones/{id}', [AlimentacionController::class, 'destroy'])->middleware('role:Administrador');

        // Cosechas y Producción (RN-05)
        Route::get('/cosechas', [CosechaController::class, 'index']);
        Route::post('/cosechas', [CosechaController::class, 'store']);
        Route::delete('/cosechas/{id}', [CosechaController::class, 'destroy'])->middleware('role:Administrador');
        Route::get('/cosechas/rendimiento', [CosechaController::class, 'rendimiento']);

        // Reportes FPDF y PhpSpreadsheet (Operación - PDF y Excel, protegidos con throttle:reports)
        Route::middleware('throttle:reports')->group(function () {
            Route::get('/reportes/pdf/apiarios', [ReporteController::class, 'pdfApiarios']);
            Route::get('/reportes/excel/apiarios', [ReporteController::class, 'excelApiarios']);
            Route::get('/reportes/pdf/sanidad', [ReporteController::class, 'pdfSanidad']);
            Route::get('/reportes/excel/sanidad', [ReporteController::class, 'excelSanidad']);
            Route::get('/reportes/pdf/cosechas', [ReporteController::class, 'pdfCosechas']);
            Route::get('/reportes/excel/cosechas', [ReporteController::class, 'excelCosechas']);
            Route::get('/reportes/pdf/reinas', [ReporteController::class, 'pdfReinas']);
            Route::get('/reportes/excel/reinas', [ReporteController::class, 'excelReinas']);
        });
    });

    // Plantillas Excel descargables para roles autenticados
    Route::get('/importar/plantilla/{modulo}', [ImportarExcelController::class, 'plantilla'])->middleware('throttle:reports');

    // Inventory & Catalog: Read for all roles (Vendedor needs products for sales), write for Admin + Apicultor
    Route::get('/catalogo-insumos', [CatalogoInsumoController::class, 'index']);
    Route::get('/inventario', [InventarioController::class, 'index']);
    Route::get('/reportes/pdf/inventario', [ReporteController::class, 'pdfInventario'])->middleware('throttle:reports');
    Route::get('/reportes/excel/inventario', [ReporteController::class, 'excelInventario'])->middleware('throttle:reports');
    Route::middleware('role:Administrador,Apicultor de campo')->group(function () {
        Route::post('/catalogo-insumos', [CatalogoInsumoController::class, 'store']);
        Route::put('/catalogo-insumos/{id}', [CatalogoInsumoController::class, 'update']);
        Route::delete('/catalogo-insumos/{id}', [CatalogoInsumoController::class, 'destroy'])->middleware('role:Administrador');
        Route::put('/inventario/{id}', [InventarioController::class, 'update']);
        Route::post('/importar/{modulo}', [ImportarExcelController::class, 'importar'])
            ->whereIn('modulo', ['apiarios', 'colmenas', 'catalogo'])
            ->middleware('throttle:reports');
    });

    // Commercial Modules (RF-05): Administrador + Vendedor
    Route::middleware('role:Administrador,Vendedor')->group(function () {
        Route::get('/clientes', [ClienteController::class, 'index']);
        Route::post('/clientes', [ClienteController::class, 'store']);
        Route::put('/clientes/{id}', [ClienteController::class, 'update']);
        Route::delete('/clientes/{id}', [ClienteController::class, 'destroy'])->middleware('role:Administrador');

        Route::get('/ventas', [VentaController::class, 'index']);
        Route::post('/ventas', [VentaController::class, 'store']);
        Route::patch('/ventas/{id}/estado', [VentaController::class, 'updateEstado']);
        Route::delete('/ventas/{id}', [VentaController::class, 'destroy'])->middleware('role:Administrador');

        Route::middleware('throttle:reports')->group(function () {
            Route::get('/reportes/pdf/ventas', [ReporteController::class, 'pdfVentas']);
            Route::get('/reportes/excel/ventas', [ReporteController::class, 'excelVentas']);
            Route::get('/reportes/pdf/clientes', [ReporteController::class, 'pdfClientes']);
            Route::get('/reportes/excel/clientes', [ReporteController::class, 'excelClientes']);
            Route::post('/importar/clientes', [ImportarExcelController::class, 'importar'])->defaults('modulo', 'clientes');
            Route::get('/pagos/ventas/{id}/ficha-spei-pdf', [PagoController::class, 'fichaSpeiPdf']);
            Route::get('/pagos/ventas/{id}/comprobante-fiscal-pdf', [PagoController::class, 'comprobanteFiscalPdf']);
        });

        // Pagos Bancarios Oficiales (Multi-Banco SPEI + Pasarela Mercado Pago)
        Route::get('/pagos/config', [PagoController::class, 'config']);
        Route::post('/pagos/cuentas', [PagoController::class, 'storeCuenta'])->middleware('role:Administrador');
        Route::delete('/pagos/cuentas/{id}', [PagoController::class, 'destroyCuenta'])->middleware('role:Administrador');
        Route::get('/pagos/ventas/{id}/ficha-spei', [PagoController::class, 'fichaSpei']);
        Route::get('/pagos/ventas/{id}/estado', [PagoController::class, 'estadoPago']);
        Route::post('/pagos/ventas/{id}/checkout-online', [PagoController::class, 'checkoutOnline']);
    });

    // Administrative Modules: Administrador ONLY
    Route::middleware('role:Administrador')->group(function () {
        Route::get('/proveedores', [ProveedorController::class, 'index']);
        Route::post('/proveedores', [ProveedorController::class, 'store']);
        Route::put('/proveedores/{id}', [ProveedorController::class, 'update']);
        Route::delete('/proveedores/{id}', [ProveedorController::class, 'destroy']);
        Route::get('/gastos', [GastoController::class, 'index']);
        Route::post('/gastos', [GastoController::class, 'store']);
        Route::put('/gastos/{id}', [GastoController::class, 'update']);
        Route::delete('/gastos/{id}', [GastoController::class, 'destroy']);

        Route::get('/usuarios', [UsuarioController::class, 'index']);
        Route::post('/usuarios', [UsuarioController::class, 'store']);
        Route::put('/usuarios/{id}', [UsuarioController::class, 'update']);

        // Compliance & Security Audit (Admin ONLY)
        Route::get('/privacidad/arco', [PrivacidadArcoController::class, 'listarSolicitudesArco']);
        Route::put('/privacidad/arco/{id}', [PrivacidadArcoController::class, 'atenderSolicitudArco']);
        Route::get('/auditoria/logs', [PrivacidadArcoController::class, 'auditLogs']);

        // Respaldos semanales automáticos y manuales de la Base de Datos (Admin ONLY)
        Route::get('/auditoria/respaldos', [BackupController::class, 'index']);
        Route::post('/auditoria/respaldos', [BackupController::class, 'store'])->middleware('throttle:reports');
        Route::get('/auditoria/respaldos/{archivo}', [BackupController::class, 'download'])->middleware('throttle:reports');
        Route::delete('/auditoria/respaldos/{archivo}', [BackupController::class, 'destroy']);

        Route::middleware('throttle:reports')->group(function () {
            Route::get('/reportes/pdf/proveedores', [ReporteController::class, 'pdfProveedores']);
            Route::get('/reportes/excel/proveedores', [ReporteController::class, 'excelProveedores']);
            Route::post('/importar/proveedores', [ImportarExcelController::class, 'importar'])->defaults('modulo', 'proveedores');
            Route::get('/reportes/pdf/financiero', [ReporteController::class, 'pdfFinanciero']);
            Route::get('/reportes/excel/financiero', [ReporteController::class, 'excelFinanciero']);
            Route::get('/reportes/pdf/cobranza', [ReporteController::class, 'pdfCobranza']);
            Route::get('/reportes/excel/cobranza', [ReporteController::class, 'excelCobranza']);
            Route::get('/reportes/pdf/auditoria', [ReporteController::class, 'pdfAuditoria']);
            Route::get('/reportes/excel/auditoria', [ReporteController::class, 'excelAuditoria']);
        });
    });
});
