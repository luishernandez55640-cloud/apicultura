import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  AlertaSanitaria,
  Alimentacion,
  Apiario,
  CatalogoInsumo,
  Cliente,
  Colmena,
  Cosecha,
  DashboardData,
  Gasto,
  HistorialReina,
  Inspeccion,
  Inventario,
  Medicamento,
  Proveedor,
  Tratamiento,
  Usuario,
  Venta,
} from '../models/api.models';

@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);
  private readonly base = environment.apiUrl;

  // Dashboard
  getDashboard(): Observable<DashboardData> {
    return this.http.get<DashboardData>(`${this.base}/dashboard`);
  }

  // RF-01: Apiarios y Colmenas
  getApiarios(search = ''): Observable<{ data: Apiario[] }> {
    let params = new HttpParams();
    if (search) params = params.set('search', search);
    return this.http.get<{ data: Apiario[] }>(`${this.base}/apiarios`, { params });
  }
  createApiario(payload: Partial<Apiario>): Observable<{ message: string; data: Apiario }> {
    return this.http.post<{ message: string; data: Apiario }>(`${this.base}/apiarios`, payload);
  }
  updateApiario(id: number, payload: Partial<Apiario>): Observable<{ message: string; data: Apiario }> {
    return this.http.put<{ message: string; data: Apiario }>(`${this.base}/apiarios/${id}`, payload);
  }
  deleteApiario(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/apiarios/${id}`);
  }

  getColmenas(apiarioId?: number): Observable<{ data: Colmena[] }> {
    let params = new HttpParams();
    if (apiarioId) params = params.set('id_apiario', apiarioId);
    return this.http.get<{ data: Colmena[] }>(`${this.base}/colmenas`, { params });
  }
  createColmena(payload: Partial<Colmena>): Observable<{ message: string; data: Colmena }> {
    return this.http.post<{ message: string; data: Colmena }>(`${this.base}/colmenas`, payload);
  }
  updateColmena(id: number, payload: Partial<Colmena>): Observable<{ message: string; data: Colmena }> {
    return this.http.put<{ message: string; data: Colmena }>(`${this.base}/colmenas/${id}`, payload);
  }
  deleteColmena(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/colmenas/${id}`);
  }

  // Control e Historial de Reinas (RN-04)
  getReinas(idColmena?: number): Observable<{ data: HistorialReina[] }> {
    let params = new HttpParams();
    if (idColmena) params = params.set('id_colmena', idColmena);
    return this.http.get<{ data: HistorialReina[] }>(`${this.base}/reinas`, { params });
  }
  createReina(payload: Partial<HistorialReina>): Observable<{ message: string; data: HistorialReina }> {
    return this.http.post<{ message: string; data: HistorialReina }>(`${this.base}/reinas`, payload);
  }
  updateReina(id: number, payload: Partial<HistorialReina>): Observable<{ message: string; data: HistorialReina }> {
    return this.http.put<{ message: string; data: HistorialReina }>(`${this.base}/reinas/${id}`, payload);
  }
  updateEstadoReina(
    id: number,
    payload: { estado: 'Activa' | 'Reemplazada' | 'Perdida / Muerta'; motivo_cambio?: string }
  ): Observable<{ message: string; data: HistorialReina }> {
    return this.http.patch<{ message: string; data: HistorialReina }>(`${this.base}/reinas/${id}/estado`, payload);
  }
  deleteReina(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/reinas/${id}`);
  }

  // RF-02: Inspecciones
  getInspecciones(): Observable<{ data: Inspeccion[] }> {
    return this.http.get<{ data: Inspeccion[] }>(`${this.base}/inspecciones`);
  }
  createInspeccion(payload: Partial<Inspeccion>): Observable<{ message: string; data: Inspeccion }> {
    return this.http.post<{ message: string; data: Inspeccion }>(`${this.base}/inspecciones`, payload);
  }
  updateInspeccion(id: number, payload: Partial<Inspeccion>): Observable<{ message: string; data: Inspeccion }> {
    return this.http.put<{ message: string; data: Inspeccion }>(`${this.base}/inspecciones/${id}`, payload);
  }
  deleteInspeccion(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/inspecciones/${id}`);
  }

  // Catálogo Veterinario de Medicamentos (SENASICA)
  getMedicamentos(): Observable<{ data: Medicamento[] }> {
    return this.http.get<{ data: Medicamento[] }>(`${this.base}/medicamentos`);
  }
  createMedicamento(payload: Partial<Medicamento>): Observable<{ message: string; data: Medicamento }> {
    return this.http.post<{ message: string; data: Medicamento }>(`${this.base}/medicamentos`, payload);
  }
  updateMedicamento(id: number, payload: Partial<Medicamento>): Observable<{ message: string; data: Medicamento }> {
    return this.http.put<{ message: string; data: Medicamento }>(`${this.base}/medicamentos/${id}`, payload);
  }
  deleteMedicamento(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/medicamentos/${id}`);
  }

  // RF-03: Sanidad y Tratamientos
  getTratamientos(): Observable<{ data: Tratamiento[] }> {
    return this.http.get<{ data: Tratamiento[] }>(`${this.base}/tratamientos`);
  }
  createTratamiento(payload: Partial<Tratamiento>): Observable<{ message: string; data: Tratamiento }> {
    return this.http.post<{ message: string; data: Tratamiento }>(`${this.base}/tratamientos`, payload);
  }
  updateTratamiento(id: number, payload: Partial<Tratamiento>): Observable<{ message: string; data: Tratamiento }> {
    return this.http.put<{ message: string; data: Tratamiento }>(`${this.base}/tratamientos/${id}`, payload);
  }
  deleteTratamiento(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/tratamientos/${id}`);
  }
  getAlertasSanitarias(): Observable<{ total_alertas: number; data: AlertaSanitaria[] }> {
    return this.http.get<{ total_alertas: number; data: AlertaSanitaria[] }>(`${this.base}/alertas_sanitarias`);
  }

  // RF-04: Catálogo e Inventario
  getCatalogo(): Observable<{ data: CatalogoInsumo[] }> {
    return this.http.get<{ data: CatalogoInsumo[] }>(`${this.base}/catalogo-insumos`);
  }
  createCatalogo(payload: Record<string, unknown>): Observable<{ message: string; data: CatalogoInsumo }> {
    return this.http.post<{ message: string; data: CatalogoInsumo }>(`${this.base}/catalogo-insumos`, payload);
  }
  updateCatalogo(id: number, payload: Record<string, unknown>): Observable<{ message: string; data: CatalogoInsumo }> {
    return this.http.put<{ message: string; data: CatalogoInsumo }>(`${this.base}/catalogo-insumos/${id}`, payload);
  }
  deleteCatalogo(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/catalogo-insumos/${id}`);
  }
  getInventario(): Observable<{ data: Inventario[] }> {
    return this.http.get<{ data: Inventario[] }>(`${this.base}/inventario`);
  }
  updateInventario(
    id: number,
    payload: Record<string, unknown>
  ): Observable<{ message: string; estado: string; alerta_stock: boolean; data: Inventario }> {
    return this.http.put<{ message: string; estado: string; alerta_stock: boolean; data: Inventario }>(
      `${this.base}/inventario/${id}`,
      payload
    );
  }

  // RF-05: Clientes y Ventas
  getClientes(): Observable<{ data: Cliente[] }> {
    return this.http.get<{ data: Cliente[] }>(`${this.base}/clientes`);
  }
  createCliente(payload: Partial<Cliente>): Observable<{ message: string; data: Cliente }> {
    return this.http.post<{ message: string; data: Cliente }>(`${this.base}/clientes`, payload);
  }
  updateCliente(id: number, payload: Partial<Cliente>): Observable<{ message: string; data: Cliente }> {
    return this.http.put<{ message: string; data: Cliente }>(`${this.base}/clientes/${id}`, payload);
  }
  deleteCliente(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/clientes/${id}`);
  }
  getVentas(filters?: { estado_pagos?: string; id_cliente?: string; metodo_pago?: string }): Observable<{ data: Venta[] }> {
    let params = new HttpParams();
    if (filters?.estado_pagos) params = params.set('estado_pagos', filters.estado_pagos);
    if (filters?.id_cliente) params = params.set('id_cliente', filters.id_cliente);
    if (filters?.metodo_pago) params = params.set('metodo_pago', filters.metodo_pago);
    return this.http.get<{ data: Venta[] }>(`${this.base}/ventas`, { params });
  }
  createVenta(payload: Record<string, unknown>): Observable<{ message: string; id_venta: number; total: number; data: Venta }> {
    return this.http.post<{ message: string; id_venta: number; total: number; data: Venta }>(`${this.base}/ventas`, payload);
  }
  updateEstadoVenta(id: number, estado_pagos: 'Pendiente' | 'Pagado'): Observable<{ data: Venta }> {
    return this.http.patch<{ data: Venta }>(`${this.base}/ventas/${id}/estado`, { estado_pagos });
  }
  deleteVenta(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/ventas/${id}`);
  }

  // Módulos Complementarios
  getAlimentaciones(): Observable<{ data: Alimentacion[] }> {
    return this.http.get<{ data: Alimentacion[] }>(`${this.base}/alimentaciones`);
  }
  createAlimentacion(payload: Partial<Alimentacion>): Observable<{ message: string; data: Alimentacion }> {
    return this.http.post<{ message: string; data: Alimentacion }>(`${this.base}/alimentaciones`, payload);
  }
  updateAlimentacion(id: number, payload: Partial<Alimentacion>): Observable<{ message: string; data: Alimentacion }> {
    return this.http.put<{ message: string; data: Alimentacion }>(`${this.base}/alimentaciones/${id}`, payload);
  }
  deleteAlimentacion(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/alimentaciones/${id}`);
  }

  getCosechas(): Observable<{ data: Cosecha[] }> {
    return this.http.get<{ data: Cosecha[] }>(`${this.base}/cosechas`);
  }
  createCosecha(payload: Partial<Cosecha>): Observable<{ message: string; data: Cosecha }> {
    return this.http.post<{ message: string; data: Cosecha }>(`${this.base}/cosechas`, payload);
  }
  deleteCosecha(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/cosechas/${id}`);
  }
  getRendimientoCosechas(): Observable<{ data: Array<{ apiario: string; temporada: string; producto: string; total_kg: number }> }> {
    return this.http.get<{ data: Array<{ apiario: string; temporada: string; producto: string; total_kg: number }> }>(
      `${this.base}/cosechas/rendimiento`
    );
  }

  getProveedores(): Observable<{ data: Proveedor[] }> {
    return this.http.get<{ data: Proveedor[] }>(`${this.base}/proveedores`);
  }
  createProveedor(payload: Partial<Proveedor>): Observable<{ message: string; data: Proveedor }> {
    return this.http.post<{ message: string; data: Proveedor }>(`${this.base}/proveedores`, payload);
  }
  updateProveedor(id: number, payload: Partial<Proveedor>): Observable<{ message: string; data: Proveedor }> {
    return this.http.put<{ message: string; data: Proveedor }>(`${this.base}/proveedores/${id}`, payload);
  }
  deleteProveedor(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/proveedores/${id}`);
  }

  getGastos(): Observable<{ data: Gasto[] }> {
    return this.http.get<{ data: Gasto[] }>(`${this.base}/gastos`);
  }
  createGasto(payload: Partial<Gasto>): Observable<{ message: string; data: Gasto }> {
    return this.http.post<{ message: string; data: Gasto }>(`${this.base}/gastos`, payload);
  }
  updateGasto(id: number, payload: Partial<Gasto>): Observable<{ message: string; data: Gasto }> {
    return this.http.put<{ message: string; data: Gasto }>(`${this.base}/gastos/${id}`, payload);
  }
  deleteGasto(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/gastos/${id}`);
  }

  getUsuarios(): Observable<{ data: Usuario[] }> {
    return this.http.get<{ data: Usuario[] }>(`${this.base}/usuarios`);
  }
  createUsuario(payload: Record<string, unknown>): Observable<{ message: string; data: Usuario }> {
    return this.http.post<{ message: string; data: Usuario }>(`${this.base}/usuarios`, payload);
  }
  updateUsuario(id: number, payload: Record<string, unknown>): Observable<{ message: string; data: Usuario }> {
    return this.http.put<{ message: string; data: Usuario }>(`${this.base}/usuarios/${id}`, payload);
  }

  // LFPDPPP Privacidad, ARCO & Auditoría
  getAvisoPrivacidad(): Observable<Record<string, unknown>> {
    return this.http.get<Record<string, unknown>>(`${this.base}/privacidad/aviso`);
  }
  crearSolicitudArco(payload: Record<string, unknown>): Observable<{ message: string; folio: string; fecha_limite_respuesta: string }> {
    return this.http.post<{ message: string; folio: string; fecha_limite_respuesta: string }>(`${this.base}/privacidad/arco`, payload);
  }
  getSolicitudesArco(): Observable<{ data: Array<Record<string, unknown>> }> {
    return this.http.get<{ data: Array<Record<string, unknown>> }>(`${this.base}/privacidad/arco`);
  }
  atenderSolicitudArco(
    id: number,
    payload: { estado: 'Recibida' | 'En proceso' | 'Atendida' | 'Rechazada'; respuesta: string }
  ): Observable<{ message: string; data: Record<string, unknown> }> {
    return this.http.put<{ message: string; data: Record<string, unknown> }>(`${this.base}/privacidad/arco/${id}`, payload);
  }
  getAuditLogs(filters?: { accion?: string; desde?: string; hasta?: string }): Observable<{
    resumen?: { total: number; login_failed: number; access_denied: number; exports: number };
    data: Array<Record<string, unknown>>;
  }> {
    let params = new HttpParams();
    if (filters?.accion) params = params.set('accion', filters.accion);
    if (filters?.desde) params = params.set('desde', filters.desde);
    if (filters?.hasta) params = params.set('hasta', filters.hasta);
    return this.http.get<{
      resumen?: { total: number; login_failed: number; access_denied: number; exports: number };
      data: Array<Record<string, unknown>>;
    }>(`${this.base}/auditoria/logs`, { params });
  }

  // Respaldos semanales automáticos y manuales de la Base de Datos (Admin ONLY)
  getRespaldos(): Observable<{
    frecuencia: string;
    retencion_maxima: number;
    auto_generado_ahora: boolean;
    ultimo_respaldo: string | null;
    proximo_respaldo_automatico: string;
    data: Array<{
      archivo: string;
      tipo: string;
      tipo_clave: 'auto' | 'manual';
      fecha: string;
      tamano_kb: number;
      sha256: string;
    }>;
  }> {
    return this.http.get<{
      frecuencia: string;
      retencion_maxima: number;
      auto_generado_ahora: boolean;
      ultimo_respaldo: string | null;
      proximo_respaldo_automatico: string;
      data: Array<{
        archivo: string;
        tipo: string;
        tipo_clave: 'auto' | 'manual';
        fecha: string;
        tamano_kb: number;
        sha256: string;
      }>;
    }>(`${this.base}/auditoria/respaldos`);
  }

  crearRespaldo(): Observable<{ message: string; data: Record<string, unknown> }> {
    return this.http.post<{ message: string; data: Record<string, unknown> }>(`${this.base}/auditoria/respaldos`, {});
  }

  descargarRespaldo(archivo: string): Observable<void> {
    return new Observable<void>((observer) => {
      this.http
        .get(`${this.base}/auditoria/respaldos/${encodeURIComponent(archivo)}`, { responseType: 'blob' })
        .subscribe({
          next: (blob) => {
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = archivo;
            a.click();
            window.URL.revokeObjectURL(url);
            observer.next();
            observer.complete();
          },
          error: (err) => observer.error(err),
        });
    });
  }

  eliminarRespaldo(archivo: string): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/auditoria/respaldos/${encodeURIComponent(archivo)}`);
  }

  // Exportación segura FPDF / PhpSpreadsheet (con JWT interceptor y filtros opcionales)
  descargarReporte(endpoint: string, filename: string, query?: Record<string, string>): Observable<void> {
    let params = new HttpParams();
    if (query) {
      Object.entries(query).forEach(([k, v]) => {
        if (v) params = params.set(k, v);
      });
    }
    return new Observable<void>((observer) => {
      this.http.get(`${this.base}/reportes/${endpoint}`, { params, responseType: 'blob' }).subscribe({
        next: (blob) => {
          const url = window.URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = url;
          a.download = filename;
          a.click();
          window.URL.revokeObjectURL(url);
          observer.next();
          observer.complete();
        },
        error: (err) => observer.error(err),
      });
    });
  }

  // Importación masiva desde Excel (.xlsx / .csv) y descarga de plantillas
  descargarPlantillaExcel(modulo: string): Observable<void> {
    return new Observable<void>((observer) => {
      this.http.get(`${this.base}/importar/plantilla/${modulo}`, { responseType: 'blob' }).subscribe({
        next: (blob) => {
          const url = window.URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = url;
          a.download = `plantilla_${modulo}.xlsx`;
          a.click();
          window.URL.revokeObjectURL(url);
          observer.next();
          observer.complete();
        },
        error: (err) => observer.error(err),
      });
    });
  }

  importarExcel(
    modulo: string,
    archivo: File
  ): Observable<{ message: string; importados: number; omitidos: number; errores: string[] }> {
    const formData = new FormData();
    formData.append('archivo', archivo);
    return this.http.post<{ message: string; importados: number; omitidos: number; errores: string[] }>(
      `${this.base}/importar/${modulo}`,
      formData
    );
  }

  // Pagos Bancarios Oficiales (Multi-Banco SPEI + Ficha PDF + Pasarela Mercado Pago)
  getPagosConfig(): Observable<{
    spei: {
      banco: string;
      titular: string;
      clabe: string;
      clabe_valida: boolean;
      cuenta: string;
      convenio_cie: string;
      cep_url: string;
    };
    cuentas_bancarias: Array<{
      id: number;
      banco: string;
      codigo_banxico: string;
      titular: string;
      clabe: string;
      cuenta?: string | null;
      principal: boolean;
    }>;
    mercadopago: { activo: boolean; sandbox: boolean; webhook_configurado: boolean };
    bancos_oficiales: Array<{ codigo: string; nombre: string }>;
  }> {
    return this.http.get<{
      spei: {
        banco: string;
        titular: string;
        clabe: string;
        clabe_valida: boolean;
        cuenta: string;
        convenio_cie: string;
        cep_url: string;
      };
      cuentas_bancarias: Array<{
        id: number;
        banco: string;
        codigo_banxico: string;
        titular: string;
        clabe: string;
        cuenta?: string | null;
        principal: boolean;
      }>;
      mercadopago: { activo: boolean; sandbox: boolean; webhook_configurado: boolean };
      bancos_oficiales: Array<{ codigo: string; nombre: string }>;
    }>(`${this.base}/pagos/config`);
  }

  createCuentaBancaria(payload: {
    banco: string;
    titular: string;
    clabe: string;
    cuenta?: string;
    principal?: boolean;
  }): Observable<{ message: string; data: Record<string, unknown> }> {
    return this.http.post<{ message: string; data: Record<string, unknown> }>(`${this.base}/pagos/cuentas`, payload);
  }

  deleteCuentaBancaria(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/pagos/cuentas/${id}`);
  }

  getFichaSpei(idVenta: number): Observable<{ data: Record<string, unknown> }> {
    return this.http.get<{ data: Record<string, unknown> }>(`${this.base}/pagos/ventas/${idVenta}/ficha-spei`);
  }

  descargarFichaSpeiPdf(idVenta: number): Observable<void> {
    return new Observable<void>((observer) => {
      this.http.get(`${this.base}/pagos/ventas/${idVenta}/ficha-spei-pdf`, { responseType: 'blob' }).subscribe({
        next: (blob) => {
          const url = window.URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = url;
          a.download = `ficha_spei_VTA-${String(idVenta).padStart(6, '0')}.pdf`;
          a.click();
          window.URL.revokeObjectURL(url);
          observer.next();
          observer.complete();
        },
        error: (err) => observer.error(err),
      });
    });
  }

  descargarComprobanteFiscalPdf(idVenta: number): Observable<void> {
    return new Observable<void>((observer) => {
      this.http.get(`${this.base}/pagos/ventas/${idVenta}/comprobante-fiscal-pdf`, { responseType: 'blob' }).subscribe({
        next: (blob) => {
          const url = window.URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = url;
          a.download = `comprobante_VTA-${String(idVenta).padStart(6, '0')}.pdf`;
          a.click();
          window.URL.revokeObjectURL(url);
          observer.next();
          observer.complete();
        },
        error: (err) => observer.error(err),
      });
    });
  }

  getEstadoPagoVenta(idVenta: number): Observable<{
    id: number;
    estado_pagos: 'Pendiente' | 'Pagado';
    metodo_pago: string;
    referencia_pago: string | null;
    total: number;
    pagado: boolean;
  }> {
    return this.http.get<{
      id: number;
      estado_pagos: 'Pendiente' | 'Pagado';
      metodo_pago: string;
      referencia_pago: string | null;
      total: number;
      pagado: boolean;
    }>(`${this.base}/pagos/ventas/${idVenta}/estado`);
  }

  crearCheckoutOnline(idVenta: number): Observable<{
    message: string;
    data: { gateway: string; sandbox: boolean; preference_id: string | null; checkout_url: string; monto: number };
  }> {
    return this.http.post<{
      message: string;
      data: { gateway: string; sandbox: boolean; preference_id: string | null; checkout_url: string; monto: number };
    }>(`${this.base}/pagos/ventas/${idVenta}/checkout-online`, {});
  }
}
