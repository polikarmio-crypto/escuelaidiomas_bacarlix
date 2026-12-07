'use client';

import React, { createContext, useContext, useState, useEffect } from 'react';

export type RolUsuario =
  | 'ADMIN'
  | 'JEFE_ACADEMICO'
  | 'DOCENTE'
  | 'SECRETARIA'
  | 'CAJERO'
  | 'ALMACENERO'
  | 'ESTUDIANTE';

export interface UsuarioActual {
  id: number;
  nombre: string;
  email: string;
  ci: string;
  rol: RolUsuario;
  tituloRol: string;
  subtitulo: string;
  id_estudiante?: number | null;
  id_docente?: number | null;
  token?: string;
}

export interface InfoRolConfig {
  id: RolUsuario;
  titulo: string;
  badge: string;
  nombrePorDefecto: string;
  emailPorDefecto: string;
  ciPorDefecto: string;
  pinSeguridad: string;
  descripcion: string;
  color: string;
  rutasPermitidas: string[];
}

export function normalizarRolFrontend(rol?: string | null): RolUsuario {
  const clean = String(rol || '')
    .trim()
    .toUpperCase()
    .replace(/[\s\-_]+/g, '');
  switch (clean) {
    case 'ADMIN':
    case 'ADMINISTRADOR':
      return 'ADMIN';
    case 'JEFEACADEMICO':
      return 'JEFE_ACADEMICO';
    case 'DOCENTE':
      return 'DOCENTE';
    case 'SECRETARIA':
      return 'SECRETARIA';
    case 'CAJERO':
      return 'CAJERO';
    case 'ALMACENERO':
      return 'ALMACENERO';
    case 'ESTUDIANTE':
    default:
      return 'ESTUDIANTE';
  }
}

