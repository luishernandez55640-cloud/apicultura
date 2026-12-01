import { CanActivateFn, Router } from '@angular/router';
import { inject } from '@angular/core';
import { AuthService } from '../services/auth.service';
import { RolUsuario } from '../models/api.models';

export const roleGuard: CanActivateFn = (route) => {
  const auth = inject(AuthService);
  const router = inject(Router);
  const roles = (route.data['roles'] as RolUsuario[] | undefined) ?? [];

  if (!auth.isAuthenticated) {
    return router.createUrlTree(['/login']);
  }

  if (roles.length === 0 || auth.hasRole(roles)) {
    return true;
  }

  return router.createUrlTree(['/dashboard']);
};
