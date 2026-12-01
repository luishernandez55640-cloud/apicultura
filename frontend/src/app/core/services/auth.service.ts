import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Router } from '@angular/router';
import { BehaviorSubject, Observable, tap } from 'rxjs';
import { environment } from '../../../environments/environment';
import { LoginResponse, RolUsuario, Usuario } from '../models/api.models';

const TOKEN_KEY = 'apicultura_jwt';
const USER_KEY = 'apicultura_user';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);

  private readonly userSubject = new BehaviorSubject<Usuario | null>(this.loadStoredUser());
  readonly currentUser$ = this.userSubject.asObservable();

  get token(): string | null {
    return sessionStorage.getItem(TOKEN_KEY);
  }

  get currentUser(): Usuario | null {
    return this.userSubject.value;
  }

  get isAuthenticated(): boolean {
    return !!this.token && !!this.currentUser;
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
      rol: string;
      canales: Array<{ tipo: 'whatsapp' | 'gmail'; etiqueta: string; destino: string }>;
    };
  }> {
    return this.http.post<{
      cuenta: {
        iniciales: string;
        nombre: string;
        rol: string;
        canales: Array<{ tipo: 'whatsapp' | 'gmail'; etiqueta: string; destino: string }>;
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
    whatsapp_url?: string | null;
    codigo_entorno_local?: string;
  }> {
    return this.http.post<{
      message: string;
      canal?: string;
      destino_enmascarado?: string;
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
    const raw = sessionStorage.getItem(USER_KEY);
    if (!raw) return null;
    try {
      return JSON.parse(raw) as Usuario;
    } catch {
      return null;
    }
  }
}
