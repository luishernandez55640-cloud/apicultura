import { Component, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { passwordsMatchValidator } from '../../core/validators/apicultura.validators';
import { OnlyNumbersDirective } from '../../shared/directives/only-numbers.directive';

interface CuentaEncontrada {
  iniciales: string;
  nombre: string;
  canales: Array<{ tipo: 'whatsapp' | 'gmail'; etiqueta: string; destino: string }>;
}

@Component({
  selector: 'app-login',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, RouterLink, OnlyNumbersDirective],
  templateUrl: './login.component.html',
  styleUrl: './login.component.scss',
})
export class LoginComponent {
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  private readonly alert = inject(AlertService);
  private readonly router = inject(Router);

  readonly currentYear = new Date().getFullYear();

  loading = signal(false);
  error = signal('');
  showPassword = signal(false);
  showNewPassword = signal(false);
  capsLockOn = signal(false);

  // Flujo estilo Facebook en 4 pasos: 1=Buscar cuenta, 2=Elegir canal, 3=Ingresar código, 4=Nueva contraseña
  recoveryMode = signal(false);
  recoveryStep = signal<1 | 2 | 3 | 4>(1);
  cuentaEncontrada = signal<CuentaEncontrada | null>(null);
  canalSeleccionado = signal<'whatsapp' | 'gmail'>('whatsapp');
  destinoEnmascarado = signal('');
  whatsappUrl = signal<string | null>(null);
  localCodeHint = signal<string | null>(null);

  form = this.fb.nonNullable.group({
    usuario: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(150)]],
    password: ['', [Validators.required, Validators.minLength(6), Validators.maxLength(128)]],
  });

  lookupForm = this.fb.nonNullable.group({
    identificador: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(150)]],
  });

  codeForm = this.fb.nonNullable.group({
    codigo: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
  });

  passwordForm = this.fb.nonNullable.group(
    {
      password: ['', [Validators.required, Validators.minLength(8), Validators.pattern(/^(?=.*[A-Za-z])(?=.*\d).+$/)]],
      password_confirmation: ['', [Validators.required]],
    },
    { validators: passwordsMatchValidator() }
  );

  onKeyEvent(event: KeyboardEvent): void {
    if (typeof event.getModifierState === 'function') {
      this.capsLockOn.set(event.getModifierState('CapsLock'));
    }
  }

  togglePassword(): void {
    this.showPassword.update((v) => !v);
  }

  toggleNewPassword(): void {
    this.showNewPassword.update((v) => !v);
  }

  passwordStrength(): { label: string; pct: number; cls: string } {
    const val = this.passwordForm.get('password')?.value || '';
    if (!val) return { label: '', pct: 0, cls: '' };
    let score = 0;
    if (val.length >= 8) score++;
    if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
    if (/\d/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val) || val.length >= 12) score++;
    if (score <= 1) return { label: 'Débil', pct: 25, cls: 'bg-danger' };
    if (score === 2) return { label: 'Media', pct: 55, cls: 'bg-warning' };
    if (score === 3) return { label: 'Buena', pct: 80, cls: 'bg-info' };
    return { label: 'Fuerte', pct: 100, cls: 'bg-success' };
  }

  openRecovery(): void {
    this.recoveryMode.set(true);
    this.recoveryStep.set(1);
    this.cuentaEncontrada.set(null);
    this.whatsappUrl.set(null);
    this.localCodeHint.set(null);
    this.error.set('');
    this.lookupForm.reset();
    this.codeForm.reset();
    this.passwordForm.reset();
  }

  closeRecovery(): void {
    this.recoveryMode.set(false);
    this.error.set('');
  }

  noSoyYo(): void {
    this.cuentaEncontrada.set(null);
    this.recoveryStep.set(1);
    this.error.set('');
  }

  submit(): void {
    if (this.form.invalid || this.loading()) return;
    this.loading.set(true);
    this.error.set('');

    const { usuario, password } = this.form.getRawValue();
    this.auth.login(usuario.trim(), password).subscribe({
      next: () => {
        this.loading.set(false);
        this.router.navigate(['/dashboard']);
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(err.error?.message || 'No se pudo iniciar sesión. Verifica tus credenciales.');
      },
    });
  }

  // Paso 1: Buscar cuenta estilo Facebook
  buscarCuenta(): void {
    if (this.lookupForm.invalid || this.loading()) return;
    this.loading.set(true);
    this.error.set('');
    const identificador = this.lookupForm.getRawValue().identificador.trim();

    this.auth.lookupAccount(identificador).subscribe({
      next: (res) => {
        this.loading.set(false);
        this.cuentaEncontrada.set(res.cuenta);
        this.canalSeleccionado.set(res.cuenta.canales[0]?.tipo ?? 'whatsapp');
        this.recoveryStep.set(2);
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(err.error?.message || 'No encontramos ninguna cuenta con esos datos.');
      },
    });
  }

  // Paso 2: Enviar código por el canal elegido (WhatsApp o Correo)
  enviarCodigo(): void {
    if (this.loading()) return;
    this.loading.set(true);
    this.error.set('');
    const identificador = this.lookupForm.getRawValue().identificador.trim();
    const canal = this.canalSeleccionado();

    this.auth.forgotPassword(identificador, canal).subscribe({
      next: (res) => {
        this.loading.set(false);
        this.destinoEnmascarado.set(res.destino_enmascarado || '');
        this.whatsappUrl.set(res.whatsapp_url ?? null);
        this.localCodeHint.set(res.codigo_entorno_local ?? null);
        this.codeForm.reset();
        this.recoveryStep.set(3);
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(err.error?.message || 'No se pudo enviar el código.');
      },
    });
  }

  // Paso 3: Verificar el código de 6 dígitos en el servidor antes de pedir la contraseña
  verificarCodigo(): void {
    if (this.codeForm.invalid || this.loading()) return;
    this.loading.set(true);
    this.error.set('');
    const identificador = this.lookupForm.getRawValue().identificador.trim();
    const codigo = this.codeForm.getRawValue().codigo;

    this.auth.verifyResetCode(identificador, codigo).subscribe({
      next: () => {
        this.loading.set(false);
        this.recoveryStep.set(4);
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(err.error?.message || 'Código incorrecto o expirado.');
      },
    });
  }

  // Paso 4: Guardar nueva contraseña y cerrar sesiones previas
  confirmarNuevaContrasena(): void {
    if (this.passwordForm.invalid || this.loading()) return;
    this.loading.set(true);
    this.error.set('');
    const identificador = this.lookupForm.getRawValue().identificador.trim();
    const codigo = this.codeForm.getRawValue().codigo;
    const { password, password_confirmation } = this.passwordForm.getRawValue();

    this.auth.resetPassword({ identificador, codigo, password, password_confirmation }).subscribe({
      next: (res) => {
        this.loading.set(false);
        this.alert.success('Contraseña actualizada', res.message);
        this.closeRecovery();
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(err.error?.message || 'No se pudo restablecer la contraseña.');
      },
    });
  }
}
