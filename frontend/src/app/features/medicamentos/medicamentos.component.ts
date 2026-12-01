import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { Medicamento } from '../../core/models/api.models';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-medicamentos',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective],
  templateUrl: './medicamentos.component.html',
  styleUrl: './medicamentos.component.scss',
})
export class MedicamentosComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);

  items = signal<Medicamento[]>([]);
  editingId = signal<number | null>(null);

  form = this.fb.nonNullable.group({
    nombre: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(150)]],
    principio_activo: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(150)]],
    enfermedad_objetivo: ['Varroa', Validators.required],
    dosis_recomendada: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(180)]],
    dias_retiro: [0, [Validators.required, Validators.min(0), Validators.max(365)]],
    registro_senasica: [''],
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.getMedicamentos().subscribe((res) => this.items.set([...res.data]));
  }

  editar(m: Medicamento): void {
    this.editingId.set(m.id);
    this.form.patchValue({
      nombre: m.nombre,
      principio_activo: m.principio_activo,
      enfermedad_objetivo: m.enfermedad_objetivo,
      dosis_recomendada: m.dosis_recomendada,
      dias_retiro: m.dias_retiro,
      registro_senasica: m.registro_senasica || '',
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.form.reset({
      nombre: '',
      principio_activo: '',
      enfermedad_objetivo: 'Varroa',
      dosis_recomendada: '',
      dias_retiro: 0,
      registro_senasica: '',
    });
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const payload = this.form.getRawValue();
    const obs = id ? this.api.updateMedicamento(id, payload) : this.api.createMedicamento(payload);

    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => this.alert.error('Error al guardar medicamento', err.error?.message),
    });
  }

  async eliminar(m: Medicamento): Promise<void> {
    if (!(await this.alert.confirmDelete(`el medicamento "${m.nombre}"`))) return;
    this.api.deleteMedicamento(m.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }
}