export const ROLES_CONFIG: Record<RolUsuario, InfoRolConfig> = {
  ADMIN: {
    id: 'ADMIN',
    titulo: 'Administrador del Sistema',
    badge: 'Administrador del Sistema',
    nombrePorDefecto: 'Cnl. DAEN. Roberto Méndez Silva',
    emailPorDefecto: 'admin.mendez@ejercito.mil.bo',
    ciPorDefecto: '3490218 LP',
    pinSeguridad: '9999',
    descripcion: 'Administra los catálogos base del sistema: gestiones, idiomas, aulas y aforos, horarios, modalidades, tipos de programa y tipos de pago.',
    color: '#eab308',
    rutasPermitidas: ['/', '/login', '/dashboard', '/catalogos', '/estructura', '/docentes', '/estudiantes', '/paralelos', '/inscripciones', '/calificaciones', '/asistencia', '/cajas', '/almacen', '/metodos-numericos', '/logs', '/personal', '/configuracion'],
  },
  JEFE_ACADEMICO: {
    id: 'JEFE_ACADEMICO',
    titulo: 'Jefe Académico',
    badge: 'Jefatura Académica y Curricular',
    nombrePorDefecto: 'Tcnl. DEM. Hugo Banzer Rivera',
    emailPorDefecto: 'jef.banzer@ejercito.mil.bo',
    ciPorDefecto: '2948102 LP',
    pinSeguridad: '5050',
    descripcion: 'Planifica programas, niveles y libros; registra docentes e idiomas; inscribe alumnos validando cupos; apertura paralelos y supervisa actas y exámenes de nivel.',
    color: '#3b82f6',
    rutasPermitidas: ['/', '/login', '/dashboard', '/estructura', '/docentes', '/estudiantes', '/paralelos', '/inscripciones', '/calificaciones', '/asistencia', '/metodos-numericos', '/logs', '/personal', '/configuracion'],
  },
  DOCENTE: {
    id: 'DOCENTE',
    titulo: 'Docente / Catedrático',
    badge: 'Cuerpo Docente y Evaluación',
    nombrePorDefecto: 'Prof. Fernando Ríos Torrico',
    emailPorDefecto: 'doc.rios@ejercito.mil.bo',
    ciPorDefecto: '4820194 CB',
    pinSeguridad: '1010',
    descripcion: 'Consulta sus paralelos y su cronograma de rotación; registra partes de asistencia y calificaciones bajo normativa institucional.',
    color: '#10b981',
    rutasPermitidas: ['/', '/login', '/dashboard', '/paralelos', '/calificaciones', '/asistencia', '/configuracion'],
  },
  SECRETARIA: {
    id: 'SECRETARIA',
    titulo: 'Secretaría Académica',
    badge: 'Secretaría y Registro Estudiantil',
    nombrePorDefecto: 'Sgto. 1ro. Patricia Morales Guzmán',
    emailPorDefecto: 'sec.morales@ejercito.mil.bo',
    ciPorDefecto: '5190283 LP',
    pinSeguridad: '2020',
    descripcion: 'Gestiona preinscripciones, actualización de expedientes estudiantiles, matrículas en paralelos, consulta de notas y emisión de fichas de atención.',
    color: '#8b5cf6',
    rutasPermitidas: ['/', '/login', '/dashboard', '/estudiantes', '/inscripciones', '/paralelos', '/docentes', '/calificaciones', '/cajas', '/configuracion'],
  },
  CAJERO: {
    id: 'CAJERO',
    titulo: 'Cajero / Ventanilla',
    badge: 'Gestión de Cajas y Recaudaciones',
    nombrePorDefecto: 'Sof. My. David Choquehuanca',
    emailPorDefecto: 'caj.choquehuanca@ejercito.mil.bo',
    ciPorDefecto: '5920148 LP',
    pinSeguridad: '3030',
    descripcion: 'Controla el flujo de atención en ventanilla, atiende turnos convocados, procesa cobros y emite comprobantes oficiales.',
    color: '#f59e0b',
    rutasPermitidas: ['/', '/login', '/dashboard', '/cajas', '/configuracion'],
  },
  ALMACENERO: {
    id: 'ALMACENERO',
    titulo: 'Encargado de Almacén',
    badge: 'Almacén e Inventario de Textos',
    nombrePorDefecto: 'Sgto. 2do. Marcelo Justiniano',
    emailPorDefecto: 'alm.justiniano@ejercito.mil.bo',
    ciPorDefecto: '6019284 SC',
    pinSeguridad: '4040',
    descripcion: 'Supervisa las existencias físicas de textos, registra movimientos de entrada y salida de depósito y gestiona órdenes de reposición.',
    color: '#ec4899',
    rutasPermitidas: ['/', '/login', '/dashboard', '/almacen', '/configuracion'],
  },
  ESTUDIANTE: {
    id: 'ESTUDIANTE',
    titulo: 'Estudiante (Civil / Militar)',
    badge: 'Consultas Académicas y Turnos en Caja',
    nombrePorDefecto: 'Cad. Carlos Fernando Mamani',
    emailPorDefecto: 'est.mamani@ejercito.mil.bo',
    ciPorDefecto: '6849201 LP',
    pinSeguridad: '',
    descripcion: 'Consulta su historial de avance curricular y calificaciones, sus cursos inscritos, y solicita turnos digitales para trámites en ventanilla.',
    color: '#06b6d4',
    rutasPermitidas: ['/', '/login', '/dashboard', '/calificaciones', '/cajas', '/inscripciones', '/configuracion'],
  },
};

export function isEndpointAuthorizedForRole(url: string, rol: RolUsuario): boolean {
  const path = url.split('?')[0];
  if (!path.includes('/api/v1/')) return true;

  if (
    path.includes('/api/v1/health') ||
    path.includes('/api/v1/auth/login') ||
    path.includes('/api/v1/auth/google') ||
    path.includes('/api/v1/auth/logout') ||
    path.includes('/api/v1/auth/consultar-credenciales')
  ) {
    return true;
  }

  if (path.includes('/api/v1/dashboard') || path.includes('/api/v1/catalogos') || path.includes('/api/v1/logs/frontend')) {
    return true;
  }

  if (path.includes('/api/v1/personal') || path.includes('/api/v1/backups') || path.includes('/api/v1/logs/')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO';
  }
  if (path.includes('/api/v1/docentes/alertas/rotacion')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO';
  }
  if (path.includes('/api/v1/almacen/')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO' || rol === 'ALMACENERO';
  }
  if (path.includes('/api/v1/cajas/pagos')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO' || rol === 'CAJERO';
  }
  if (path.includes('/api/v1/cajas')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO' || rol === 'SECRETARIA' || rol === 'CAJERO' || rol === 'ESTUDIANTE';
  }
  if (path.includes('/api/v1/metodos-numericos')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO' || rol === 'DOCENTE';
  }
  if (path.includes('/api/v1/asistencia')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO' || rol === 'SECRETARIA' || rol === 'DOCENTE';
  }
  if (path.includes('/api/v1/estudiantes')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO' || rol === 'SECRETARIA' || rol === 'DOCENTE' || rol === 'CAJERO' || rol === 'ESTUDIANTE';
  }
  if (path.includes('/api/v1/inscripciones')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO' || rol === 'SECRETARIA' || rol === 'CAJERO' || rol === 'ESTUDIANTE';
  }
  if (path.includes('/api/v1/docentes') || path.includes('/api/v1/paralelos') || path.includes('/api/v1/estructura') || path.includes('/api/v1/calificaciones')) {
    return rol === 'ADMIN' || rol === 'JEFE_ACADEMICO' || rol === 'SECRETARIA' || rol === 'DOCENTE' || rol === 'ESTUDIANTE';
  }
  if (path.includes('/api/v1/reportes/')) {
    return rol !== 'ESTUDIANTE';
  }

  return rol === 'ADMIN';
}

