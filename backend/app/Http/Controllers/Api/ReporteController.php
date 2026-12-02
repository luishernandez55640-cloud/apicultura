<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Apiario;
use App\Models\AuditLog;
use App\Models\Cliente;
use App\Models\Cosecha;
use App\Models\Gasto;
use App\Models\HistorialReina;
use App\Models\Inventario;
use App\Models\Proveedor;
use App\Models\Tratamiento;
use App\Models\Venta;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    private function latin(string $text): string
    {
        return mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
    }

    /**
     * Neutraliza CSV/Excel Formula Injection (CWE-1236) en cadenas exportadas a .xlsx.
     */
    private function safeCell(?string $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && preg_match('/^\s*[=+\-@\t\r]/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }

    private function initPdf(string $titulo, string $orientation = 'P'): \FPDF
    {
        $pdf = new \FPDF($orientation, 'mm', 'A4');
        $pdf->AddPage();
        $pdf->SetFillColor(30, 41, 59); // Slate 800
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 14);
        $width = $orientation === 'L' ? 277 : 190;
        $pdf->Cell($width, 12, $this->latin("APIARIOS DEL VALLE - {$titulo}"), 0, 1, 'L', true);

        $pdf->SetTextColor(71, 85, 105);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell($width, 7, $this->latin('Generado: '.now()->format('Y-m-d H:i').' | Sistema de Gestión Apícola'), 0, 1, 'R');
        $pdf->Ln(3);

        return $pdf;
    }

    /**
     * GET /api/reportes/pdf/apiarios (FPDF)
     */
    public function pdfApiarios(): Response
    {
        $apiarios = Apiario::withCount(['colmenasActivas as colmenas_activas_count', 'colmenas'])
            ->orderBy('nombre')
            ->get();

        $pdf = $this->initPdf('REPORTE DE APIARIOS Y CAPACIDAD', 'L');
        $pdf->SetFillColor(217, 119, 6); // Honey Amber
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        $headers = [
            ['Nombre', 55],
            ['Ubicación', 95],
            ['Flora Predominante', 52],
            ['Ocupación', 35],
            ['Estado', 40],
        ];
        foreach ($headers as [$label, $w]) {
            $pdf->Cell($w, 8, $this->latin($label), 1, 0, 'C', true);
        }
        $pdf->Ln();

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 9);
        foreach ($apiarios as $a) {
            $pdf->Cell(55, 7, $this->latin(mb_strimwidth($a->nombre, 0, 28, '...')), 1);
            $pdf->Cell(95, 7, $this->latin(mb_strimwidth($a->ubicacion, 0, 50, '...')), 1);
            $pdf->Cell(52, 7, $this->latin(mb_strimwidth($a->flora_predominante, 0, 26, '...')), 1);
            $pdf->Cell(35, 7, "{$a->colmenas_activas_count} / {$a->capacidad_maxima}", 1, 0, 'C');
            $pdf->Cell(40, 7, $this->latin($a->estado), 1, 1, 'C');
        }

        $this->audit->log('EXPORT_PDF', 'apiarios');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="reporte_apiarios.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/pdf/inventario (FPDF)
     */
    public function pdfInventario(): Response
    {
        $items = Inventario::with('articulo')->orderByDesc('alerta_stock')->get();

        $pdf = $this->initPdf('REPORTE DE INVENTARIO GENERAL', 'P');
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        $pdf->Cell(65, 8, $this->latin('Artículo'), 1, 0, 'C', true);
        $pdf->Cell(38, 8, $this->latin('Categoría'), 1, 0, 'C', true);
        $pdf->Cell(28, 8, 'Disponible', 1, 0, 'C', true);
        $pdf->Cell(26, 8, $this->latin('Mínimo'), 1, 0, 'C', true);
        $pdf->Cell(33, 8, 'Estado', 1, 1, 'C', true);

        $pdf->SetFont('Arial', '', 9);
        foreach ($items as $inv) {
            if ($inv->alerta_stock) {
                $pdf->SetFillColor(254, 226, 226);
                $pdf->SetTextColor(153, 27, 27);
            } else {
                $pdf->SetFillColor(255, 255, 255);
                $pdf->SetTextColor(15, 23, 42);
            }
            $pdf->Cell(65, 7, $this->latin(mb_strimwidth($inv->articulo?->nombre ?? '', 0, 32, '...')), 1, 0, 'L', true);
            $pdf->Cell(38, 7, $this->latin($inv->articulo?->categoria ?? ''), 1, 0, 'C', true);
            $pdf->Cell(28, 7, number_format($inv->cantidad_disponible, 2), 1, 0, 'R', true);
            $pdf->Cell(26, 7, number_format($inv->stock_minimo, 2), 1, 0, 'R', true);
            $pdf->Cell(33, 7, $inv->alerta_stock ? 'STOCK CRITICO' : 'NORMAL', 1, 1, 'C', true);
        }

        $this->audit->log('EXPORT_PDF', 'inventario');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="reporte_inventario.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/pdf/ventas (FPDF)
     */
    public function pdfVentas(): Response
    {
        $ventas = Venta::with('cliente:id,nombre,tipo_cliente')->orderByDesc('fecha')->get();

        $pdf = $this->initPdf('REPORTE COMERCIAL DE VENTAS', 'P');
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        $pdf->Cell(18, 8, 'Folio', 1, 0, 'C', true);
        $pdf->Cell(28, 8, 'Fecha', 1, 0, 'C', true);
        $pdf->Cell(74, 8, 'Cliente', 1, 0, 'C', true);
        $pdf->Cell(35, 8, 'Estado Pago', 1, 0, 'C', true);
        $pdf->Cell(35, 8, 'Total (MXN)', 1, 1, 'C', true);

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 9);
        $granTotal = 0.0;
        foreach ($ventas as $v) {
            $granTotal += (float) $v->total;
            $pdf->Cell(18, 7, '#'.$v->id, 1, 0, 'C');
            $pdf->Cell(28, 7, $v->fecha?->format('Y-m-d') ?? '', 1, 0, 'C');
            $pdf->Cell(74, 7, $this->latin(mb_strimwidth($v->cliente?->nombre ?? '', 0, 36, '...')), 1);
            $pdf->Cell(35, 7, $this->latin($v->estado_pagos), 1, 0, 'C');
            $pdf->Cell(35, 7, '$'.number_format($v->total, 2), 1, 1, 'R');
        }

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(155, 8, 'TOTAL GENERAL:', 1, 0, 'R');
        $pdf->Cell(35, 8, '$'.number_format($granTotal, 2), 1, 1, 'R');

        $this->audit->log('EXPORT_PDF', 'ventas');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="reporte_ventas.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/excel/cosechas (PhpSpreadsheet)
     */
    public function excelCosechas(): StreamedResponse
    {
        $cosechas = Cosecha::with('apiario:id,nombre')->orderByDesc('fecha')->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Cosechas');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - REPORTE DE COSECHAS Y PRODUCCIÓN');
        $sheet->mergeCells('A1:E1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $headers = ['Fecha', 'Apiario', 'Producto', 'Temporada', 'Cantidad (kg)'];
        $sheet->fromArray($headers, null, 'A3');
        $sheet->getStyle('A3:E3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $row = 4;
        foreach ($cosechas as $c) {
            $sheet->setCellValue("A{$row}", $c->fecha?->format('Y-m-d'));
            $sheet->setCellValue("B{$row}", $this->safeCell($c->apiario?->nombre));
            $sheet->setCellValue("C{$row}", $this->safeCell($c->producto));
            $sheet->setCellValue("D{$row}", $this->safeCell($c->temporada));
            $sheet->setCellValue("E{$row}", (float) $c->cantidad_kg);
            $row++;
        }

        $lastDataRow = max(4, $row - 1);
        $sheet->setCellValue("D{$row}", 'TOTAL KG:');
        $sheet->setCellValue("E{$row}", "=SUM(E4:E{$lastDataRow})");
        $sheet->getStyle("D{$row}:E{$row}")->getFont()->setBold(true);

        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'cosechas');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'reporte_cosechas.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/excel/inventario (PhpSpreadsheet)
     */
    public function excelInventario(): StreamedResponse
    {
        $items = Inventario::with('articulo')->orderByDesc('alerta_stock')->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Inventario');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - INVENTARIO GENERAL');
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Artículo', 'Categoría', 'Unidad', 'Disponible', 'Stock Mínimo', 'Estado'], null, 'A3');
        $sheet->getStyle('A3:F3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
        ]);

        $row = 4;
        foreach ($items as $inv) {
            $sheet->setCellValue("A{$row}", $this->safeCell($inv->articulo?->nombre));
            $sheet->setCellValue("B{$row}", $this->safeCell($inv->articulo?->categoria));
            $sheet->setCellValue("C{$row}", $this->safeCell($inv->articulo?->unidad_medida));
            $sheet->setCellValue("D{$row}", (float) $inv->cantidad_disponible);
            $sheet->setCellValue("E{$row}", (float) $inv->stock_minimo);
            $sheet->setCellValue("F{$row}", $inv->alerta_stock ? 'STOCK CRÍTICO' : 'Normal');

            if ($inv->alerta_stock) {
                $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEE2E2']],
                    'font' => ['bold' => true, 'color' => ['rgb' => '991B1B']],
                ]);
            }
            $row++;
        }

        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'inventario');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'reporte_inventario.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/excel/ventas (PhpSpreadsheet)
     */
    public function excelVentas(): StreamedResponse
    {
        $ventas = Venta::with('cliente:id,nombre,tipo_cliente')->orderByDesc('fecha')->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ventas');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - REPORTE DE VENTAS');
        $sheet->mergeCells('A1:E1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Folio', 'Fecha', 'Cliente', 'Estado Pago', 'Total (MXN)'], null, 'A3');
        $sheet->getStyle('A3:E3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
        ]);

        $row = 4;
        foreach ($ventas as $v) {
            $sheet->setCellValue("A{$row}", $v->id);
            $sheet->setCellValue("B{$row}", $v->fecha?->format('Y-m-d'));
            $sheet->setCellValue("C{$row}", $this->safeCell($v->cliente?->nombre));
            $sheet->setCellValue("D{$row}", $this->safeCell($v->estado_pagos));
            $sheet->setCellValue("E{$row}", (float) $v->total);
            $row++;
        }

        $lastDataRow = max(4, $row - 1);
        $sheet->setCellValue("D{$row}", 'TOTAL:');
        $sheet->setCellValue("E{$row}", "=SUM(E4:E{$lastDataRow})");
        $sheet->getStyle("D{$row}:E{$row}")->getFont()->setBold(true);

        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'ventas');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'reporte_ventas.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/pdf/sanidad (Bitácora Sanitaria y Retiros SENASICA - FPDF)
     */
    public function pdfSanidad(Request $request): Response
    {
        $query = Tratamiento::with(['colmena:id,numero_colmena,id_apiario', 'colmena.apiario:id,nombre', 'usuario:id,nombre']);
        if ($desde = $request->query('desde')) {
            $query->whereDate('fecha_aplicacion', '>=', $desde);
        }
        if ($hasta = $request->query('hasta')) {
            $query->whereDate('fecha_aplicacion', '<=', $hasta);
        }
        $rows = $query->orderByDesc('fecha_aplicacion')->get();

        $pdf = $this->initPdf('BITÁCORA SANITARIA Y PERIODOS DE RETIRO (SENASICA)', 'L');
        $pdf->SetFillColor(185, 28, 28);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        foreach ([['Apiario', 55], ['Colmena', 28], ['Enfermedad / Plaga', 52], ['Medicamento', 56], ['Aplicación', 30], ['Retiro hasta', 30], ['Aplicó', 26]] as [$lbl, $w]) {
            $pdf->Cell($w, 8, $this->latin($lbl), 1, 0, 'C', true);
        }
        $pdf->Ln();

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 8.5);
        foreach ($rows as $t) {
            $pdf->Cell(55, 7, $this->latin(mb_strimwidth($t->colmena?->apiario?->nombre ?? '', 0, 28, '...')), 1);
            $pdf->Cell(28, 7, $this->latin($t->colmena?->numero_colmena ?? ''), 1, 0, 'C');
            $pdf->Cell(52, 7, $this->latin(mb_strimwidth($t->enfermedad, 0, 26, '...')), 1);
            $pdf->Cell(56, 7, $this->latin(mb_strimwidth($t->medicamento, 0, 28, '...')), 1);
            $pdf->Cell(30, 7, $t->fecha_aplicacion?->format('Y-m-d') ?? '', 1, 0, 'C');
            $pdf->Cell(30, 7, $t->fecha_retiro?->format('Y-m-d') ?? '', 1, 0, 'C');
            $pdf->Cell(26, 7, $this->latin(mb_strimwidth($t->usuario?->nombre ?? '', 0, 13, '')), 1, 1);
        }

        $this->audit->log('EXPORT_PDF', 'sanidad');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="bitacora_sanidad_senasica.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/pdf/financiero (Balance Ventas vs Gastos - FPDF)
     */
    public function pdfFinanciero(Request $request): Response
    {
        $ventasQ = Venta::query();
        $gastosQ = Gasto::query();
        if ($desde = $request->query('desde')) {
            $ventasQ->whereDate('fecha', '>=', $desde);
            $gastosQ->whereDate('fecha', '>=', $desde);
        }
        if ($hasta = $request->query('hasta')) {
            $ventasQ->whereDate('fecha', '<=', $hasta);
            $gastosQ->whereDate('fecha', '<=', $hasta);
        }

        $ventas = $ventasQ->get();
        $gastos = $gastosQ->get();

        $totalVentas = (float) $ventas->sum('total');
        $totalGastos = (float) $gastos->sum('monto');
        $utilidad = $totalVentas - $totalGastos;

        $pdf = $this->initPdf('ESTADO FINANCIERO Y RENTABILIDAD APÍCOLA', 'P');
        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(190, 8, $this->latin('1. Resumen Ejecutivo'), 0, 1);

        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(120, 8, $this->latin('Total Ingresos por Ventas:'), 1);
        $pdf->Cell(70, 8, '$'.number_format($totalVentas, 2).' MXN', 1, 1, 'R');
        $pdf->Cell(120, 8, $this->latin('Total Gastos Operativos:'), 1);
        $pdf->Cell(70, 8, '$'.number_format($totalGastos, 2).' MXN', 1, 1, 'R');
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(120, 8, $this->latin('Utilidad Neta del Periodo:'), 1);
        $pdf->Cell(70, 8, '$'.number_format($utilidad, 2).' MXN', 1, 1, 'R');

        $pdf->Ln(6);
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(190, 8, $this->latin('2. Ventas por Método de Pago'), 0, 1);
        $pdf->SetFont('Arial', '', 9.5);
        foreach ($ventas->groupBy('metodo_pago') as $metodo => $grupo) {
            $pdf->Cell(120, 7, $this->latin($metodo ?: 'Efectivo'), 1);
            $pdf->Cell(70, 7, '$'.number_format((float) $grupo->sum('total'), 2).' MXN', 1, 1, 'R');
        }

        $pdf->Ln(6);
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(190, 8, $this->latin('3. Gastos por Categoría'), 0, 1);
        $pdf->SetFont('Arial', '', 9.5);
        foreach ($gastos->groupBy('categoria') as $cat => $grupo) {
            $pdf->Cell(120, 7, $this->latin((string) $cat), 1);
            $pdf->Cell(70, 7, '$'.number_format((float) $grupo->sum('monto'), 2).' MXN', 1, 1, 'R');
        }

        $this->audit->log('EXPORT_PDF', 'financiero', null, ['desde' => $desde, 'hasta' => $hasta]);

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="estado_financiero.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/excel/financiero (Rentabilidad por Apiario - PhpSpreadsheet)
     */
    public function excelFinanciero(Request $request): StreamedResponse
    {
        $desde = $request->query('desde');
        $hasta = $request->query('hasta');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rentabilidad Apiarios');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - RENTABILIDAD Y COSTO POR KILO POR APIARIO');
        $sheet->mergeCells('A1:E1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Apiario', 'Acceso', 'Cosecha (kg)', 'Gastos Asociados (MXN)', 'Costo / kg (MXN)'], null, 'A3');
        $sheet->getStyle('A3:E3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
        ]);

        $row = 4;
        foreach (Apiario::orderBy('nombre')->get() as $a) {
            $cQ = Cosecha::where('id_apiario', $a->id);
            $gQ = Gasto::where('id_apiario', $a->id);
            if ($desde) {
                $cQ->whereDate('fecha', '>=', $desde);
                $gQ->whereDate('fecha', '>=', $desde);
            }
            if ($hasta) {
                $cQ->whereDate('fecha', '<=', $hasta);
                $gQ->whereDate('fecha', '<=', $hasta);
            }
            $kg = (float) $cQ->sum('cantidad_kg');
            $gastos = (float) $gQ->sum('monto');

            $sheet->setCellValue("A{$row}", $this->safeCell($a->nombre));
            $sheet->setCellValue("B{$row}", $this->safeCell($a->tipo_acceso ?? 'Camioneta 4x2'));
            $sheet->setCellValue("C{$row}", round($kg, 2));
            $sheet->setCellValue("D{$row}", round($gastos, 2));
            $sheet->setCellValue("E{$row}", $kg > 0 ? round($gastos / $kg, 2) : 0);
            $row++;
        }

        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'financiero', null, ['desde' => $desde, 'hasta' => $hasta]);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'rentabilidad_apiarios.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/pdf/cobranza (Ventas Pendientes - FPDF)
     */
    public function pdfCobranza(): Response
    {
        $pendientes = Venta::with('cliente:id,nombre,telefono')
            ->where('estado_pagos', 'Pendiente')
            ->orderBy('fecha')
            ->get();

        $pdf = $this->initPdf('CARTERA DE COBROS PENDIENTES', 'P');
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        foreach ([['Folio', 18], ['Fecha', 26], ['Cliente', 68], ['Teléfono', 38], ['Saldo (MXN)', 40]] as [$lbl, $w]) {
            $pdf->Cell($w, 8, $this->latin($lbl), 1, 0, 'C', true);
        }
        $pdf->Ln();

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 9);
        $total = 0.0;
        foreach ($pendientes as $v) {
            $total += (float) $v->total;
            $pdf->Cell(18, 7, '#'.$v->id, 1, 0, 'C');
            $pdf->Cell(26, 7, $v->fecha?->format('Y-m-d') ?? '', 1, 0, 'C');
            $pdf->Cell(68, 7, $this->latin(mb_strimwidth($v->cliente?->nombre ?? '', 0, 34, '...')), 1);
            $pdf->Cell(38, 7, $v->cliente?->telefono ?? '', 1, 0, 'C');
            $pdf->Cell(40, 7, '$'.number_format($v->total, 2), 1, 1, 'R');
        }
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(150, 8, 'TOTAL POR COBRAR:', 1, 0, 'R');
        $pdf->Cell(40, 8, '$'.number_format($total, 2), 1, 1, 'R');

        $this->audit->log('EXPORT_PDF', 'cobranza');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="cobranza_pendiente.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/excel/reinas (Censo e Historial de Reinas - PhpSpreadsheet)
     */
    public function excelReinas(): StreamedResponse
    {
        $rows = HistorialReina::with(['colmena:id,numero_colmena,id_apiario', 'colmena.apiario:id,nombre'])
            ->orderByDesc('fecha_introduccion')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Historial Reinas');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - CENSO E HISTORIAL DE REINAS');
        $sheet->mergeCells('A1:H1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Apiario', 'Colmena', 'Genética', 'Año', 'Color Marca', 'Origen', 'Introducción', 'Estado'], null, 'A3');
        $sheet->getStyle('A3:H3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
        ]);

        $rIdx = 4;
        foreach ($rows as $r) {
            $sheet->setCellValue("A{$rIdx}", $this->safeCell($r->colmena?->apiario?->nombre ?? ''));
            $sheet->setCellValue("B{$rIdx}", $this->safeCell($r->colmena?->numero_colmena ?? ''));
            $sheet->setCellValue("C{$rIdx}", $this->safeCell($r->genetica));
            $sheet->setCellValue("D{$rIdx}", $r->anio_nacimiento);
            $sheet->setCellValue("E{$rIdx}", $this->safeCell($r->color_marca));
            $sheet->setCellValue("F{$rIdx}", $this->safeCell($r->origen));
            $sheet->setCellValue("G{$rIdx}", $r->fecha_introduccion?->format('Y-m-d'));
            $sheet->setCellValue("H{$rIdx}", $this->safeCell($r->estado));
            $rIdx++;
        }

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'reinas');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'historial_reinas.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/pdf/auditoria (Bitácora de Auditoría CPF Arts. 211 bis 1-7 - FPDF)
     */
    public function pdfAuditoria(Request $request): Response
    {
        $query = AuditLog::with('user:id,nombre,usuario');
        if ($accion = $request->query('accion')) {
            $query->where('accion', $accion);
        }
        if ($desde = $request->query('desde')) {
            $query->whereDate('created_at', '>=', $desde);
        }
        if ($hasta = $request->query('hasta')) {
            $query->whereDate('created_at', '<=', $hasta);
        }
        $logs = $query->orderByDesc('id')->limit(300)->get();

        $pdf = $this->initPdf('BITÁCORA OFICIAL DE AUDITORÍA Y SEGURIDAD (CPF 211 BIS)', 'L');
        $pdf->SetFillColor(15, 23, 42);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 8.5);

        foreach ([['Fecha / Hora', 38], ['Usuario', 44], ['Rol', 38], ['Acción', 42], ['Recurso', 45], ['IP', 32], ['ID', 38]] as [$lbl, $w]) {
            $pdf->Cell($w, 8, $this->latin($lbl), 1, 0, 'C', true);
        }
        $pdf->Ln();

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 8);
        foreach ($logs as $log) {
            $pdf->Cell(38, 6.5, $log->created_at?->format('Y-m-d H:i:s') ?? '', 1, 0, 'C');
            $pdf->Cell(44, 6.5, $this->latin(mb_strimwidth($log->user?->usuario ?? 'Anónimo', 0, 22, '')), 1);
            $pdf->Cell(38, 6.5, $this->latin(mb_strimwidth($log->rol ?? '—', 0, 20, '')), 1);
            $pdf->Cell(42, 6.5, $this->latin($log->accion), 1, 0, 'C');
            $pdf->Cell(45, 6.5, $this->latin(mb_strimwidth($log->recurso, 0, 24, '...')), 1);
            $pdf->Cell(32, 6.5, $log->ip_address ?? '', 1, 0, 'C');
            $pdf->Cell(38, 6.5, $log->recurso_id ? '#'.$log->recurso_id : '—', 1, 1, 'C');
        }

        $this->audit->log('EXPORT_PDF', 'auditoria');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="bitacora_auditoria.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/excel/auditoria (Bitácora de Auditoría - PhpSpreadsheet)
     */
    public function excelAuditoria(Request $request): StreamedResponse
    {
        $query = AuditLog::with('user:id,nombre,usuario');
        if ($accion = $request->query('accion')) {
            $query->where('accion', $accion);
        }
        if ($desde = $request->query('desde')) {
            $query->whereDate('created_at', '>=', $desde);
        }
        if ($hasta = $request->query('hasta')) {
            $query->whereDate('created_at', '<=', $hasta);
        }
        $logs = $query->orderByDesc('id')->limit(500)->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Auditoria');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - BITÁCORA OFICIAL DE AUDITORÍA DE SEGURIDAD');
        $sheet->mergeCells('A1:G1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Fecha / Hora', 'Usuario', 'Rol', 'Acción', 'Recurso', 'ID Recurso', 'IP'], null, 'A3');
        $sheet->getStyle('A3:G3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
        ]);

        $rIdx = 4;
        foreach ($logs as $log) {
            $sheet->setCellValue("A{$rIdx}", $log->created_at?->format('Y-m-d H:i:s'));
            $sheet->setCellValue("B{$rIdx}", $this->safeCell($log->user?->usuario ?? 'Anónimo'));
            $sheet->setCellValue("C{$rIdx}", $this->safeCell($log->rol ?? '—'));
            $sheet->setCellValue("D{$rIdx}", $this->safeCell($log->accion));
            $sheet->setCellValue("E{$rIdx}", $this->safeCell($log->recurso));
            $sheet->setCellValue("F{$rIdx}", $log->recurso_id ?? '');
            $sheet->setCellValue("G{$rIdx}", $this->safeCell($log->ip_address));
            $rIdx++;
        }

        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'auditoria');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'bitacora_auditoria.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/excel/apiarios (PhpSpreadsheet)
     */
    public function excelApiarios(): StreamedResponse
    {
        $apiarios = Apiario::withCount(['colmenasActivas as colmenas_activas_count', 'colmenas'])
            ->orderBy('nombre')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Apiarios');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - REPORTE DE APIARIOS Y CAPACIDAD');
        $sheet->mergeCells('A1:H1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Nombre', 'Ubicación', 'Latitud', 'Longitud', 'Flora Predominante', 'Colmenas Activas', 'Capacidad Máxima', 'Estado'], null, 'A3');
        $sheet->getStyle('A3:H3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
        ]);

        $r = 4;
        foreach ($apiarios as $a) {
            $sheet->setCellValue("A{$r}", $this->safeCell($a->nombre));
            $sheet->setCellValue("B{$r}", $this->safeCell($a->ubicacion));
            $sheet->setCellValue("C{$r}", $a->latitud ?? '');
            $sheet->setCellValue("D{$r}", $a->longitud ?? '');
            $sheet->setCellValue("E{$r}", $this->safeCell($a->flora_predominante));
            $sheet->setCellValue("F{$r}", $a->colmenas_activas_count);
            $sheet->setCellValue("G{$r}", $a->capacidad_maxima);
            $sheet->setCellValue("H{$r}", $this->safeCell($a->estado));
            $r++;
        }

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'apiarios');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'reporte_apiarios.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/excel/sanidad (Bitácora SENASICA - PhpSpreadsheet)
     */
    public function excelSanidad(): StreamedResponse
    {
        $tratamientos = Tratamiento::with(['colmena:id,numero_colmena,id_apiario', 'colmena.apiario:id,nombre', 'usuario:id,nombre'])
            ->orderByDesc('fecha_aplicacion')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sanidad SENASICA');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - BITÁCORA SANITARIA Y PERIODOS DE RETIRO (SENASICA)');
        $sheet->mergeCells('A1:G1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Apiario', 'Colmena', 'Enfermedad / Plaga', 'Medicamento', 'Fecha Aplicación', 'Fecha Retiro', 'Observaciones'], null, 'A3');
        $sheet->getStyle('A3:G3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
        ]);

        $r = 4;
        foreach ($tratamientos as $t) {
            $sheet->setCellValue("A{$r}", $this->safeCell($t->colmena?->apiario?->nombre ?? ''));
            $sheet->setCellValue("B{$r}", $this->safeCell($t->colmena?->numero_colmena ?? ''));
            $sheet->setCellValue("C{$r}", $this->safeCell($t->enfermedad));
            $sheet->setCellValue("D{$r}", $this->safeCell($t->medicamento));
            $sheet->setCellValue("E{$r}", $t->fecha_aplicacion?->format('Y-m-d') ?? (string) $t->fecha_aplicacion);
            $sheet->setCellValue("F{$r}", $t->fecha_retiro?->format('Y-m-d') ?? (string) $t->fecha_retiro);
            $sheet->setCellValue("G{$r}", $this->safeCell($t->observaciones ?? ''));
            $r++;
        }

        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'tratamientos');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'bitacora_sanidad_senasica.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/pdf/cosechas (FPDF)
     */
    public function pdfCosechas(): Response
    {
        $cosechas = Cosecha::with('apiario:id,nombre')->orderByDesc('fecha')->get();

        $pdf = $this->initPdf('REPORTE DE COSECHAS Y PRODUCCION', 'L');
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        $headers = [
            ['Fecha', 26],
            ['Apiario', 55],
            ['Lote / Temporada', 55],
            ['Producto', 32],
            ['Origen Floral', 55],
            ['Humedad %', 24],
            ['Kilos', 30],
        ];
        foreach ($headers as [$label, $w]) {
            $pdf->Cell($w, 8, $this->latin($label), 1, 0, 'C', true);
        }
        $pdf->Ln();

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 9);
        $totalKg = 0.0;
        foreach ($cosechas as $c) {
            $totalKg += (float) $c->cantidad_kg;
            $pdf->Cell(26, 7, $c->fecha?->format('Y-m-d') ?? (string) $c->fecha, 1, 0, 'C');
            $pdf->Cell(55, 7, $this->latin(mb_strimwidth($c->apiario?->nombre ?? '', 0, 28, '...')), 1);
            $pdf->Cell(55, 7, $this->latin(mb_strimwidth($c->lote ?: $c->temporada, 0, 28, '...')), 1);
            $pdf->Cell(32, 7, $this->latin($c->producto), 1, 0, 'C');
            $pdf->Cell(55, 7, $this->latin(mb_strimwidth($c->origen_floral ?? '—', 0, 28, '...')), 1);
            $pdf->Cell(24, 7, $c->porcentaje_humedad ? $c->porcentaje_humedad.'%' : '—', 1, 0, 'C');
            $pdf->Cell(30, 7, number_format((float) $c->cantidad_kg, 2).' kg', 1, 1, 'R');
        }

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(247, 8, 'TOTAL COSECHADO:', 1, 0, 'R');
        $pdf->Cell(30, 8, number_format($totalKg, 2).' kg', 1, 1, 'R');

        $this->audit->log('EXPORT_PDF', 'cosechas');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="reporte_cosechas.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/pdf/reinas (FPDF)
     */
    public function pdfReinas(): Response
    {
        $reinas = HistorialReina::with(['colmena:id,numero_colmena,id_apiario', 'colmena.apiario:id,nombre'])
            ->orderByDesc('fecha_introduccion')
            ->get();

        $pdf = $this->initPdf('CENSO E HISTORIAL DE REINAS', 'L');
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        $headers = [
            ['Apiario', 52],
            ['Colmena', 30],
            ['Genética', 40],
            ['Año / Marca', 32],
            ['Origen', 48],
            ['Introducción', 32],
            ['Estado', 43],
        ];
        foreach ($headers as [$label, $w]) {
            $pdf->Cell($w, 8, $this->latin($label), 1, 0, 'C', true);
        }
        $pdf->Ln();

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 9);
        foreach ($reinas as $r) {
            $pdf->Cell(52, 7, $this->latin(mb_strimwidth($r->colmena?->apiario?->nombre ?? '', 0, 26, '...')), 1);
            $pdf->Cell(30, 7, $this->latin($r->colmena?->numero_colmena ?? ''), 1, 0, 'C');
            $pdf->Cell(40, 7, $this->latin($r->genetica), 1);
            $pdf->Cell(32, 7, $this->latin("{$r->anio_nacimiento} ({$r->color_marca})"), 1, 0, 'C');
            $pdf->Cell(48, 7, $this->latin(mb_strimwidth($r->origen, 0, 24, '...')), 1);
            $pdf->Cell(32, 7, $r->fecha_introduccion?->format('Y-m-d') ?? (string) $r->fecha_introduccion, 1, 0, 'C');
            $pdf->Cell(43, 7, $this->latin($r->estado), 1, 1, 'C');
        }

        $this->audit->log('EXPORT_PDF', 'historial_reinas');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="historial_reinas.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/excel/cobranza (PhpSpreadsheet)
     */
    public function excelCobranza(): StreamedResponse
    {
        $pendientes = Venta::with('cliente:id,nombre,telefono,tipo_cliente')
            ->where('estado_pagos', 'Pendiente')
            ->orderBy('fecha')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Cobranza Pendiente');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - CARTERA DE COBRANZA PENDIENTE');
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Folio', 'Fecha', 'Cliente', 'Teléfono', 'Método de Pago', 'Total Pendiente (MXN)'], null, 'A3');
        $sheet->getStyle('A3:F3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'B45309']],
        ]);

        $r = 4;
        foreach ($pendientes as $v) {
            $sheet->setCellValue("A{$r}", '#'.$v->id);
            $sheet->setCellValue("B{$r}", $v->fecha?->format('Y-m-d') ?? '');
            $sheet->setCellValue("C{$r}", $this->safeCell($v->cliente?->nombre ?? ''));
            $sheet->setCellValue("D{$r}", $this->safeCell($v->cliente?->telefono ?? ''));
            $sheet->setCellValue("E{$r}", $this->safeCell($v->metodo_pago ?? 'Efectivo'));
            $sheet->setCellValue("F{$r}", (float) $v->total);
            $r++;
        }

        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'cobranza');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'cobranza_pendiente.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/pdf/clientes (FPDF)
     */
    public function pdfClientes(): Response
    {
        $clientes = Cliente::orderBy('nombre')->get();

        $pdf = $this->initPdf('DIRECTORIO DE CLIENTES', 'L');
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        $headers = [['Nombre', 75], ['Tipo Cliente', 45], ['Teléfono', 38], ['Dirección', 119]];
        foreach ($headers as [$label, $w]) {
            $pdf->Cell($w, 8, $this->latin($label), 1, 0, 'C', true);
        }
        $pdf->Ln();

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 9);
        foreach ($clientes as $c) {
            $pdf->Cell(75, 7, $this->latin(mb_strimwidth($c->nombre, 0, 38, '...')), 1);
            $pdf->Cell(45, 7, $this->latin($c->tipo_cliente), 1, 0, 'C');
            $pdf->Cell(38, 7, $this->latin($c->telefono), 1, 0, 'C');
            $pdf->Cell(119, 7, $this->latin(mb_strimwidth($c->direccion ?? '—', 0, 62, '...')), 1, 1);
        }

        $this->audit->log('EXPORT_PDF', 'clientes');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="directorio_clientes.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/excel/clientes (PhpSpreadsheet)
     */
    public function excelClientes(): StreamedResponse
    {
        $clientes = Cliente::orderBy('nombre')->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Clientes');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - DIRECTORIO DE CLIENTES');
        $sheet->mergeCells('A1:D1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Nombre', 'Teléfono', 'Dirección', 'Tipo Cliente'], null, 'A3');
        $sheet->getStyle('A3:D3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
        ]);

        $r = 4;
        foreach ($clientes as $c) {
            $sheet->setCellValue("A{$r}", $this->safeCell($c->nombre));
            $sheet->setCellValue("B{$r}", $this->safeCell($c->telefono));
            $sheet->setCellValue("C{$r}", $this->safeCell($c->direccion ?? ''));
            $sheet->setCellValue("D{$r}", $this->safeCell($c->tipo_cliente));
            $r++;
        }

        foreach (range('A', 'D') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'clientes');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'directorio_clientes.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * GET /api/reportes/pdf/proveedores (FPDF)
     */
    public function pdfProveedores(): Response
    {
        $proveedores = Proveedor::orderBy('empresa')->get();

        $pdf = $this->initPdf('DIRECTORIO DE PROVEEDORES', 'L');
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);

        $headers = [['Empresa', 65], ['Tipo Insumo', 38], ['Teléfono', 34], ['Correo', 62], ['Dirección', 78]];
        foreach ($headers as [$label, $w]) {
            $pdf->Cell($w, 8, $this->latin($label), 1, 0, 'C', true);
        }
        $pdf->Ln();

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 9);
        foreach ($proveedores as $p) {
            $pdf->Cell(65, 7, $this->latin(mb_strimwidth($p->empresa, 0, 32, '...')), 1);
            $pdf->Cell(38, 7, $this->latin($p->tipo_insumo), 1, 0, 'C');
            $pdf->Cell(34, 7, $this->latin($p->telefono), 1, 0, 'C');
            $pdf->Cell(62, 7, $this->latin(mb_strimwidth($p->correo, 0, 32, '...')), 1);
            $pdf->Cell(78, 7, $this->latin(mb_strimwidth($p->direccion, 0, 40, '...')), 1, 1);
        }

        $this->audit->log('EXPORT_PDF', 'proveedores');

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="directorio_proveedores.pdf"',
        ]);
    }

    /**
     * GET /api/reportes/excel/proveedores (PhpSpreadsheet)
     */
    public function excelProveedores(): StreamedResponse
    {
        $proveedores = Proveedor::orderBy('empresa')->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Proveedores');

        $sheet->setCellValue('A1', 'APIARIOS DEL VALLE - DIRECTORIO DE PROVEEDORES');
        $sheet->mergeCells('A1:E1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(['Empresa', 'Teléfono', 'Correo', 'Dirección', 'Tipo Insumo'], null, 'A3');
        $sheet->getStyle('A3:E3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
        ]);

        $r = 4;
        foreach ($proveedores as $p) {
            $sheet->setCellValue("A{$r}", $this->safeCell($p->empresa));
            $sheet->setCellValue("B{$r}", $this->safeCell($p->telefono));
            $sheet->setCellValue("C{$r}", $this->safeCell($p->correo));
            $sheet->setCellValue("D{$r}", $this->safeCell($p->direccion));
            $sheet->setCellValue("E{$r}", $this->safeCell($p->tipo_insumo));
            $r++;
        }

        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->audit->log('EXPORT_EXCEL', 'proveedores');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'directorio_proveedores.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
