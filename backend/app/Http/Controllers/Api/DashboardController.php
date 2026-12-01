<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Apiario;
use App\Models\Colmena;
use App\Models\Cosecha;
use App\Models\Gasto;
use App\Models\Inspeccion;
use App\Models\Inventario;
use App\Models\Tratamiento;
use App\Models\Venta;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $hoy = Carbon::today()->toDateString();

        $totalApiariosActivos = Apiario::where('estado', 'Activo')->count();
        $totalColmenasActivas = Colmena::where('estado', 'Activa')->count();

        // RN-02: Colmenas activas con > 30 días sin tratamiento contra Varroa
        $fechaLimiteVarroa = Carbon::today()->subDays(30)->toDateString();
        $alertasSanitarias = Colmena::with('apiario:id,nombre')
            ->where('estado', 'Activa')
            ->where(function ($q) use ($fechaLimiteVarroa) {
                $q->whereNull('ultimo_tratamiento_varroa_at')
                    ->orWhere('ultimo_tratamiento_varroa_at', '<', $fechaLimiteVarroa);
            })
            ->get()
            ->map(fn (Colmena $c) => [
                'id_colmena' => $c->id,
                'numero_colmena' => $c->numero_colmena,
                'apiario' => $c->apiario?->nombre,
                'ultimo_tratamiento_varroa_at' => $c->ultimo_tratamiento_varroa_at?->format('Y-m-d'),
                'dias_sin_varroa' => $c->dias_sin_varroa,
                'severidad' => 'critica',
                'mensaje' => $c->ultimo_tratamiento_varroa_at
                    ? "Superó los 30 días ({$c->dias_sin_varroa} días) sin tratamiento contra Varroa."
                    : 'Sin tratamiento contra Varroa registrado.',
            ]);

        // Huasteca / Trópico: Alertas de recambio de reina (> 1 año) o colmena Defensiva
        $anioActual = (int) date('Y');
        $defensivasIds = Inspeccion::where('temperamento', 'Defensiva')
            ->whereDate('fecha', '>=', Carbon::today()->subDays(45)->toDateString())
            ->pluck('id_colmena')
            ->unique()
            ->all();

        $alertasReinas = Colmena::with('apiario:id,nombre')
            ->where('estado', 'Activa')
            ->where(function ($q) use ($anioActual, $defensivasIds) {
                $q->where('anio_reina', '<', $anioActual);
                if (! empty($defensivasIds)) {
                    $q->orWhereIn('id', $defensivasIds);
                }
            })
            ->get()
            ->map(fn (Colmena $c) => [
                'id_colmena' => $c->id,
                'numero_colmena' => $c->numero_colmena,
                'apiario' => $c->apiario?->nombre,
                'anio_reina' => $c->anio_reina,
                'genetica_reina' => $c->genetica_reina,
                'motivo' => in_array($c->id, $defensivasIds, true)
                    ? "Defensiva (posible africanización) / Reina {$c->anio_reina}"
                    : "Reina mayor a 1 año ({$c->anio_reina}) — programar recambio",
            ]);

        // Inocuidad SENASICA: Colmenas en periodo de retiro activo hoy
        $colmenasEnRetiro = Tratamiento::with(['colmena:id,numero_colmena,id_apiario', 'colmena.apiario:id,nombre'])
            ->whereDate('fecha_aplicacion', '<=', $hoy)
            ->whereDate('fecha_retiro', '>=', $hoy)
            ->get()
            ->map(fn (Tratamiento $t) => [
                'id_tratamiento' => $t->id,
                'colmena' => $t->colmena?->numero_colmena,
                'apiario' => $t->colmena?->apiario?->nombre,
                'medicamento' => $t->medicamento,
                'fecha_retiro' => $t->fecha_retiro?->format('Y-m-d'),
            ]);

        // RN-03: Artículos con cantidad_disponible <= stock_minimo
        $alertasStock = Inventario::with('articulo:id,nombre,categoria,unidad_medida')
            ->whereColumn('cantidad_disponible', '<=', 'stock_minimo')
            ->get()
            ->map(fn (Inventario $inv) => [
                'id_inventario' => $inv->id,
                'id_articulo' => $inv->id_articulo,
                'articulo' => $inv->articulo?->nombre,
                'categoria' => $inv->articulo?->categoria,
                'unidad_medida' => $inv->articulo?->unidad_medida,
                'cantidad_disponible' => $inv->cantidad_disponible,
                'stock_minimo' => $inv->stock_minimo,
                'alerta_stock' => true,
            ]);

        $cosechaTotalKg = (float) Cosecha::sum('cantidad_kg');

        $ventasMes = null;
        $gastosMes = null;
        $rentabilidadApiarios = [];

        if ($user->hasRole(['Administrador', 'Vendedor'])) {
            $ventasMes = (float) Venta::whereMonth('fecha', now()->month)
                ->whereYear('fecha', now()->year)
                ->sum('total');
        }

        if ($user->hasRole('Administrador')) {
            $gastosMes = (float) Gasto::whereMonth('fecha', now()->month)
                ->whereYear('fecha', now()->year)
                ->sum('monto');

            $rentabilidadApiarios = Apiario::orderBy('nombre')->get()->map(function (Apiario $a) {
                $kg = (float) Cosecha::where('id_apiario', $a->id)->sum('cantidad_kg');
                $gastos = (float) Gasto::where('id_apiario', $a->id)->sum('monto');
                return [
                    'id_apiario' => $a->id,
                    'apiario' => $a->nombre,
                    'tipo_acceso' => $a->tipo_acceso,
                    'cosecha_kg' => round($kg, 2),
                    'gastos_mxn' => round($gastos, 2),
                    'costo_por_kg' => $kg > 0 ? round($gastos / $kg, 2) : null,
                ];
            })->values();
        }

        return response()->json([
            'kpis' => [
                'apiarios_activos' => $totalApiariosActivos,
                'colmenas_activas' => $totalColmenasActivas,
                'alertas_sanitarias_count' => $alertasSanitarias->count(),
                'alertas_reinas_count' => $alertasReinas->count(),
                'colmenas_en_retiro_count' => $colmenasEnRetiro->count(),
                'alertas_stock_count' => $alertasStock->count(),
                'cosecha_total_kg' => round($cosechaTotalKg, 2),
                'ventas_mes' => $ventasMes !== null ? round($ventasMes, 2) : null,
                'gastos_mes' => $gastosMes !== null ? round($gastosMes, 2) : null,
            ],
            'alertas_sanitarias' => $alertasSanitarias->values(),
            'alertas_reinas' => $alertasReinas->values(),
            'colmenas_en_retiro' => $colmenasEnRetiro->values(),
            'alertas_stock' => $alertasStock->values(),
            'rentabilidad_apiarios' => $rentabilidadApiarios,
        ]);
    }
}
