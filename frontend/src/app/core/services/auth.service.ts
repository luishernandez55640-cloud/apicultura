import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Router } from '@angular/router';
import { BehaviorSubject, Observable, tap } from 'rxjs';
import { environment } from '../../../environments/environment';
import { LoginResponse, RolUsuario, Usuario } from '../models/api.models';

const TOKEN_KEY = 'apicultura_jwt';
const USER_KEY = 'apicultura_user';

export interface RecoveryChannel {
  tipo: 'whatsapp' | 'gmail';
  etiqueta: string;
  destino: string;
  disponible?: boolean;
}

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);

  private readonly userSubject = new BehaviorSubject<Usuario | null>(this.loadStoredUser());
  readonly currentUser$ = this.userSubject.asObservable();

  get token(): string | null {
    const raw = sessionStorage.getItem(TOKEN_KEY);
    if (!raw) return null;
    if (this.isTokenExpired(raw)) {
      this.clearSession();
      return null;
    }
    return raw;
  }

  get currentUser(): Usuario | null {
    return this.userSubject.value;
  }

  get isAuthenticated(): boolean {
    return !!this.token && !!this.currentUser;
  }

  isTokenExpired(token: string): boolean {
    try {
      const parts = token.split('.');
      if (parts.length !== 3) return true;
      const base64 = parts[1].replace(/-/g, '+').replace(/_/g, '/');
      const padded = base64 + '='.repeat((4 - (base64.length % 4)) % 4);
      const payload = JSON.parse(atob(padded)) as { exp?: number };
      if (typeof payload.exp !== 'number') return true;
      // Margen de 5 segundos para evitar carreras justo al expirar
      return Math.floor(Date.now() / 1000) >= payload.exp - 5;
    } catch {
      return true;
    }
  }

  hasRole(roles: RolUsuario[]): boolean {
    const user = this.currentUser;
    return !!user && roles.includes(user.rol);
  }

  login(usuario: string, password: string): Observable<LoginResponse> {
    return this.http
      .post<LoginResponse>(`${environment.apiUrl}/auth/login`, { usuario, password })
      .pipe(
        tap((res) => {
          sessionStorage.setItem(TOKEN_KEY, res.token);
          sessionStorage.setItem(USER_KEY, JSON.stringify(res.user));
          this.userSubject.next(res.user);
        })
      );
  }

  lookupAccount(identificador: string): Observable<{
    cuenta: {
      iniciales: string;
      nombre: string;
      canales: RecoveryChannel[];
    };
  }> {
    return this.http.post<{
      cuenta: {
        iniciales: string;
        nombre: string;
        canales: RecoveryChannel[];
      };
    }>(`${environment.apiUrl}/auth/lookup-account`, { identificador });
  }

  verifyResetCode(identificador: string, codigo: string): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${environment.apiUrl}/auth/verify-reset-code`, {
      identificador,
      codigo,
    });
  }

  forgotPassword(
    identificador: string,
    canal: 'whatsapp' | 'gmail'
  ): Observable<{
    message: string;
    canal?: string;
    destino_enmascarado?: string;
    cooldown_seconds?: number;
    whatsapp_url?: string | null;
    codigo_entorno_local?: string;
  }> {
    return this.http.post<{
      message: string;
      canal?: string;
      destino_enmascarado?: string;
      cooldown_seconds?: number;
      whatsapp_url?: string | null;
      codigo_entorno_local?: string;
    }>(`${environment.apiUrl}/auth/forgot-password`, { identificador, canal });
  }

  resetPassword(payload: {
    identificador: string;
    codigo: string;
    password: string;
    password_confirmation: string;
  }): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${environment.apiUrl}/auth/reset-password`, payload);
  }

  logout(): void {
    const token = this.token;
    if (token) {
      this.http.post(`${environment.apiUrl}/auth/logout`, {}).subscribe({
        error: () => undefined,
      });
    }
    this.clearSession();
    this.router.navigate(['/login']);
  }

  clearSession(): void {
    sessionStorage.removeItem(TOKEN_KEY);
    sessionStorage.removeItem(USER_KEY);
    this.userSubject.next(null);
  }

  private loadStoredUser(): Usuario | null {
    const rawToken = sessionStorage.getItem(TOKEN_KEY);
    if (!rawToken || this.isTokenExpired(rawToken)) {
      sessionStorage.removeItem(TOKEN_KEY);
      sessionStorage.removeItem(USER_KEY);
      return null;
    }

    const raw = sessionStorage.getItem(USER_KEY);
    if (!raw) return null;
    try {
      return JSON.parse(raw) as Usuario;
    } catch {
      return null;
    }
  }
}