interface AuthRoleContextType {
  usuario: UsuarioActual;
  autenticado: boolean;
  hidratado: boolean;
  token: string | null;
  rolActivo: RolUsuario;
  rolConfig: InfoRolConfig;
  esAdmin: boolean;
  esJefeAcademico: boolean;
  esDocente: boolean;
  esSecretaria: boolean;
  esCajero: boolean;
  esAlmacenero: boolean;
  esEstudiante: boolean;
  canAccessRoute: (pathname: string) => boolean;
  cambiarRol: (nuevoRol: RolUsuario) => void;
  iniciarSesion: (datos: Partial<UsuarioActual> & { rol: RolUsuario }) => void;
  cerrarSesion: () => void;
}

const AuthRoleContext = createContext<AuthRoleContextType | undefined>(undefined);

function ensureFetchAuthPatched() {
  if (typeof window === 'undefined') return;
  const w = window as unknown as { __eieFetchPatched?: boolean };
  if (w.__eieFetchPatched) return;
  w.__eieFetchPatched = true;
  const originalFetch = window.fetch.bind(window);
  window.fetch = (input: RequestInfo | URL, init?: RequestInit) => {
    const url = typeof input === 'string' ? input : input instanceof Request ? input.url : input.toString();
    if (url.includes('/api/v1/')) {
      try {
        const token = sessionStorage.getItem('eie_token');
        if (token) {
          const headers = new Headers(init?.headers || (input instanceof Request ? input.headers : undefined));
          if (!headers.has('Authorization')) {
            headers.set('Authorization', `Bearer ${token}`);
          }
          return originalFetch(input, { ...init, headers });
        }
      } catch (e) {}
    }
    return originalFetch(input, init);
  };
}

ensureFetchAuthPatched();

