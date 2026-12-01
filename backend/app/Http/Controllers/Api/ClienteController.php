<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClienteController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Cliente::query();

        if ($tipo = $request->query('tipo_cliente')) {
            if (in_array($tipo, ['Público general', 'Tiendas naturistas', 'Mayoristas'], true)) {
                $query->where('tipo_cliente', $tipo);
            }
        }

        if ($search = $request->query('search')) {
            $clean = addcslashes(mb_substr(trim((string) $search), 0, 100), '%_\\');
            $query->where(function ($q) use ($clean) {
                $q->where('nombre', 'like', "%{$clean}%")
                    ->orWhere('telefono', 'like', "%{$clean}%");
            });
        }

        return response()->json([
            'data' => $query->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[\p{L}\s.&\-]+$/u'],
            'telefono' => ['required', 'string', 'regex:/^\d{3}-?\d{3}-?\d{4}$/'],
            'direccion' => ['required', 'string', 'min:5', 'max:255'],
            'tipo_cliente' => ['required', Rule::in(['Público general', 'Tiendas naturistas', 'Mayoristas'])],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i'],
            'regimen_fiscal' => ['nullable', 'string', Rule::in([
                '601', '603', '605', '606', '607', '608', '610', '611', '612', '614', '615', '616',
                '620', '621', '622', '623', '624', '625', '626',
            ])],
            'codigo_postal' => ['nullable', 'string', 'digits:5'],
            'uso_cfdi' => ['nullable', 'string', Rule::in([
                'G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08',
                'D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10',
                'S01', 'CP01', 'CN01',
            ])],
            'consentimiento_privacidad' => ['required', 'boolean', 'accepted'],
        ]);

        if (! empty($validated['rfc'])) {
            $validated['rfc'] = mb_strtoupper(trim($validated['rfc']));
        }

        $cliente = Cliente::create($validated);
        $this->audit->log('CREATE', 'clientes', $cliente->id, ['tipo_cliente' => $cliente->tipo_cliente]);

        return response()->json([
            'message' => 'Cliente registrado correctamente.',
            'data' => $cliente,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $cliente = Cliente::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['sometimes', 'string', 'min:3', 'max:150', 'regex:/^[\p{L}\s.&\-]+$/u'],
            'telefono' => ['sometimes', 'string', 'regex:/^\d{3}-?\d{3}-?\d{4}$/'],
            'direccion' => ['sometimes', 'string', 'min:5', 'max:255'],
            'tipo_cliente' => ['sometimes', Rule::in(['Público general', 'Tiendas naturistas', 'Mayoristas'])],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i'],
            'regimen_fiscal' => ['nullable', 'string', Rule::in([
                '601', '603', '605', '606', '607', '608', '610', '611', '612', '614', '615', '616',
                '620', '621', '622', '623', '624', '625', '626',
            ])],
            'codigo_postal' => ['nullable', 'string', 'digits:5'],
            'uso_cfdi' => ['nullable', 'string', Rule::in([
                'G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08',
                'D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10',
                'S01', 'CP01', 'CN01',
            ])],
        ]);

        if (isset($validated['rfc']) && $validated['rfc'] !== '') {
            $validated['rfc'] = mb_strtoupper(trim($validated['rfc']));
        }

        $cliente->update($validated);
        $this->audit->log('UPDATE', 'clientes', $cliente->id);

        return response()->json([
            'message' => 'Cliente actualizado correctamente.',
            'data' => $cliente,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $cliente = Cliente::withCount('ventas')->findOrFail($id);
        if ($cliente->ventas_count > 0) {
            return response()->json([
                'message' => 'No se puede eliminar un cliente con historial de ventas. Para ejercer cancelación ARCO, anonimice el registro desde el módulo de Privacidad.',
            ], 422);
        }

        $cliente->delete();
        $this->audit->log('DELETE', 'clientes', $id);

        return response()->json(['message' => 'Cliente eliminado correctamente.']);
    }
}
