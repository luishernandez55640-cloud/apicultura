import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink } from '@angular/router';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { AlertaSanitaria, Colmena, Medicamento, Tratamiento } from '../../core/models/api.models';
import { fechaRetiroMayorIgualValidator, noFechaFuturaValidator } from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

const ENFERMEDADES_BASE = [
  'Varroa',
  'Pequeño Escarabajo (PEC)',
  'Polilla de la cera',
  'Loque americana',
  'Loque europea',
  'Nosemosis',
];

@Component({
  selector: 'app-sanidad',
  standalone: true,
  imports: [CommonModule, RouterLink, FormsModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective],
  templateUrl: './sanidad.component.html',
  styleUrl: './sanidad.component.scss',
})
export class SanidadComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);

  colmenas = signal<Colmena[]>([]);
  medicamentos = signal<Medicamento[]>([]);
  medicamentoSeleccionado = signal<Medicamento | null>(null);
  tratamientos = signal<Tratamiento[]>([]);
  alertas = signal<AlertaSanitaria[]>([]);
  enfermedades = signal<string[]>([...ENFERMEDADES_BASE]);
  mostrarNuevaEnfermedad = signal(false);
  nuevaEnfermedad = '';
  editingId = signal<number | null>(null);
  hoy = new Date().toISOString().slice(0, 10);

  form = this.fb.group(
    {
      id_colmena: [null as number | null, Validators.required],
      enfermedad: ['Varroa', Validators.required],
      medicamento: ['', [Validators.required, Validators.minLength(2)]],
      fecha_aplicacion: [this.hoy, [Validators.required, noFechaFuturaValidator()]],
      fecha_retiro: [this.hoy, Validators.required],
      observaciones: [''],
    },
    { validators: fechaRetiroMayorIgualValidator('fecha_aplicacion', 'fecha_retiro') }
  );

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.getColmenas().subscribe((res) => this.colmenas.set(res.data));
    this.api.getMedicamentos().subscribe((res) => this.medicamentos.set(res.data));
    this.api.getTratamientos().subscribe((res) => {
      this.tratamientos.set([...res.data]);
      const existentes = new Set(this.enfermedades());
      res.data.forEach((t) => {
        if (t.enfermedad && !existentes.has(t.enfermedad)) {
          existentes.add(t.enfermedad);
        }
      });
      this.enfermedades.set(Array.from(existentes));
    });
    this.api.getAlertasSanitarias().subscribe((res) => this.alertas.set(res.data));
  }

  agregarEnfermedad(): void {
    const valor = this.nuevaEnfermedad.trim();
    if (valor.length < 2 || valor.length > 100) {
      this.alert.error('Nombre inválido', 'Escribe entre 2 y 100 caracteres para la enfermedad o plaga.');
      return;
    }
    const existente = this.enfermedades().find((e) => e.toLowerCase() === valor.toLowerCase());
    if (!existente) {
      this.enfermedades.update((lista) => [...lista, valor]);
    }
    this.form.patchValue({ enfermedad: existente ?? valor });
    this.nuevaEnfermedad = '';
    this.mostrarNuevaEnfermedad.set(false);
    this.alert.success('Enfermedad / plaga lista', `Se seleccionó "${existente ?? valor}".`);
  }

  onMedicamentoChange(): void {
    const nombre = this.form.get('medicamento')?.value || '';
    const med = this.medicamentos().find((m) => m.nombre === nombre) ?? null;
    this.medicamentoSeleccionado.set(med);
    if (med) {
      this.form.patchValue({ enfermedad: med.enfermedad_objetivo });
      this.recalcularFechaRetiro();
    }
  }

  recalcularFechaRetiro(): void {
    const med = this.medicamentoSeleccionado();
    const fechaApp = this.form.get('fecha_aplicacion')?.value;
    if (!med || !fechaApp) return;
    const base = new Date(`${fechaApp}T12:00:00`);
    if (Number.isNaN(base.getTime())) return;
    base.setDate(base.getDate() + med.dias_retiro);
    this.form.patchValue({ fecha_retiro: base.toISOString().slice(0, 10) });
  }

  editar(t: Tratamiento): void {
    this.editingId.set(t.id);
    this.form.patchValue({
      id_colmena: t.id_colmena,
      enfermedad: t.enfermedad,
      medicamento: t.medicamento,
      fecha_aplicacion: t.fecha_aplicacion,
      fecha_retiro: t.fecha_retiro,
      observaciones: t.observaciones || '',
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.form.reset({
      id_colmena: null,
      enfermedad: 'Varroa',
      medicamento: '',
      fecha_aplicacion: this.hoy,
      fecha_retiro: this.hoy,
      observaciones: '',
    });
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const payload = this.form.getRawValue() as Partial<Tratamiento>;
    const obs = id ? this.api.updateTratamiento(id, payload) : this.api.createTratamiento(payload);

    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => this.alert.error('Error al guardar tratamiento', err.error?.message),
    });
  }

  async eliminar(t: Tratamiento): Promise<void> {
    if (!(await this.alert.confirmDelete(`el tratamiento de ${t.enfermedad} (${t.medicamento})`))) return;
    this.api.deleteTratamiento(t.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }

  exportarPdf(): void {
    this.api.descargarReporte('pdf/sanidad', 'bitacora_sanidad_senasica.pdf').subscribe({
      next: () => this.alert.success('Bitácora SENASICA (PDF) descargada'),
      error: () => this.alert.error('Error al generar PDF'),
    });
  }

  exportarExcel(): void {
    this.api.descargarReporte('excel/sanidad', 'bitacora_sanidad_senasica.xlsx').subscribe({
      next: () => this.alert.success('Bitácora SENASICA (Excel) descargada'),
      error: () => this.alert.error('Error al generar Excel'),
    });
  }
}
