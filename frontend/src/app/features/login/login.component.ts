import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthService, RecoveryChannel } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import {
  noControlCharsValidator,
  noWhitespaceOnlyValidator,
  PASSWORD_EMPRESARIAL_PATTERN,
  passwordsMatchValidator,
} from '../../core/validators/apicultura.validators';
import { OnlyNumbersDirective } from '../../shared/directives/only-numbers.directive';

interface CuentaEncontrada {
  iniciales: string;
  nombre: string;
  canales: RecoveryChannel[];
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
  private readonly destroyRef = inject(DestroyRef);

  readonly currentYear = new Date().getFullYear();

  loading = signal(false);
  error = signal('');
  warning = signal('');
  showPassword = signal(false);
  showNewPassword = signal(false);
  capsLockOn = signal(false);

  // Temporizadores de seguridad (bloqueo de cuenta / rate-limit y cooldown de reenvío OTP)
  lockoutSeconds = signal(0);
  resendCooldown = signal(0);
  private lockoutTimer: ReturnType<typeof setInterval> | null = null;
  private resendTimer: ReturnType<typeof setInterval> | null = null;

  // Flujo de recuperación en 4 pasos: 1=Buscar cuenta, 2=Elegir canal, 3=Ingresar código, 4=Nueva contraseña
  recoveryMode = signal(false);
  recoveryStep = signal<1 | 2 | 3 | 4>(1);
  cuentaEncontrada = signal<CuentaEncontrada | null>(null);
  canalSeleccionado = signal<'whatsapp' | 'gmail'>('gmail');
  destinoEnmascarado = signal('');
  whatsappUrl = signal<string | null>(null);
  localCodeHint = signal<string | null>(null);

  form = this.fb.nonNullable.group({
    usuario: [
      '',
      [
        Validators.required,
        noWhitespaceOnlyValidator(3),
        noControlCharsValidator(),
        Validators.minLength(3),
        Validators.maxLength(150),
      ],
    ],
    password: [
      '',
      [Validators.required, Validators.minLength(6), Validators.maxLength(128)],
    ],
  });

  lookupForm = this.fb.nonNullable.group({
    identificador: [
      '',
      [
        Validators.required,
        noWhitespaceOnlyValidator(3),
        noControlCharsValidator(),
        Validators.minLength(3),
        Validators.maxLength(150),
      ],
    ],
  });

  codeForm = this.fb.nonNullable.group({
    codigo: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
  });

  passwordForm = this.fb.nonNullable.group(
    {
      password: [
        '',
        [
          Validators.required,
          Validators.minLength(8),
          Validators.maxLength(128),
          Validators.pattern(PASSWORD_EMPRESARIAL_PATTERN),
        ],
      ],
      password_confirmation: ['', [Validators.required]],
    },
    { validators: passwordsMatchValidator() }
  );

  constructor() {
    this.destroyRef.onDestroy(() => {
      if (this.lockoutTimer) clearInterval(this.lockoutTimer);
      if (this.resendTimer) clearInterval(this.resendTimer);
    });
  }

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

  passwordChecks(): { length: boolean; upper: boolean; lower: boolean; number: boolean; symbol: boolean } {
    const val = this.passwordForm.get('password')?.value || '';
    return {
      length: val.length >= 8 && val.length <= 128,
      upper: /[A-Z]/.test(val),
      lower: /[a-z]/.test(val),
      number: /\d/.test(val),
      symbol: /[^A-Za-z0-9]/.test(val),
    };
  }

  passwordStrength(): { label: string; pct: number; cls: string } {
    const val = this.passwordForm.get('password')?.value || '';
    if (!val) return { label: '', pct: 0, cls: '' };
    const checks = this.passwordChecks();
    let score = 0;
    if (checks.length) score++;
    if (checks.upper && checks.lower) score++;
    if (checks.number) score++;
    if (checks.symbol) score++;
    if (val.length >= 12) score++;
    if (score <= 1) return { label: 'Débil', pct: 20, cls: 'bg-danger' };
    if (score === 2) return { label: 'Regular', pct: 45, cls: 'bg-warning' };
    if (score === 3) return { label: 'Media', pct: 70, cls: 'bg-info' };
    if (score === 4) return { label: 'Fuerte', pct: 90, cls: 'bg-primary' };
    return { label: 'Excelente', pct: 100, cls: 'bg-success' };
  }

  formatCountdown(totalSeconds: number): string {
    const mins = Math.floor(totalSeconds / 60);
    const secs = totalSeconds % 60;
    if (mins > 0) {
      return `${mins}:${secs.toString().padStart(2, '0')} min`;
    }
    return `${secs}s`;
  }

