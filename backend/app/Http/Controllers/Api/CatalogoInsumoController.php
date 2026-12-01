<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogoInsumo;
use App\Models\Inventario;
use App\Models\VentaDetalle;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CatalogoInsumoController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = CatalogoInsumo::with('inventario');

        if ($categoria = $request->query('categoria')) {
            if (in_array($categoria, ['Material', 'Insumo', 'Producto Terminado'], true)) {
                $query->where('categoria', $categoria);
            }
        }

        if ($search = $request->query('search')) {
            $clean = addcslashes(mb_substr(trim((string) $search), 0, 100), '%_\\');
            $query->where('nombre', 'like', "%{$clean}%");
        }

        return response()->json([
            'data' => $query->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\s.\-]+$/u', 'unique:catalogo_insumos,nombre'],
            'categoria' => ['required', Rule::in(['Material', 'Insumo', 'Producto Terminado'])],
            'unidad_medida' => ['required', 'string', 'max:40', 'regex:/^[\p{L}\s.\-]+$/u'],
            'precio_referencia' => ['sometimes', 'numeric', 'min:0'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'cantidad_inicial' => ['sometimes', 'numeric', 'min:0'],
            'stock_minimo' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $articulo = DB::transaction(function () use ($validated) {
            $articulo = CatalogoInsumo::create([
                'nombre' => $validated['nombre'],
                'categoria' => $validated['categoria'],
                'unidad_medida' => $validated['unidad_medida'],
                'precio_referencia' => $validated['precio_referencia'] ?? 0,
                'descripcion' => $validated['descripcion'] ?? null,
            ]);

            $inicial = round((float) ($validated['cantidad_inicial'] ?? 0), 2);
            $minimo = round((float) ($validated['stock_minimo'] ?? 5), 2);

            Inventario::create([
                'id_articulo' => $articulo->id,
                'cantidad_disponible' => $inicial,
                'stock_minimo' => $minimo,
                'alerta_stock' => $inicial <= $minimo,
            ]);

            $this->audit->log('CREATE', 'catalogo_insumos', $articulo->id, ['nombre' => $articulo->nombre]);

            return $articulo->load('inventario');
        });

        return response()->json([
            'message' => 'Artículo registrado en catálogo e inventario.',
            'data' => $articulo,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $articulo = CatalogoInsumo::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['sometimes', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\s.\-]+$/u', Rule::unique('catalogo_insumos', 'nombre')->ignore($id)],
            'categoria' => ['sometimes', Rule::in(['Material', 'Insumo', 'Producto Terminado'])],
            'unidad_medida' => ['sometimes', 'string', 'max:40', 'regex:/^[\p{L}\s.\-]+$/u'],
            'precio_referencia' => ['sometimes', 'numeric', 'min:0'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
        ]);

        $articulo->update($validated);
        $this->audit->log('UPDATE', 'catalogo_insumos', $articulo->id, $validated);

        return response()->json([
            'message' => 'Artículo actualizado correctamente.',
            'data' => $articulo->load('inventario'),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $articulo = CatalogoInsumo::findOrFail($id);

        if (VentaDetalle::where('id_articulo', $id)->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar este artículo porque está vinculado a ventas registradas.',
            ], 422);
        }

        $nombre = $articulo->nombre;
        $articulo->delete();
        $this->audit->log('DELETE', 'catalogo_insumos', $id, ['nombre' => $nombre]);

        return response()->json(['message' => 'Artículo eliminado del catálogo correctamente.']);
    }
}