export function AuthRoleProvider({ children }: { children: React.ReactNode }) {
  ensureFetchAuthPatched();
  const [hidratado, setHidratado] = useState(false);
  const [autenticado, setAutenticado] = useState(false);
  const [token, setToken] = useState<string | null>(null);
  const [rolActivo, setRolActivo] = useState<RolUsuario>('ESTUDIANTE');
  const [usuarioPersonalizado, setUsuarioPersonalizado] = useState<Partial<UsuarioActual> | null>(null);

  useEffect(() => {
    try {
      const auth = sessionStorage.getItem('eie_auth');
      const userJson = sessionStorage.getItem('eie_user');
      const savedToken = sessionStorage.getItem('eie_token');
      if (auth === 'true' && userJson && savedToken) {
        const u = JSON.parse(userJson);
        const rolNorm = normalizarRolFrontend(u.rol);
        setAutenticado(true);
        setToken(savedToken);
        setRolActivo(rolNorm);
        setUsuarioPersonalizado({ ...u, rol: rolNorm, token: savedToken });
      } else {
        setAutenticado(false);
        setToken(null);
        setUsuarioPersonalizado(null);
      }
    } catch (e) {
      setAutenticado(false);
      setToken(null);
      setUsuarioPersonalizado(null);
    } finally {
      setHidratado(true);
    }
  }, []);

  const iniciarSesion = (datos: Partial<UsuarioActual> & { rol: RolUsuario }) => {
    const rolNorm = normalizarRolFrontend(datos.rol);
    const tokenFinal = datos.token || (typeof window !== 'undefined' ? sessionStorage.getItem('eie_token') : null) || null;
    if (!tokenFinal) {
      return;
    }

    const payload = { ...datos, rol: rolNorm, token: tokenFinal };
    setAutenticado(true);
    setToken(tokenFinal);
    setRolActivo(rolNorm);
    setUsuarioPersonalizado(payload);
    setHidratado(true);
    try {
      sessionStorage.setItem('eie_auth', 'true');
      sessionStorage.setItem('eie_user', JSON.stringify(payload));
      sessionStorage.setItem('eie_token', tokenFinal);
      localStorage.removeItem('eie_auth');
      localStorage.removeItem('eie_role');
      localStorage.removeItem('eie_email');
      localStorage.removeItem('eie_rol_activo');
      localStorage.removeItem('eie_registered_users');
    } catch (e) {}
  };

  const cambiarRol = (nuevoRol: RolUsuario) => {
    const rolNorm = normalizarRolFrontend(nuevoRol);
    if (ROLES_CONFIG[rolNorm]) {
      setRolActivo(rolNorm);
      setUsuarioPersonalizado((prev) => (prev ? { ...prev, rol: rolNorm } : null));
      try {
        if (sessionStorage.getItem('eie_auth') === 'true') {
          const userJson = sessionStorage.getItem('eie_user');
          const current = userJson ? JSON.parse(userJson) : {};
          current.rol = rolNorm;
          sessionStorage.setItem('eie_user', JSON.stringify(current));
        }
      } catch (e) {}
    }
  };

  const cerrarSesion = () => {
    setAutenticado(false);
    setToken(null);
    setRolActivo('ESTUDIANTE');
    setUsuarioPersonalizado(null);
    try {
      sessionStorage.clear();
      localStorage.removeItem('eie_auth');
      localStorage.removeItem('eie_role');
      localStorage.removeItem('eie_email');
      localStorage.removeItem('eie_rol_activo');
      localStorage.removeItem('eie_registered_users');
    } catch (e) {}
  };

  const rolConfig = ROLES_CONFIG[rolActivo] ?? ROLES_CONFIG['ESTUDIANTE'];

  const usuario: UsuarioActual = {
    id: usuarioPersonalizado?.id || 0,
    nombre: usuarioPersonalizado?.nombre || rolConfig.nombrePorDefecto,
    email: usuarioPersonalizado?.email || rolConfig.emailPorDefecto,
    ci: usuarioPersonalizado?.ci || rolConfig.ciPorDefecto,
    rol: rolActivo,
    tituloRol: rolConfig.titulo,
    subtitulo: rolConfig.badge,
    token: token || undefined,
    id_estudiante: usuarioPersonalizado?.id_estudiante !== undefined && usuarioPersonalizado?.id_estudiante !== null
      ? usuarioPersonalizado.id_estudiante
      : null,
    id_docente: usuarioPersonalizado?.id_docente !== undefined && usuarioPersonalizado?.id_docente !== null
      ? usuarioPersonalizado.id_docente
      : null,
  };

  const canAccessRoute = (pathname: string): boolean => {
    if (pathname === '/' || pathname === '/login') return true;
    if (!autenticado || !token) return false;
    return rolConfig.rutasPermitidas.some(
      (r) => r === pathname || (r !== '/' && pathname.startsWith(r))
    );
  };

  return (
    <AuthRoleContext.Provider
      value={{
        usuario,
        autenticado,
        hidratado,
        token,
        rolActivo,
        rolConfig,
        esAdmin: rolActivo === 'ADMIN',
        esJefeAcademico: rolActivo === 'JEFE_ACADEMICO',
        esDocente: rolActivo === 'DOCENTE',
        esSecretaria: rolActivo === 'SECRETARIA',
        esCajero: rolActivo === 'CAJERO',
        esAlmacenero: rolActivo === 'ALMACENERO',
        esEstudiante: rolActivo === 'ESTUDIANTE',
        canAccessRoute,
        cambiarRol,
        iniciarSesion,
        cerrarSesion,
      }}
    >
      {children}
    </AuthRoleContext.Provider>
  );
}

export function useAuthRole() {
  const ctx = useContext(AuthRoleContext);
  if (!ctx) {
    throw new Error('useAuthRole debe ser usado dentro de un AuthRoleProvider');
  }
  return ctx;
}
