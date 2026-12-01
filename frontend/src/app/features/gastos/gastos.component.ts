import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AlertService } from '../../core/services/alert.service';
import { Apiario, Gasto } from '../../core/models/api.models';
import { noFechaFuturaValidator } from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-gastos',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective],
  templateUrl: './gastos.component.html',
  styleUrl: './gastos.component.scss',
})
export class GastosComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);

  items = signal<Gasto[]>([]);
  apiarios = signal<Apiario[]>([]);
  editingId = signal<number | null>(null);
  showForm = signal(true);
  hoy = new Date().toISOString().slice(0, 10);

  kpis = computed(() => {
    const list = this.items();
    const total = list.reduce((s, g) => s + Number(g.monto || 0), 0);
    const byCat = new Map<string, number>();
    list.forEach((g) => byCat.set(g.categoria, (byCat.get(g.categoria) || 0) + Number(g.monto || 0)));
    let topCategoria = 'Sin registros';
    let topMonto = 0;
    byCat.forEach((v, k) => {
      if (v > topMonto) {
        topMonto = v;
        topCategoria = k;
      }
    });
    return { total, count: list.length, topCategoria };
  });

  form = this.fb.group({
    id_apiario: [null as number | null],
    concepto: ['', [Validators.required, Validators.minLength(3)]],
    categoria: ['Combustible', Validators.required],
    monto: [100, [Validators.required, Validators.min(1)]],
    fecha: [this.hoy, [Validators.required, noFechaFuturaValidator()]],
  });

  ngOnInit(): void {
    this.api.getApiarios().subscribe((r) => this.apiarios.set(r.data));
    this.cargar();
  }

  cargar(): void {
    this.api.getGastos().subscribe((r) => this.items.set([...r.data]));
  }

  editar(g: Gasto): void {
    this.showForm.set(true);
    this.editingId.set(g.id);
    this.form.patchValue({
      id_apiario: g.id_apiario ?? null,
      concepto: g.concepto,
      categoria: g.categoria,
      monto: Number(g.monto),
      fecha: g.fecha,
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.form.reset({ id_apiario: null, concepto: '', categoria: 'Combustible', monto: 100, fecha: this.hoy });
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const payload = this.form.getRawValue() as Partial<Gasto>;
    const obs = id ? this.api.updateGasto(id, payload) : this.api.createGasto(payload);
    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => this.alert.error('Error al guardar gasto', err.error?.message),
    });
  }

  async eliminar(g: Gasto): Promise<void> {
    if (!(await this.alert.confirmDelete(`el gasto "${g.concepto}"`))) return;
    this.api.deleteGasto(g.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }
}
