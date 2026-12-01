import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormArray, FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import Swal from 'sweetalert2';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { CatalogoInsumo, Cliente, MetodoPago, Venta } from '../../core/models/api.models';
import {
  noFechaFuturaValidator,
  referenciaPagoRequeridaValidator,
} from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-ventas',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, FormsModule, DataTableDirective, DtReloadDirective],
  templateUrl: './ventas.component.html',
  styleUrl: './ventas.component.scss',
})
export class VentasComponent implements OnInit, OnDestroy {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);

  // Navegación principal en 2 pestañas estilo Square / Shopify POS
  activeTab = signal<'pos' | 'historial'>('pos');
  categoriaPos = signal<'Todas' | 'Producto Terminado' | 'Insumo' | 'Material'>('Todas');
  busquedaProducto = signal('');
  mostrarBancos = signal(false);

  // Modal de Cobro en Tiempo Real
  checkoutModalOpen = signal(false);
  procesandoCobro = signal(false);
  tarjetaModo = signal<'terminal' | 'online'>('terminal');

  // Monitor de confirmación bancaria en tiempo real (polling cada 3 s)
  monitorVenta = signal<Venta | null>(null);
  monitorCheckoutUrl = signal<string | null>(null);
  monitorPagado = signal(false);
  monitorReferencia = signal<string | null>(null);
  private pollTimer: ReturnType<typeof setInterval> | null = null;

  clientes = signal<Cliente[]>([]);
  catalogo = signal<CatalogoInsumo[]>([]);
  ventas = signal<Venta[]>([]);

  pagosConfig = signal<{
    spei: { banco: string; titular: string; clabe: string; clabe_valida: boolean; cuenta: string; cep_url: string };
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
  } | null>(null);

  filtroEstado = '';
  filtroMetodo = '';
  hoy = new Date().toISOString().slice(0, 10);

  readonly metodosPago: Array<{ value: MetodoPago; label: string; icon: string }> = [
    { value: 'Efectivo', label: 'Efectivo', icon: 'bi-cash-stack' },
    { value: 'Transferencia bancaria', label: 'SPEI', icon: 'bi-bank' },
    { value: 'Tarjeta de crédito/débito', label: 'Tarjeta', icon: 'bi-credit-card-2-front' },
    { value: 'OXXO / Depósito', label: 'OXXO', icon: 'bi-shop' },
    { value: 'PayPal', label: 'PayPal', icon: 'bi-paypal' },
  ];

  // KPIs ejecutivos estilo Stripe / Shopify Orders
  kpis = computed(() => {
    const list = this.ventas();
    const total = list.reduce((s, v) => s + Number(v.total || 0), 0);
    const cobrado = list.filter((v) => v.estado_pagos === 'Pagado').reduce((s, v) => s + Number(v.total || 0), 0);
    const pendiente = list.filter((v) => v.estado_pagos === 'Pendiente').reduce((s, v) => s + Number(v.total || 0), 0);
    const ticketPromedio = list.length > 0 ? total / list.length : 0;
    return { total, cobrado, pendiente, ticketPromedio, count: list.length };
  });

  // Catálogo filtrable para Terminal POS
  productosCatalogoPos = computed(() => {
    const q = this.busquedaProducto().trim().toLowerCase();
    const cat = this.categoriaPos();
    return this.catalogo()
      .filter((p) => (cat === 'Todas' || p.categoria === cat))
      .filter((p) => !q || p.nombre.toLowerCase().includes(q) || p.categoria.toLowerCase().includes(q))
      .sort((a, b) => {
        const aTerm = a.categoria === 'Producto Terminado' ? 0 : 1;
        const bTerm = b.categoria === 'Producto Terminado' ? 0 : 1;
        if (aTerm !== bTerm) return aTerm - bTerm;
        return (b.inventario?.cantidad_disponible ?? 0) - (a.inventario?.cantidad_disponible ?? 0);
      });
  });

  form = this.fb.group(
    {
      id_cliente: [null as number | null, Validators.required],
      fecha: [this.hoy, [Validators.required, noFechaFuturaValidator()]],
      metodo_pago: ['Efectivo' as MetodoPago, Validators.required],
      id_cuenta_bancaria: [null as number | null],
      referencia_pago: ['', [Validators.maxLength(100)]],
      monto_recibido: [null as number | null, [Validators.min(0)]],
      estado_pagos: ['Pagado' as 'Pagado' | 'Pendiente', Validators.required],
      requiere_factura: [false],
      productos: this.fb.array([this.crearLinea()]),
    },
    { validators: referenciaPagoRequeridaValidator() }
  );

  get productosArray(): FormArray {
    return this.form.get('productos') as FormArray;
  }

  crearLinea(id: number | null = null, cantidad = 1, precioUnitario = 100) {
    return this.fb.group({
      id: [id as number | null, Validators.required],
      cantidad: [cantidad, [Validators.required, Validators.min(0.1)]],
      precio_unitario: [precioUnitario, [Validators.required, Validators.min(0.1)]],
    });
  }

  nombreProducto(id: number | null | undefined): string {
    if (!id) return 'Sin producto';
    return this.catalogo().find((p) => p.id === Number(id))?.nombre ?? `Artículo #${id}`;
  }

  clienteSeleccionadoNombre(): string {
    const id = this.form.get('id_cliente')?.value;
    if (!id) return 'Sin cliente seleccionado';
    return this.clientes().find((c) => c.id === Number(id))?.nombre ?? 'Cliente';
  }

  cuentaSeleccionada() {
    const id = this.form.get('id_cuenta_bancaria')?.value;
    return this.pagosConfig()?.cuentas_bancarias.find((c) => c.id === Number(id)) ?? this.pagosConfig()?.cuentas_bancarias[0] ?? null;
  }

  carritoValido(): boolean {
    return (
      !!this.form.get('id_cliente')?.value &&
      this.productosArray.controls.some((c) => !!c.get('id')?.value && Number(c.get('cantidad')?.value || 0) > 0) &&
      this.totalEstimado() > 0
    );
  }

  // Punto de Venta rápido: 1 clic agrega o suma +1
  agregarDesdePos(prod: CatalogoInsumo): void {
    const stock = prod.inventario?.cantidad_disponible ?? 0;
    if (stock <= 0) {
      this.alert.warning('Sin existencias', `"${prod.nombre}" no tiene stock disponible.`);
      return;
    }

    const existingIdx = this.productosArray.controls.findIndex((c) => Number(c.get('id')?.value) === prod.id);
    if (existingIdx >= 0) {
      const ctrl = this.productosArray.at(existingIdx);
      const actual = Number(ctrl.get('cantidad')?.value || 0);
      if (actual + 1 > stock) {
        this.alert.warning('Límite de stock', `Solo hay ${stock} ${prod.unidad_medida} disponibles de "${prod.nombre}".`);
        return;
      }
      ctrl.patchValue({ cantidad: +(actual + 1).toFixed(2) });
      return;
    }

    const precio = prod.precio_referencia > 0 ? prod.precio_referencia : 100;
    if (this.productosArray.length === 1 && !this.productosArray.at(0).get('id')?.value) {
      this.productosArray.at(0).patchValue({ id: prod.id, cantidad: 1, precio_unitario: precio });
    } else {
      this.productosArray.push(this.crearLinea(prod.id, 1, precio));
    }
  }

  ajustarCantidad(idx: number, delta: number): void {
    const ctrl = this.productosArray.at(idx);
    const actual = Number(ctrl.get('cantidad')?.value || 0);
    const nueva = +(actual + delta).toFixed(2);
    if (nueva <= 0) {
      if (this.productosArray.length > 1) {
        this.quitarProducto(idx);
      } else {
        ctrl.patchValue({ id: null, cantidad: 1, precio_unitario: 100 });
      }
      return;
    }
    ctrl.patchValue({ cantidad: nueva });
  }

  quitarProducto(idx: number): void {
    this.productosArray.removeAt(idx);
  }

  vaciarCarrito(): void {
    while (this.productosArray.length > 1) {
      this.productosArray.removeAt(this.productosArray.length - 1);
    }
    this.productosArray.at(0).patchValue({ id: null, cantidad: 1, precio_unitario: 100 });
  }

  totalEstimado(): number {
    return this.productosArray.controls.reduce((acc, ctrl) => {
      const id = ctrl.get('id')?.value;
      if (!id) return acc;
      const c = Number(ctrl.get('cantidad')?.value || 0);
      const p = Number(ctrl.get('precio_unitario')?.value || 0);
      return acc + c * p;
    }, 0);
  }

  cambioEstimado(): number {
    const recibido = Number(this.form.get('monto_recibido')?.value || 0);
    if (!recibido) return 0;
    return Math.max(0, recibido - this.totalEstimado());
  }

  efectivoInsuficiente(): boolean {
    if (this.form.get('metodo_pago')?.value !== 'Efectivo' || this.form.get('estado_pagos')?.value !== 'Pagado') {
      return false;
    }
    const recibido = this.form.get('monto_recibido')?.value;
    if (recibido === null || recibido === undefined || String(recibido) === '') return false;
    return Number(recibido) < this.totalEstimado();
  }

  // Abrir Modal de Cobro en Tiempo Real
  abrirModalCobro(): void {
    if (!this.carritoValido()) {
      this.alert.warning('Completa el pedido', 'Selecciona un cliente y al menos un producto antes de cobrar.');
      return;
    }
    this.detenerMonitor();
    this.monitorVenta.set(null);
    this.monitorCheckoutUrl.set(null);
    this.monitorPagado.set(false);
    this.monitorReferencia.set(null);
    this.checkoutModalOpen.set(true);
  }

  cerrarModalCobro(): void {
    this.detenerMonitor();
    this.checkoutModalOpen.set(false);
  }

  seleccionarMetodo(m: MetodoPago): void {
    this.form.patchValue({ metodo_pago: m });
    if (m === 'Efectivo') {
      this.form.patchValue({ estado_pagos: 'Pagado' });
    }
    this.form.updateValueAndValidity();
  }

  fijarEfectivo(monto: number): void {
    this.form.patchValue({ monto_recibido: +monto.toFixed(2) });
  }

  sumarBillete(valor: number): void {
    const actual = Number(this.form.get('monto_recibido')?.value || 0);
    this.form.patchValue({ monto_recibido: +(actual + valor).toFixed(2) });
  }

  ngOnInit(): void {
    this.api.getClientes().subscribe((res) => {
      this.clientes.set(res.data);
      if (!this.form.get('id_cliente')?.value && res.data.length > 0) {
        this.form.patchValue({ id_cliente: res.data[0].id });
      }
    });
    this.api.getCatalogo().subscribe((res) => this.catalogo.set(res.data));
    this.cargarPagosConfig();
    this.cargarVentas();
  }

  ngOnDestroy(): void {
    this.detenerMonitor();
  }

  cargarPagosConfig(): void {
    this.api.getPagosConfig().subscribe((cfg) => {
      this.pagosConfig.set(cfg);
      if (!this.form.get('id_cuenta_bancaria')?.value && cfg.cuentas_bancarias.length > 0) {
        this.form.patchValue({ id_cuenta_bancaria: cfg.cuentas_bancarias[0].id });
      }
    });
  }

  // Confirmar cobro desde la Modal de Cobro en Tiempo Real
  confirmarCobro(modoOnline = false): void {
    if (modoOnline) {
      this.form.patchValue({ estado_pagos: 'Pendiente', referencia_pago: '' });
      this.form.updateValueAndValidity();
    }
    if (this.form.invalid || this.efectivoInsuficiente() || this.procesandoCobro()) return;

    this.procesandoCobro.set(true);
    this.api.createVenta(this.form.getRawValue()).subscribe({
      next: (res) => {
        this.procesandoCobro.set(false);
        const venta = res.data;
        this.vaciarCarrito();
        this.form.patchValue({ referencia_pago: '', monto_recibido: null, requiere_factura: false });
        this.api.getCatalogo().subscribe((c) => this.catalogo.set(c.data));
        this.cargarVentas();

        // Activar vista de confirmación / monitor en tiempo real dentro de la misma modal
        this.monitorVenta.set(venta);
        this.monitorPagado.set(venta.estado_pagos === 'Pagado');
        this.monitorReferencia.set(venta.referencia_pago ?? null);

        if (modoOnline) {
          this.iniciarCheckoutEnTiempoReal(venta);
        } else if (venta.estado_pagos === 'Pendiente') {
          this.iniciarPollingEstado(venta.id);
        }
      },
      error: (err) => {
        this.procesandoCobro.set(false);
        const firstErr = Object.values(err.error?.errors || {}).flat()[0] as string | undefined;
        this.alert.error('Cobro rechazado', firstErr || err.error?.message);
      },
    });
  }

  private iniciarCheckoutEnTiempoReal(venta: Venta): void {
    this.api.crearCheckoutOnline(venta.id).subscribe({
      next: (res) => {
        if (this.isSafeGatewayUrl(res.data.checkout_url)) {
          this.monitorCheckoutUrl.set(res.data.checkout_url);
        }
        this.iniciarPollingEstado(venta.id);
      },
      error: (err) => {
        const firstErr = Object.values(err.error?.errors || {}).flat()[0] as string | undefined;
        this.alert.warning('Pasarela pendiente de configurar', firstErr || err.error?.message);
        this.iniciarPollingEstado(venta.id);
      },
    });
  }

  private iniciarPollingEstado(idVenta: number): void {
    this.detenerMonitor();
    this.pollTimer = setInterval(() => {
      this.api.getEstadoPagoVenta(idVenta).subscribe({
        next: (st) => {
          if (st.pagado) {
            this.monitorPagado.set(true);
            this.monitorReferencia.set(st.referencia_pago);
            this.detenerMonitor();
            this.cargarVentas();
            this.alert.success('¡Pago confirmado en tiempo real!', `Venta #${idVenta} conciliada automáticamente.`);
          }
        },
        error: () => undefined,
      });
    }, 3000);
  }

  private detenerMonitor(): void {
    if (this.pollTimer) {
      clearInterval(this.pollTimer);
      this.pollTimer = null;
    }
  }

  confirmarPagoManualEnMonitor(): void {
    const v = this.monitorVenta();
    if (!v) return;
    this.api.updateEstadoVenta(v.id, 'Pagado').subscribe({
      next: () => {
        this.monitorPagado.set(true);
        this.detenerMonitor();
        this.cargarVentas();
        this.alert.success('Pago confirmado', `Venta #${v.id} marcada como Pagada.`);
      },
      error: (err) => this.alert.error('Error al confirmar', err.error?.message),
    });
  }

  abrirLinkCheckout(): void {
    const url = this.monitorCheckoutUrl();
    if (url && this.isSafeGatewayUrl(url)) {
      window.open(url, '_blank', 'noopener,noreferrer');
    }
  }

  async agregarCuentaBancaria(): Promise<void> {
    const bancos = this.pagosConfig()?.bancos_oficiales ?? [];
    const options = bancos
      .map((b) => `<option value="${this.escapeHtml(b.nombre)}">${this.escapeHtml(b.nombre)} (${this.escapeHtml(b.codigo)})</option>`)
      .join('');

    const { value: formVal } = await Swal.fire({
      title: 'Agregar Cuenta Bancaria Oficial (SPEI)',
      html: `
        <div class="text-start small">
          <label class="form-label fw-semibold">Banco oficial *</label>
          <select id="swal-banco" class="form-select form-select-sm mb-2">${options}</select>
          <label class="form-label fw-semibold">Titular / Razón Social *</label>
          <input id="swal-titular" class="form-control form-control-sm mb-2" value="Apiarios del Valle S.P.R. de R.L." />
          <label class="form-label fw-semibold">CLABE Interbancaria (18 dígitos válidos Banxico) *</label>
          <input id="swal-clabe" class="form-control form-control-sm mb-2" maxlength="18" placeholder="Ej. 012290001234567899" />
          <label class="form-label fw-semibold">Número de cuenta (opcional)</label>
          <input id="swal-cuenta" class="form-control form-control-sm" placeholder="Ej. 0154896321" />
        </div>
      `,
      showCancelButton: true,
      confirmButtonText: 'Guardar Banco',
      cancelButtonText: 'Cancelar',
      confirmButtonColor: '#d97706',
      preConfirm: () => {
        const banco = (document.getElementById('swal-banco') as HTMLSelectElement).value;
        const titular = (document.getElementById('swal-titular') as HTMLInputElement).value.trim();
        const clabe = (document.getElementById('swal-clabe') as HTMLInputElement).value.replace(/\D+/g, '');
        const cuenta = (document.getElementById('swal-cuenta') as HTMLInputElement).value.trim();
        if (titular.length < 3 || clabe.length !== 18) {
          Swal.showValidationMessage('Ingresa titular y una CLABE de exactamente 18 dígitos.');
          return null;
        }
        return { banco, titular, clabe, cuenta };
      },
    });

    if (!formVal) return;

    this.api.createCuentaBancaria(formVal).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargarPagosConfig();
      },
      error: (err) => this.alert.error('CLABE o datos rechazados', err.error?.message),
    });
  }

  async eliminarCuentaBancaria(id: number, banco: string): Promise<void> {
    if (!(await this.alert.confirmDelete(`la cuenta bancaria de ${banco}`))) return;
    this.api.deleteCuentaBancaria(id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargarPagosConfig();
      },
      error: (err) => this.alert.error('No se pudo eliminar', err.error?.message),
    });
  }

  copiarTexto(texto: string, etiqueta: string): void {
    navigator.clipboard?.writeText(texto);
    this.alert.success(`${etiqueta} copiado`, texto);
  }

  private escapeHtml(t: string): string {
    return t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  compartirWhatsApp(v: Venta, linkPago?: string | null): void {
    const banco = v.cuenta_bancaria?.banco || this.pagosConfig()?.spei.banco || 'BBVA México';
    const clabe = v.cuenta_bancaria?.clabe || this.pagosConfig()?.spei.clabe || '';
    const ref = `VTA-${String(v.id).padStart(6, '0')}`;
    const msg =
      `Hola ${v.cliente?.nombre || ''}, gracias por tu compra en *Apiarios del Valle* 🍯\n` +
      `• Pedido: *#${v.id}* (${v.fecha})\n` +
      `• Total: *$${Number(v.total).toFixed(2)} MXN*\n` +
      `• Estado: *${v.estado_pagos}*\n` +
      (linkPago ? `\nPaga en línea con tarjeta, OXXO o SPEI aquí:\n${linkPago}` : '') +
      (v.estado_pagos === 'Pendiente' && clabe && !linkPago
        ? `\nDatos SPEI (${banco}):\nCLABE: ${clabe}\nConcepto: PAGO ${ref}`
        : '');
    window.open(`https://wa.me/?text=${encodeURIComponent(msg)}`, '_blank', 'noopener,noreferrer');
  }

  verFichaSpei(v: Venta): void {
    this.api.getFichaSpei(v.id).subscribe({
      next: async (res) => {
        const f = res.data;
        const banco = this.escapeHtml(String(f['banco'] || ''));
        const titular = this.escapeHtml(String(f['titular'] || ''));
        const clabe = this.escapeHtml(String(f['clabe'] || ''));
        const concepto = this.escapeHtml(String(f['concepto'] || ''));
        const monto = Number(f['monto'] || v.total).toFixed(2);
        const cepUrl = String(f['cep_url'] || 'https://www.banxico.org.mx/cep/');

        const result = await Swal.fire({
          title: `Ficha Bancaria SPEI — Venta #${v.id}`,
          html: `
            <div class="text-start small">
              <div class="p-2 bg-light rounded border mb-2">
                <div><strong>Banco oficial:</strong> ${banco}</div>
                <div><strong>Titular:</strong> ${titular}</div>
                <div><strong>CLABE (18 dígitos):</strong> <code class="fs-6">${clabe}</code></div>
                <div><strong>Concepto:</strong> <code>${concepto}</code></div>
                <div><strong>Monto exacto:</strong> <span class="fw-bold text-success">$${monto} MXN</span></div>
              </div>
              <a href="${cepUrl}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-dark w-100">
                <i class="bi bi-patch-check me-1"></i>Validar pago en CEP oficial de Banxico
              </a>
            </div>
          `,
          showCancelButton: true,
          showDenyButton: true,
          confirmButtonText: 'Descargar Ficha PDF',
          denyButtonText: 'Copiar CLABE',
          cancelButtonText: 'Cerrar',
          confirmButtonColor: '#d97706',
          denyButtonColor: '#0f172a',
        });

        if (result.isConfirmed) {
          this.api.descargarFichaSpeiPdf(v.id).subscribe({
            next: () => this.alert.success('Ficha SPEI PDF descargada'),
            error: () => this.alert.error('Error al generar Ficha SPEI PDF'),
          });
        } else if (result.isDenied) {
          this.copiarTexto(String(f['clabe'] || ''), 'CLABE interbancaria');
        }
      },
      error: () => this.alert.error('No se pudo obtener la ficha bancaria SPEI'),
    });
  }

  private isSafeGatewayUrl(url: string): boolean {
    try {
      const parsed = new URL(url);
      return (
        parsed.protocol === 'https:' &&
        (parsed.hostname.endsWith('.mercadopago.com') ||
          parsed.hostname.endsWith('.mercadopago.com.mx') ||
          parsed.hostname === 'mercadopago.com' ||
          parsed.hostname === 'mercadopago.com.mx')
      );
    } catch {
      return false;
    }
  }

  cobrarEnLinea(v: Venta): void {
    this.monitorVenta.set(v);
    this.monitorPagado.set(v.estado_pagos === 'Pagado');
    this.monitorReferencia.set(v.referencia_pago ?? null);
    this.monitorCheckoutUrl.set(null);
    this.checkoutModalOpen.set(true);
    this.iniciarCheckoutEnTiempoReal(v);
  }

  abrirCorteDeCaja(): void {
    const hoyVentas = this.ventas().filter((v) => v.fecha === this.hoy);
    const pagadas = hoyVentas.filter((v) => v.estado_pagos === 'Pagado');
    const sumBy = (m: MetodoPago) =>
      pagadas.filter((v) => v.metodo_pago === m).reduce((acc, v) => acc + Number(v.total || 0), 0);

    const efectivo = sumBy('Efectivo');
    const spei = sumBy('Transferencia bancaria');
    const tarjeta = sumBy('Tarjeta de crédito/débito');
    const oxxo = sumBy('OXXO / Depósito');
    const paypal = sumBy('PayPal');
    const totalCobrado = efectivo + spei + tarjeta + oxxo + paypal;
    const pendiente = hoyVentas
      .filter((v) => v.estado_pagos === 'Pendiente')
      .reduce((acc, v) => acc + Number(v.total || 0), 0);

    void Swal.fire({
      title: `Corte de Caja — ${this.hoy}`,
      html: `
        <div class="text-start small">
          <div class="d-flex justify-content-between py-1 border-bottom"><span>💵 Efectivo en caja</span><strong>$${efectivo.toFixed(2)}</strong></div>
          <div class="d-flex justify-content-between py-1 border-bottom"><span>🏦 Transferencias SPEI</span><strong>$${spei.toFixed(2)}</strong></div>
          <div class="d-flex justify-content-between py-1 border-bottom"><span>💳 Tarjetas</span><strong>$${tarjeta.toFixed(2)}</strong></div>
          <div class="d-flex justify-content-between py-1 border-bottom"><span>🏪 OXXO / Depósito</span><strong>$${oxxo.toFixed(2)}</strong></div>
          <div class="d-flex justify-content-between py-1 border-bottom"><span>🅿️ PayPal</span><strong>$${paypal.toFixed(2)}</strong></div>
          <div class="d-flex justify-content-between py-2 mt-1 bg-success-subtle px-2 rounded text-success fs-6">
            <span><strong>Total Cobrado Hoy (${pagadas.length})</strong></span><strong>$${totalCobrado.toFixed(2)} MXN</strong>
          </div>
          <div class="d-flex justify-content-between py-2 mt-1 bg-warning-subtle px-2 rounded text-dark">
            <span>Pendiente por cobrar hoy</span><strong>$${pendiente.toFixed(2)} MXN</strong>
          </div>
        </div>
      `,
      confirmButtonText: 'Cerrar Corte',
      confirmButtonColor: '#0f172a',
    });
  }

  cargarVentas(): void {
    this.api
      .getVentas({ estado_pagos: this.filtroEstado, metodo_pago: this.filtroMetodo })
      .subscribe((res) => this.ventas.set([...res.data]));
  }

  async marcarPagada(id: number): Promise<void> {
    if (!(await this.alert.confirmAction('Confirmar pago', `¿Marcar la venta #${id} como Pagada?`, 'Sí, marcar pagada'))) return;
    this.api.updateEstadoVenta(id, 'Pagado').subscribe(() => {
      this.alert.success('Estado actualizado a Pagado');
      this.cargarVentas();
    });
  }

  async anular(v: Venta): Promise<void> {
    const ok = await this.alert.confirmAction(
      `¿Anular venta #${v.id}?`,
      `Se devolverá automáticamente el stock al inventario y se registrará en auditoría.`,
      'Sí, anular venta'
    );
    if (!ok) return;
    this.api.deleteVenta(v.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.api.getCatalogo().subscribe((c) => this.catalogo.set(c.data));
        this.cargarVentas();
      },
      error: (err) => this.alert.error('No se pudo anular la venta', err.error?.message),
    });
  }

  descargarComprobante(v: Venta): void {
    this.api.descargarComprobanteFiscalPdf(v.id).subscribe({
      next: () => this.alert.success('Comprobante PDF descargado', `Venta #${v.id}`),
      error: () => this.alert.error('Error al generar comprobante PDF'),
    });
  }

  exportar(endpoint: string, filename: string): void {
    this.api.descargarReporte(endpoint, filename).subscribe({
      next: () => this.alert.success('Reporte descargado', filename),
      error: () => this.alert.error('Error al exportar'),
    });
  }
}
