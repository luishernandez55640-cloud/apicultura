<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SolicitudArco;
use App\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PrivacidadArcoController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Public LFPDPPP Privacy Notice endpoint.
     */
    public function avisoPrivacidad(): JsonResponse
    {
        $responsable = (string) config('pagos.spei.titular', 'Apiarios del Valle S.P.R. de R.L.');

        return response()->json([
            'version' => '1.1',
            'vigencia' => '2026',
            'responsable' => "{$responsable} (Sistema de Gestión Apícola)",
            'domicilio' => 'Camino Real a los Apiarios Km 4.5, Col. Agrícola, Huejutla de Reyes, Hidalgo, México',
            'correo_arco' => 'privacidad@apiariosdelvalle.mx',
            'datos_recabados' => [
                'Clientes: nombre completo, teléfono, dirección de entrega, tipo de cliente y, en caso de requerir factura electrónica SAT CFDI 4.0, datos fiscales (RFC, Régimen Fiscal, Código Postal y Uso de CFDI).',
                'Proveedores: razón social/empresa, teléfono, correo electrónico y dirección comercial.',
                'Empleados/Usuarios: nombre completo, teléfono, nombre de usuario, correo electrónico y rol operativo.',
            ],
            'datos_sensibles' => 'No se recaban datos personales sensibles (origen étnico, estado de salud, creencias religiosas, datos biométricos). Los pagos con tarjeta bancaria en línea se procesan externamente mediante pasarela certificada PCI-DSS (Mercado Pago); el sistema NO almacena números de tarjeta ni códigos CVV.',
            'finalidades_primarias' => [
                'Gestión de ventas, cobranza SPEI/POS, entregas y emisión de comprobantes fiscales SAT CFDI 4.0.',
                'Administración de compras de insumos, gastos operativos y relación con proveedores.',
                'Control de acceso, trazabilidad sanitaria apícola (SENASICA) y seguridad informática.',
            ],
            'derechos_arco' => 'El titular puede ejercer sus derechos de Acceso, Rectificación, Cancelación y Oposición (ARCO) mediante este portal o al correo privacidad@apiariosdelvalle.mx. El plazo máximo de respuesta es de 20 días hábiles conforme al art. 32 de la LFPDPPP.',
            'medidas_seguridad' => [
                'Cifrado de contraseñas con hash seguro (Bcrypt/Argon2id) y revocación instantánea de sesiones al cambiar contraseña.',
                'Autenticación JWT con expiración, protección contra fuerza bruta y validación criptográfica HMAC-SHA256 en webhooks bancarios.',
                'Control de acceso basado en roles (RBAC) y bitácora inmutable de auditoría de accesos.',
            ],
        ]);
    }

    /**
     * Public endpoint to submit an ARCO request (rate-limited).
     */
    public function crearSolicitudArco(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'solicitante_nombre' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[\p{L}\s.\-]+$/u'],
            'correo_contacto' => ['required', 'email:rfc', 'max:150'],
            'tipo_titular' => ['required', Rule::in(['Cliente', 'Proveedor', 'Empleado'])],
            'tipo_derecho' => ['required', Rule::in(['Acceso', 'Rectificación', 'Cancelación', 'Oposición'])],
            'descripcion' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        // LFPDPPP Art. 32: 20 business days deadline
        $fechaLimite = Carbon::today()->addWeekdays(20)->toDateString();

        $solicitud = SolicitudArco::create([
            ...$validated,
            'estado' => 'Recibida',
            'fecha_limite_respuesta' => $fechaLimite,
        ]);

        $this->audit->log('ARCO_REQUEST', 'solicitudes_arco', $solicitud->id, [
            'tipo_derecho' => $solicitud->tipo_derecho,
            'tipo_titular' => $solicitud->tipo_titular,
        ], null, $request);

        return response()->json([
            'message' => 'Solicitud ARCO registrada correctamente. Recibirá respuesta en un plazo máximo de 20 días hábiles.',
            'folio' => 'ARCO-'.str_pad((string) $solicitud->id, 6, '0', STR_PAD_LEFT),
            'fecha_limite_respuesta' => $fechaLimite,
            'data' => $solicitud,
        ], 201);
    }

    /**
     * Admin-only list of ARCO requests.
     */
    public function listarSolicitudesArco(): JsonResponse
    {
        return response()->json([
            'data' => SolicitudArco::with('gestor:id,nombre,usuario')->orderByDesc('id')->get(),
        ]);
    }

    /**
     * Admin-only update of ARCO request resolution.
     */
    public function atenderSolicitudArco(Request $request, int $id): JsonResponse
    {
        $solicitud = SolicitudArco::findOrFail($id);

        $validated = $request->validate([
            'estado' => ['required', Rule::in(['Recibida', 'En proceso', 'Atendida', 'Rechazada'])],
            'respuesta' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $solicitud->update([
            'estado' => $validated['estado'],
            'respuesta' => $validated['respuesta'],
            'atendido_por' => $request->user()->id,
        ]);

        $this->audit->log('ARCO_UPDATE', 'solicitudes_arco', $solicitud->id, ['estado' => $solicitud->estado]);

        return response()->json([
            'message' => 'Solicitud ARCO actualizada.',
            'data' => $solicitud->load('gestor:id,nombre,usuario'),
        ]);
    }

    /**
     * Admin-only security audit log viewer (CPF arts. 211 bis 1-7 traceability).
     */
    public function auditLogs(Request $request): JsonResponse
    {
        $query = AuditLog::with('user:id,nombre,usuario,rol');

        if ($accion = $request->query('accion')) {
            $query->where('accion', $accion);
        }
        if ($desde = $request->query('desde')) {
            if (is_string($desde) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
                $query->whereDate('created_at', '>=', $desde);
            }
        }
        if ($hasta = $request->query('hasta')) {
            if (is_string($hasta) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
                $query->whereDate('created_at', '<=', $hasta);
            }
        }

        $rows = $query->orderByDesc('id')->limit(250)->get();

        return response()->json([
            'resumen' => [
                'total' => $rows->count(),
                'login_failed' => $rows->where('accion', 'LOGIN_FAILED')->count(),
                'access_denied' => $rows->where('accion', 'ACCESS_DENIED')->count(),
                'exports' => $rows->filter(fn ($l) => str_starts_with($l->accion, 'EXPORT_'))->count(),
            ],
            'data' => $rows,
        ]);
    }
}
