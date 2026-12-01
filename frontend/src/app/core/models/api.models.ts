export type RolUsuario = 'Administrador' | 'Apicultor de campo' | 'Vendedor';

export interface Usuario {
  id: number;
  nombre: string;
  telefono?: string;
  usuario: string;
  email?: string;
  rol: RolUsuario;
  estado: 'Activo' | 'Inactivo';
  aviso_privacidad_aceptado_at?: string | null;
}

export interface LoginResponse {
  token: string;
  token_type: string;
  expires_in: number;
  user: Usuario;
}

export interface Apiario {
  id: number;
  nombre: string;
  ubicacion: string;
  latitud?: number | null;
  longitud?: number | null;
  capacidad_maxima: number;
  flora_predominante: string;
  tipo_acceso?: 'Camioneta 4x2' | 'Solo 4x4 en lluvias' | 'A pie / bestia';
  distancia_viviendas_m?: number | null;
  codigo_upp?: string | null;
  notas?: string | null;
  audio_nota_path?: string | null;
  estado: 'Activo' | 'Inactivo';
  colmenas_activas_count?: number;
  colmenas_count?: number;
}

export interface Colmena {
  id: number;
  numero_colmena: string;
  id_apiario: number;
  genetica_reina: string;
  anio_reina: number;
  estado: 'Activa' | 'Inactiva' | 'En cuarentena';
  ultimo_tratamiento_varroa_at?: string | null;
  estado_sanitario: string;
  dias_sin_varroa?: number | null;
  alerta_varroa?: boolean;
  apiario?: { id: number; nombre: string; estado?: string; capacidad_maxima?: number };
}

export interface HistorialReina {
  id: number;
  id_colmena: number;
  genetica: string;
  anio_nacimiento: number;
  color_marca: 'Blanco' | 'Amarillo' | 'Rojo' | 'Verde' | 'Azul';
  origen: 'Criadero certificado' | 'Cría propia' | 'Enjambre / Captura' | 'Reemplazo natural';
  criadero_proveedor?: string | null;
  fecha_introduccion: string;
  estado: 'Activa' | 'Reemplazada' | 'Perdida / Muerta';
  motivo_cambio?: string | null;
  observaciones?: string | null;
  colmena?: { id: number; numero_colmena: string; apiario?: { id: number; nombre: string } };
  usuario?: { id: number; nombre: string };
}

export interface Inspeccion {
  id: number;
  id_colmena: number;
  fecha: string;
  cuadros_cria: number;
  cuadros_miel: number;
  presencia_reina: boolean;
  estado_general: 'Fuerte' | 'Regular' | 'Débil';
  temperamento?: 'Mansa' | 'Moderada' | 'Defensiva';
  presencia_pec?: boolean;
  presencia_polilla?: boolean;
  celdas_reales?: boolean;
  observaciones?: string;
  audio_nota_path?: string | null;
  colmena?: { id: number; numero_colmena: string; apiario?: { id: number; nombre: string } };
  usuario?: { id: number; nombre: string; usuario: string };
}

export interface Medicamento {
  id: number;
  nombre: string;
  principio_activo: string;
  enfermedad_objetivo: string;
  dosis_recomendada: string;
  dias_retiro: number;
  registro_senasica?: string | null;
  activo: boolean;
}

export interface Tratamiento {
  id: number;
  id_colmena: number;
  enfermedad: string;
  medicamento: string;
  fecha_aplicacion: string;
  fecha_retiro: string;
  observaciones?: string;
  colmena?: { id: number; numero_colmena: string; apiario?: { id: number; nombre: string } };
  usuario?: { id: number; nombre: string };
}

export interface AlertaSanitaria {
  id_colmena: number;
  numero_colmena: string;
  apiario: string;
  ultimo_tratamiento_varroa_at?: string | null;
  dias_sin_varroa?: number | null;
  mensaje: string;
}

export interface CatalogoInsumo {
  id: number;
  nombre: string;
  categoria: 'Material' | 'Insumo' | 'Producto Terminado';
  unidad_medida: string;
  precio_referencia: number;
  descripcion?: string;
  inventario?: Inventario;
}

export interface Inventario {
  id: number;
  id_articulo: number;
  cantidad_disponible: number;
  stock_minimo: number;
  alerta_stock: boolean;
  articulo?: CatalogoInsumo;
}