  private startLockoutCountdown(seconds: number): void {
    if (this.lockoutTimer) clearInterval(this.lockoutTimer);
    this.lockoutSeconds.set(Math.max(0, Math.ceil(seconds)));
    if (this.lockoutSeconds() <= 0) return;

    this.lockoutTimer = setInterval(() => {
      this.lockoutSeconds.update((s) => {
        if (s <= 1) {
          if (this.lockoutTimer) clearInterval(this.lockoutTimer);
          this.lockoutTimer = null;
          return 0;
        }
        return s - 1;
      });
    }, 1000);
  }

  private startResendCooldown(seconds: number): void {
    if (this.resendTimer) clearInterval(this.resendTimer);
    this.resendCooldown.set(Math.max(0, Math.ceil(seconds)));
    if (this.resendCooldown() <= 0) return;

    this.resendTimer = setInterval(() => {
      this.resendCooldown.update((s) => {
        if (s <= 1) {
          if (this.resendTimer) clearInterval(this.resendTimer);
          this.resendTimer = null;
          return 0;
        }
        return s - 1;
      });
    }, 1000);
  }

  openRecovery(): void {
    this.recoveryMode.set(true);
    this.recoveryStep.set(1);
    this.cuentaEncontrada.set(null);
    this.whatsappUrl.set(null);
    this.localCodeHint.set(null);
    this.error.set('');
    this.warning.set('');
    this.lookupForm.reset();
    this.codeForm.reset();
    this.passwordForm.reset();
  }

  closeRecovery(): void {
    this.recoveryMode.set(false);
    this.error.set('');
    this.warning.set('');
  }

  noSoyYo(): void {
    this.cuentaEncontrada.set(null);
    this.recoveryStep.set(1);
    this.error.set('');
  }

  submit(): void {
    if (this.form.invalid || this.loading() || this.lockoutSeconds() > 0) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading.set(true);
    this.error.set('');
    this.warning.set('');

    const { usuario, password } = this.form.getRawValue();
    this.auth.login(usuario.trim(), password).subscribe({
      next: () => {
        this.loading.set(false);
        this.router.navigate(['/dashboard']);
      },
      error: (err) => {
        this.loading.set(false);
        // Seguridad: limpiar el campo contraseña tras fallo de autenticación
        this.form.controls.password.setValue('');
        this.form.controls.password.markAsUntouched();

        this.error.set(err.error?.message || 'No se pudo iniciar sesión. Verifica tus credenciales.');
        if (err.error?.warning) {
          this.warning.set(err.error.warning);
        }
        if (
          (err.status === 423 || err.status === 429 || err.error?.account_locked) &&
          typeof err.error?.retry_after_seconds === 'number'
        ) {
          this.startLockoutCountdown(err.error.retry_after_seconds);
        }
      },
    });
  }

  // Paso 1: Buscar cuenta
  buscarCuenta(): void {
    if (this.lookupForm.invalid || this.loading()) {
      this.lookupForm.markAllAsTouched();
      return;
    }
    this.loading.set(true);
    this.error.set('');
    const identificador = this.lookupForm.getRawValue().identificador.trim();

    this.auth.lookupAccount(identificador).subscribe({
      next: (res) => {
        this.loading.set(false);
        this.cuentaEncontrada.set(res.cuenta);
        // Priorizar un canal que esté configurado y disponible en producción
        const canalActivo = res.cuenta.canales.find((c) => c.disponible !== false) ?? res.cuenta.canales[0];
        this.canalSeleccionado.set(canalActivo?.tipo ?? 'gmail');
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
    if (this.loading() || this.resendCooldown() > 0) return;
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
        this.startResendCooldown(res.cooldown_seconds ?? 60);
        this.recoveryStep.set(3);
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(err.error?.message || 'No se pudo enviar el código de verificación.');
        if (err.status === 429 && typeof err.error?.retry_after_seconds === 'number') {
          this.startResendCooldown(err.error.retry_after_seconds);
        }
      },
    });
  }

  // Paso 3: Verificar el código de 6 dígitos en el servidor antes de pedir la contraseña
  verificarCodigo(): void {
    if (this.codeForm.invalid || this.loading()) {
      this.codeForm.markAllAsTouched();
      return;
    }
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
    if (this.passwordForm.invalid || this.loading()) {
      this.passwordForm.markAllAsTouched();
      return;
    }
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
