<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Apiario;
use App\Models\CatalogoInsumo;
use App\Models\Cliente;
use App\Models\Colmena;
use App\Models\Inventario;
use App\Models\Proveedor;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportarExcelController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    private const TEMPLATES = [
        'apiarios' => [
            'titulo' => 'Plantilla_Apiarios',
            'headers' => ['nombre', 'ubicacion', 'latitud', 'longitud', 'capacidad_maxima', 'flora_predominante', 'estado'],
            'ejemplo' => ['Apiario El Naranjal', 'Km 6 Carretera Huejutla-Chalahuiyapa, Hgo.', '21.148500', '-98.412300', '35', 'Azahar de cítricos y acahual', 'Activo'],
        ],
        'colmenas' => [
            'titulo' => 'Plantilla_Colmenas',
            'headers' => ['apiario', 'numero_colmena', 'estado', 'genetica_reina', 'anio_reina', 'estado_sanitario'],
            'ejemplo' => ['Apiario El Naranjal', 'COL-101', 'Activa', 'Italiana', '2026', 'Sana'],
        ],
        'catalogo' => [
            'titulo' => 'Plantilla_Catalogo_Insumos',
            'headers' => ['nombre', 'categoria', 'unidad_medida', 'precio_referencia', 'cantidad_inicial', 'stock_minimo'],
            'ejemplo' => ['Miel Multiflora Huasteca', 'Producto Terminado', 'Kg', '145', '50', '10'],
        ],
        'clientes' => [
            'titulo' => 'Plantilla_Clientes',
            'headers' => ['nombre', 'telefono', 'direccion', 'tipo_cliente'],
            'ejemplo' => ['Distribuidora Huasteca', '7711234567', 'Av. Corona del Rosal 45, Huejutla', 'Mayoristas'],
        ],
        'proveedores' => [
            'titulo' => 'Plantilla_Proveedores',
            'headers' => ['empresa', 'telefono', 'correo', 'direccion', 'tipo_insumo'],
            'ejemplo' => ['Envases y Frascos del Centro', '7717654321', 'ventas@envasescentro.com', 'Blvd. Felipe Ángeles 120, Pachuca', 'Envases'],
        ],
    ];

    /**
     * GET /api/importar/plantilla/{modulo}
     */
    public function plantilla(string $modulo): StreamedResponse|JsonResponse
    {
        if (! isset(self::TEMPLATES[$modulo])) {
            return response()->json(['message' => 'Módulo de plantilla no soportado.'], 404);
        }

        $cfg = self::TEMPLATES[$modulo];
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($modulo);

        $sheet->fromArray($cfg['headers'], null, 'A1');
        $lastCol = chr(ord('A') + count($cfg['headers']) - 1);
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
        ]);
        $sheet->fromArray($cfg['ejemplo'], null, 'A2');

        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, strtolower($cfg['titulo']).'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * POST /api/importar/{modulo}
     */
    public function importar(Request $request, string $modulo): JsonResponse
    {
        if (! isset(self::TEMPLATES[$modulo])) {
            return response()->json(['message' => 'Módulo de importación no soportado.'], 404);
        }

        $request->validate([
            'archivo' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        try {
            $path = $request->file('archivo')->getRealPath();
            $ext = strtolower((string) $request->file('archivo')->getClientOriginalExtension());
            $readerType = match ($ext) {
                'xlsx' => 'Xlsx',
                'xls' => 'Xls',
                'csv', 'txt' => 'Csv',
                default => null,
            };
            if ($readerType === null) {
                return response()->json(['message' => 'Formato de archivo no permitido. Usa .xlsx, .xls o .csv.'], 422);
            }
            $reader = IOFactory::createReader($readerType);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudo leer el archivo Excel/CSV. Verifica que no esté dañado.'], 422);
        }

        // Seguridad: desactivar cálculo de fórmulas en servidor (evita DoS por fórmulas y CWE-1236)
        $rows = $spreadsheet->getActiveSheet()->toArray(null, false, false, false);
        if (count($rows) < 2) {
            return response()->json(['message' => 'El archivo está vacío o no contiene filas de datos debajo del encabezado.'], 422);
        }

        if (count($rows) > 1001) {
            return response()->json(['message' => 'El límite máximo por carga es de 1,000 filas.'], 422);
        }

        $headers = array_map(fn ($h) => $this->normalizeHeader((string) $h), $rows[0]);
        $dataRows = array_slice($rows, 1);

        $importados = 0;
        $omitidos = 0;
        $errores = [];

        foreach ($dataRows as $index => $rawRow) {
            $rowNumber = $index + 2;
            $nonEmpty = array_filter($rawRow, fn ($v) => trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $row = [];
            foreach ($headers as $colIdx => $key) {
                if ($key !== '') {
                    $row[$key] = isset($rawRow[$colIdx]) ? trim((string) $rawRow[$colIdx]) : '';
                }
            }

            $error = $this->procesarFila($modulo, $row);
            if ($error === null) {
                $importados++;
            } else {
                $omitidos++;
                if (count($errores) < 25) {
                    $errores[] = "Fila {$rowNumber}: {$error}";
                }
            }
        }

        $this->audit->log('IMPORT_EXCEL', $modulo, null, [
            'importados' => $importados,
            'omitidos' => $omitidos,
        ]);

        return response()->json([
            'message' => "Importación finalizada: {$importados} registro(s) importado(s), {$omitidos} omitido(s).",
            'importados' => $importados,
            'omitidos' => $omitidos,
            'errores' => $errores,
        ]);
    }

    private function procesarFila(string $modulo, array $row): ?string
    {
        return match ($modulo) {
            'apiarios' => $this->importarApiario($row),
            'colmenas' => $this->importarColmena($row),
            'catalogo' => $this->importarCatalogo($row),
            'clientes' => $this->importarCliente($row),
            'proveedores' => $this->importarProveedor($row),
            default => 'Módulo no soportado.',
        };
    }

    private function importarApiario(array $row): ?string
    {
        $data = [
            'nombre' => $row['nombre'] ?? '',
            'ubicacion' => $row['ubicacion'] ?? '',
            'latitud' => ($row['latitud'] ?? '') !== '' ? (float) $row['latitud'] : null,
            'longitud' => ($row['longitud'] ?? '') !== '' ? (float) $row['longitud'] : null,
            'capacidad_maxima' => (int) ($row['capacidad_maxima'] ?? 0),
            'flora_predominante' => $row['flora_predominante'] ?? '',
            'estado' => ($row['estado'] ?? '') !== '' ? $row['estado'] : 'Activo',
        ];

        $v = Validator::make($data, [
            'nombre' => ['required', 'string', 'min:2', 'max:120'],
            'ubicacion' => ['required', 'string', 'min:3', 'max:255'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
            'capacidad_maxima' => ['required', 'integer', 'min:1', 'max:5000'],
            'flora_predominante' => ['required', 'string', 'min:2', 'max:120', 'regex:/^[\p{L}\s,.\-]+$/u'],
            'estado' => ['required', Rule::in(['Activo', 'Inactivo'])],
        ]);

        if ($v->fails()) {
            return $v->errors()->first();
        }

        Apiario::create($v->validated());

        return null;
    }

    private function importarColmena(array $row): ?string
    {
        $apiarioNombre = $row['apiario'] ?? '';
        $apiario = Apiario::where('nombre', $apiarioNombre)->first();
        if (! $apiario) {
            return "El apiario '{$apiarioNombre}' no existe.";
        }

        $data = [
            'id_apiario' => $apiario->id,
            'numero_colmena' => $row['numero_colmena'] ?? '',
            'estado' => ($row['estado'] ?? '') !== '' ? $row['estado'] : 'Activa',
            'genetica_reina' => ($row['genetica_reina'] ?? '') !== '' ? $row['genetica_reina'] : 'Italiana',
            'anio_reina' => (int) (($row['anio_reina'] ?? '') !== '' ? $row['anio_reina'] : date('Y')),
            'estado_sanitario' => ($row['estado_sanitario'] ?? '') !== '' ? $row['estado_sanitario'] : 'Sana',
        ];

        $v = Validator::make($data, [
            'id_apiario' => ['required', 'integer', 'exists:apiarios,id'],
            'numero_colmena' => [
                'required',
                'string',
                'max:50',
                Rule::unique('colmenas', 'numero_colmena')->where('id_apiario', $apiario->id),
            ],
            'estado' => ['required', Rule::in(['Activa', 'Inactiva', 'En cuarentena'])],
            'genetica_reina' => ['required', 'string', 'max:80'],
            'anio_reina' => ['required', 'integer', 'min:2015', 'max:'.date('Y')],
            'estado_sanitario' => ['required', Rule::in(['Sana', 'En tratamiento', 'Alerta Varroa'])],
        ]);

        if ($v->fails()) {
            return $v->errors()->first();
        }

        if ($data['estado'] === 'Activa' && $apiario->colmenasActivas()->count() >= $apiario->capacidad_maxima) {
            return "El apiario '{$apiario->nombre}' ya alcanzó su capacidad máxima ({$apiario->capacidad_maxima}).";
        }

        Colmena::create($v->validated());

        return null;
    }

    private function importarCatalogo(array $row): ?string
    {
        $data = [
            'nombre' => $row['nombre'] ?? '',
            'categoria' => $row['categoria'] ?? 'Insumo',
            'unidad_medida' => ($row['unidad_medida'] ?? '') !== '' ? $row['unidad_medida'] : 'Kg',
            'precio_referencia' => (float) ($row['precio_referencia'] ?? 0),
            'cantidad_inicial' => (float) ($row['cantidad_inicial'] ?? 0),
            'stock_minimo' => (float) (($row['stock_minimo'] ?? '') !== '' ? $row['stock_minimo'] : 5),
        ];

        $v = Validator::make($data, [
            'nombre' => ['required', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\s.\-]+$/u', 'unique:catalogo_insumos,nombre'],
            'categoria' => ['required', Rule::in(['Material', 'Insumo', 'Producto Terminado'])],
            'unidad_medida' => ['required', 'string', 'max:40', 'regex:/^[\p{L}\s.\-]+$/u'],
            'precio_referencia' => ['required', 'numeric', 'min:0'],
            'cantidad_inicial' => ['required', 'numeric', 'min:0'],
            'stock_minimo' => ['required', 'numeric', 'min:0'],
        ]);

        if ($v->fails()) {
            return $v->errors()->first();
        }

        DB::transaction(function () use ($data) {
            $articulo = CatalogoInsumo::create([
                'nombre' => $data['nombre'],
                'categoria' => $data['categoria'],
                'unidad_medida' => $data['unidad_medida'],
                'precio_referencia' => round($data['precio_referencia'], 2),
            ]);

            $inicial = round($data['cantidad_inicial'], 2);
            $minimo = round($data['stock_minimo'], 2);

            Inventario::create([
                'id_articulo' => $articulo->id,
                'cantidad_disponible' => $inicial,
                'stock_minimo' => $minimo,
                'alerta_stock' => $inicial <= $minimo,
            ]);
        });

        return null;
    }

    private function importarCliente(array $row): ?string
    {
        $telefono = preg_replace('/\D+/', '', $row['telefono'] ?? '');
        $data = [
            'nombre' => $row['nombre'] ?? '',
            'telefono' => $telefono,
            'direccion' => $row['direccion'] ?? '',
            'tipo_cliente' => ($row['tipo_cliente'] ?? '') !== '' ? $row['tipo_cliente'] : 'Público general',
            'consentimiento_privacidad' => true,
        ];

        $v = Validator::make($data, [
            'nombre' => ['required', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\s.\-&]+$/u'],
            'telefono' => ['required', 'string', 'regex:/^\d{10}$/'],
            'direccion' => ['required', 'string', 'min:3', 'max:255'],
            'tipo_cliente' => ['required', Rule::in(['Público general', 'Tiendas naturistas', 'Mayoristas'])],
            'consentimiento_privacidad' => ['required', 'boolean'],
        ]);

        if ($v->fails()) {
            return $v->errors()->first();
        }

        Cliente::create($v->validated());

        return null;
    }

    private function importarProveedor(array $row): ?string
    {
        $telefono = preg_replace('/\D+/', '', $row['telefono'] ?? '');
        $data = [
            'empresa' => $row['empresa'] ?? '',
            'telefono' => $telefono,
            'correo' => $row['correo'] ?? '',
            'direccion' => $row['direccion'] ?? '',
            'tipo_insumo' => ($row['tipo_insumo'] ?? '') !== '' ? $row['tipo_insumo'] : 'Cajas',
        ];

        $v = Validator::make($data, [
            'empresa' => ['required', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\s.\-&]+$/u'],
            'telefono' => ['required', 'string', 'regex:/^\d{10}$/'],
            'correo' => ['required', 'email:rfc', 'max:150'],
            'direccion' => ['required', 'string', 'min:5', 'max:255'],
            'tipo_insumo' => ['required', Rule::in(['Cajas', 'Medicamentos', 'Envases', 'Azúcar'])],
        ]);

        if ($v->fails()) {
            return $v->errors()->first();
        }

        Proveedor::create($v->validated());

        return null;
    }

    private function normalizeHeader(string $header): string
    {
        $h = mb_strtolower(trim($header));
        $h = strtr($h, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u',
        ]);
        $h = preg_replace('/[^a-z0-9]+/', '_', $h) ?? '';

        return trim($h, '_');
    }
}