export interface Cliente {
  id: number;
  nombre: string;
  telefono: string;
  direccion: string;
  tipo_cliente: 'Público general' | 'Tiendas naturistas' | 'Mayoristas';
  rfc?: string | null;
  regimen_fiscal?: string | null;
  codigo_postal?: string | null;
  uso_cfdi?: string | null;
  consentimiento_privacidad: boolean;
}

export type MetodoPago =
  | 'Efectivo'
  | 'Transferencia bancaria'
  | 'Tarjeta de crédito/débito'
  | 'PayPal'
  | 'OXXO / Depósito';

export interface CuentaBancaria {
  id: number;
  banco: string;
  codigo_banxico: string;
  titular: string;
  clabe: string;
  cuenta?: string | null;
  convenio_cie?: string | null;
  activa: boolean;
  principal: boolean;
}

export interface Venta {
  id: number;
  id_cliente: number;
  fecha: string;
  total: number;
  monto_recibido?: number | null;
  cambio?: number | null;
  metodo_pago: MetodoPago;
  referencia_pago?: string | null;
  id_cuenta_bancaria?: number | null;
  cuenta_bancaria?: { id: number; banco: string; clabe: string; titular: string } | null;
  estado_pagos: 'Pendiente' | 'Pagado';
  requiere_factura?: boolean;
  forma_pago_sat?: string | null;
  metodo_pago_sat?: string | null;
  uso_cfdi?: string | null;
  folio_fiscal_uuid?: string | null;
  cliente?: { id: number; nombre: string; tipo_cliente: string };
  detalles?: Array<{
    id: number;
    id_articulo: number;
    cantidad: number;
    precio_unitario: number;
    subtotal: number;
    articulo?: { id: number; nombre: string; unidad_medida: string };
  }>;
}

export interface Alimentacion {
  id: number;
  id_apiario: number;
  id_colmena?: number | null;
  fecha: string;
  tipo: 'Jarabe' | 'Torta proteica';
  cantidad: number;
  unidad: string;
  observaciones?: string;
  apiario?: { id: number; nombre: string };
  colmena?: { id: number; numero_colmena: string } | null;
}

export interface Cosecha {
  id: number;
  id_apiario: number;
  fecha: string;
  producto: 'Miel' | 'Polen' | 'Propóleo' | 'Jalea Real';
  cantidad_kg: number;
  porcentaje_humedad?: number | null;
  temporada: string;
  origen_floral?: string | null;
  lote?: string | null;
  observaciones?: string;
  apiario?: { id: number; nombre: string };
}

export interface Proveedor {
  id: number;
  empresa: string;
  telefono: string;
  correo: string;
  direccion: string;
  tipo_insumo: 'Cajas' | 'Medicamentos' | 'Envases' | 'Azúcar';
}

export interface Gasto {
  id: number;
  id_apiario?: number | null;
  concepto: string;
  categoria: string;
  monto: number;
  fecha: string;
  observaciones?: string;
  apiario?: { id: number; nombre: string } | null;
  usuario?: { id: number; nombre: string };
}

export interface DashboardData {
  kpis: {
    apiarios_activos: number;
    colmenas_activas: number;
    alertas_sanitarias_count: number;
    alertas_reinas_count?: number;
    colmenas_en_retiro_count?: number;
    alertas_stock_count: number;
    cosecha_total_kg: number;
    ventas_mes: number | null;
    gastos_mes: number | null;
  };
  alertas_sanitarias: AlertaSanitaria[];
  alertas_reinas?: Array<{
    id_colmena: number;
    numero_colmena: string;
    apiario: string;
    anio_reina: number;
    genetica_reina: string;
    motivo: string;
  }>;
  colmenas_en_retiro?: Array<{
    id_tratamiento: number;
    colmena: string;
    apiario: string;
    medicamento: string;
    fecha_retiro: string;
  }>;
  alertas_stock: Array<{
    id_inventario: number;
    articulo: string;
    categoria: string;
    unidad_medida: string;
    cantidad_disponible: number;
    stock_minimo: number;
  }>;
  rentabilidad_apiarios?: Array<{
    id_apiario: number;
    apiario: string;
    tipo_acceso: string;
    cosecha_kg: number;
    gastos_mxn: number;
    costo_por_kg: number | null;
  }>;
}
