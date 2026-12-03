'use client';

import React, { useState, useEffect, useCallback, useMemo } from 'react';
import {
  UserCog,
  Plus,
  Edit3,
  KeyRound,
  UserX,
  UserCheck,
  ShieldCheck,
  Eye,
  EyeOff,
  FileText,
  Mail,
  Phone,
  Building2,
  CreditCard,
  Clock,
  AlertCircle,
  CheckCircle2,
} from 'lucide-react';
import WorkspaceSplitLayout, {
  PaginationConfig,
} from '@/components/workspace/VistaDividida';
import { ConfirmBajaModal } from '@/components/workspace/ModalConfirmarBaja';
import InstitutionalReportModal, {
  ReportColumn,
  ReportSummaryItem,
} from '@/components/workspace/ModalReporte';
import { useAuthRole } from '@/context/SesionContext';
import { useDynamicPagination } from '@/hooks/useDynamicPagination';

interface UsuarioVinculado {
  id_usuario: number;
  email_usuario: string;
  rol_usuario: string;
  estado_usuario: string;
  ultimo_acceso_usuario: string | null;
}

interface PersonalItem {
  id: number;
  usuario_id: number | null;
  nombres: string;
  apellidos: string;
  grado_cargo: string | null;
  ci: string;
  telefono: string;
  email: string;
  rol: 'administrador' | 'jefe_academico' | 'cajero' | 'almacenero' | string;
  area_asignada: string | null;
  estado: 'activo' | 'baja' | string;
  created_at: string;
  updated_at?: string;
  usuario?: UsuarioVinculado | null;
}

type VistaPanel = 'ficha' | 'crear' | 'editar' | 'resetPassword';

interface FormState {
  nombres: string;
  apellidos: string;
  grado_cargo: string;
  ci: string;
  telefono: string;
  email: string;
  rol: string;
  area_asignada: string;
  password: string;
}

const ROLES_ADMIN = [
  { value: 'administrador', label: 'Administrador' },
  { value: 'jefe_academico', label: 'Jefe Académico' },
  { value: 'cajero', label: 'Cajero' },
  { value: 'almacenero', label: 'Almacenero' },
];

const ROLES_JEFE = [
  { value: 'cajero', label: 'Cajero' },
  { value: 'almacenero', label: 'Almacenero' },
];

function rolBadgeClass(rol: string): string {
  switch (rol.toLowerCase()) {
    case 'administrador':
      return 'badge badge-gold';
    case 'jefe_academico':
      return 'badge badge-military';
    case 'cajero':
    case 'almacenero':
      return 'badge badge-civil';
    default:
      return 'badge badge-secondary';
  }
}

function rolLabel(rol: string): string {
  const map: Record<string, string> = {
    administrador: 'Administrador',
    jefe_academico: 'Jefe Académico',
    cajero: 'Cajero',
    almacenero: 'Almacenero',
  };
  return map[rol.toLowerCase()] ?? rol;
}

function nombreCompletoItem(item: PersonalItem): string {
  return [item.grado_cargo, item.nombres, item.apellidos].filter(Boolean).join(' ').trim();
}

function formatFecha(iso: string | null | undefined): string {
  if (!iso) return 'Sin registro';
  try {
    return new Date(iso).toLocaleString('es-BO', {
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  } catch {
    return iso;
  }
}

function EstadoBadge({ estado }: { estado: string }) {
  const activo = estado.toLowerCase() === 'activo';
  if (activo) {
    return (
      <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-[2px] text-[10px] font-mono font-bold bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300">
        <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block" />
        ACTIVO
      </span>
    );
  }
  return (
    <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-[2px] text-[10px] font-mono font-bold bg-red-500/10 border border-red-500/30 text-red-700 dark:text-red-300">
      <span className="w-1.5 h-1.5 rounded-full bg-red-500 inline-block" />
      BAJA
    </span>
  );
}

export default function PersonalPage() {
  const { esAdmin, esJefeAcademico, usuario } = useAuthRole();
  const puedeAcceder = esAdmin || esJefeAcademico;

  const [personal, setPersonal] = useState<PersonalItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [apiError, setApiError] = useState<string | null>(null);

  const [search, setSearch] = useState('');
  const [filtroRol, setFiltroRol] = useState('todos');
  const [filtroEstado, setFiltroEstado] = useState('');

  const [seleccionado, setSeleccionado] = useState<PersonalItem | null>(null);
  const [vistaPanel, setVistaPanel] = useState<VistaPanel>('ficha');

  const [modalBajaOpen, setModalBajaOpen] = useState(false);
  const [bajaProcesando, setBajaProcesando] = useState(false);
  const [reactivarProcesando, setReactivarProcesando] = useState(false);
  const [reporteOpen, setReporteOpen] = useState(false);

  const rolesFormulario = esAdmin ? ROLES_ADMIN : ROLES_JEFE;

  const [formData, setFormData] = useState<FormState>({
    nombres: '',
    apellidos: '',
    grado_cargo: '',
    ci: '',
    telefono: '',
    email: '',
    rol: esAdmin ? 'jefe_academico' : 'cajero',
    area_asignada: '',
    password: '',
  });
  const [showCreatePwd, setShowCreatePwd] = useState(false);
  const [formErrors, setFormErrors] = useState<Record<string, string>>({});
  const [formSubmitting, setFormSubmitting] = useState(false);
  const [feedbackMsg, setFeedbackMsg] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const [resetPwd, setResetPwd] = useState('');
  const [showResetPwd, setShowResetPwd] = useState(false);
  const [resetSubmitting, setResetSubmitting] = useState(false);
  const [resetFeedback, setResetFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const [page, setPage] = useState(1);
  const { pageSize: dynamicSize } = useDynamicPagination({ rowHeight: 44, minItems: 6, maxItems: 25 });
  const [pageSize, setPageSize] = useState(12);

  useEffect(() => {
    if (dynamicSize > 0) {
      setPageSize(dynamicSize);
    }
  }, [dynamicSize]);

  const authHeaders = useCallback((): Record<string, string> => {
    let sessionUserId: string | number | null = usuario?.id ?? null;
    let sessionEmail = usuario?.email ?? '';
    let sessionRol = usuario?.rol ?? '';
    let token: string | null = null;

    if (typeof window !== 'undefined') {
      token = localStorage.getItem('eie_session_token') || sessionStorage.getItem('eie_session_token');
      try {
        const rawUser = sessionStorage.getItem('eie_user');
        if (rawUser) {
          const parsed = JSON.parse(rawUser);
          if (!sessionUserId && parsed?.id) sessionUserId = parsed.id;
          if (!sessionEmail && parsed?.email) sessionEmail = parsed.email;
          if (!sessionRol && parsed?.rol) sessionRol = parsed.rol;
        }
      } catch {}
    }

    return {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      Authorization: `Bearer ${token || `eie-session-${sessionUserId ?? '1'}`}`,
      'X-User-Id': String(sessionUserId ?? '1'),
      'X-User-Email': sessionEmail,
      'X-User-Role': sessionRol,
    };
  }, [usuario]);

  const puedeGestionarItem = useCallback(
    (item: PersonalItem | null): boolean => {
      if (!item) return false;
      if (esAdmin) return true;
      if (esJefeAcademico) {
        return ['cajero', 'almacenero'].includes(item.rol.toLowerCase());
      }
      return false;
    },
    [esAdmin, esJefeAcademico]
  );

  const esMiPropiaCuenta = useCallback(
    (item: PersonalItem | null): boolean => {
      if (!item || !item.usuario_id) return false;
      return Number(item.usuario_id) === Number(usuario?.id);
    },
    [usuario]
  );

  const cargarPersonal = useCallback(
    async (quiet = false) => {
      if (!puedeAcceder) {
        setLoading(false);
        return;
      }
      if (quiet) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }
      setApiError(null);

      try {
        const params = new URLSearchParams({ per_page: '200' });
        if (filtroRol && filtroRol !== 'todos') params.set('rol', filtroRol);
        if (filtroEstado) params.set('estado', filtroEstado);
        if (search.trim()) params.set('search', search.trim());

        const res = await fetch(`/api/v1/personal?${params.toString()}`, {
          headers: authHeaders(),
        });

        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          setApiError(json.error || json.message || 'No se pudo obtener el listado de personal.');
          setPersonal([]);
          return;
        }

        const lista: PersonalItem[] = Array.isArray(json.data) ? json.data : [];
        setPersonal(lista);

        setSeleccionado((prev) => {
          if (!prev) return null;
          return lista.find((x) => x.id === prev.id) ?? null;
        });
      } catch {
        setApiError('Error de conexión con el servidor SACA-CEDMIL.');
      } finally {
        setLoading(false);
        setRefreshing(false);
      }
    },
    [puedeAcceder, filtroRol, filtroEstado, search, authHeaders]
  );

  useEffect(() => {
    setPage(1);
    cargarPersonal();
  }, [cargarPersonal]);

  const totalItems = personal.length;
  const totalPages = Math.max(1, Math.ceil(totalItems / pageSize));
  const currentPage = Math.min(page, totalPages);

  const paginados = useMemo(() => {
    const start = (currentPage - 1) * pageSize;
    return personal.slice(start, start + pageSize);
  }, [personal, currentPage, pageSize]);

  const metrics = useMemo(() => {
    const activos = personal.filter((p) => p.estado === 'activo').length;
    const admins = personal.filter((p) => p.rol === 'administrador').length;
    const jefes = personal.filter((p) => p.rol === 'jefe_academico').length;
    const operativos = personal.filter((p) => ['cajero', 'almacenero'].includes(p.rol)).length;
    return [
      { label: 'TOTAL PERSONAL', value: totalItems },
      { label: 'ACTIVOS', value: activos, color: 'text-emerald-600 dark:text-emerald-400' },
      { label: 'DIRECTIVOS / ADM', value: admins + jefes, color: 'text-amber-600 dark:text-amber-400' },
      { label: 'OPERATIVOS', value: operativos },
    ];
  }, [personal, totalItems]);

  const abrirCrear = () => {
    setSeleccionado(null);
    setFormErrors({});
    setFeedbackMsg(null);
    setShowCreatePwd(false);
    setFormData({
      nombres: '',
      apellidos: '',
      grado_cargo: '',
      ci: '',
      telefono: '',
      email: '',
      rol: esAdmin ? 'jefe_academico' : 'cajero',
      area_asignada: '',
      password: '',
    });
    setVistaPanel('crear');
  };

  const abrirEditar = (item: PersonalItem) => {
    if (!puedeGestionarItem(item)) return;
    setSeleccionado(item);
    setFormErrors({});
    setFeedbackMsg(null);
    setFormData({
      nombres: item.nombres,
      apellidos: item.apellidos,
      grado_cargo: item.grado_cargo ?? '',
      ci: item.ci,
      telefono: item.telefono,
      email: item.email,
      rol: item.rol,
      area_asignada: item.area_asignada ?? '',
      password: '',
    });
    setVistaPanel('editar');
  };

  const abrirResetPassword = (item: PersonalItem) => {
    if (!puedeGestionarItem(item)) return;
    setSeleccionado(item);
    setResetPwd('');
    setShowResetPwd(false);
    setResetFeedback(null);
    setVistaPanel('resetPassword');
  };

  const seleccionarFila = (item: PersonalItem) => {
    setSeleccionado(item);
    setFeedbackMsg(null);
    setResetFeedback(null);
    setVistaPanel('ficha');
  };

  const validarFormulario = (esEdicion: boolean): boolean => {
    const errs: Record<string, string> = {};
    if (formData.nombres.trim().length < 2) {
      errs.nombres = 'Ingrese al menos 2 caracteres.';
    }
    if (formData.apellidos.trim().length < 2) {
      errs.apellidos = 'Ingrese al menos 2 caracteres.';
    }
    if (!/^\d{6,10}$/.test(formData.ci.trim())) {
      errs.ci = 'El CI debe tener entre 6 y 10 dígitos numéricos.';
    }
    if (!/^\d{8}$/.test(formData.telefono.trim())) {
      errs.telefono = 'El teléfono debe tener exactamente 8 dígitos.';
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.email.trim())) {
      errs.email = 'Ingrese un correo electrónico válido.';
    }
    if (!esEdicion && formData.password.length < 8) {
      errs.password = 'La contraseña debe tener al menos 8 caracteres.';
    }
    setFormErrors(errs);
    return Object.keys(errs).length === 0;
  };

  const guardarPersonal = async (e: React.FormEvent) => {
    e.preventDefault();
    const esEdicion = vistaPanel === 'editar' && seleccionado !== null;
    if (!validarFormulario(esEdicion)) return;

    setFormSubmitting(true);
    setFeedbackMsg(null);

    try {
      const payload: Record<string, string | null> = {
        nombres: formData.nombres.trim(),
        apellidos: formData.apellidos.trim(),
        grado_cargo: formData.grado_cargo.trim() || null,
        ci: formData.ci.trim(),
        telefono: formData.telefono.trim(),
        email: formData.email.trim().toLowerCase(),
        rol: formData.rol,
        area_asignada: formData.area_asignada.trim() || null,
      };
      if (!esEdicion) {
        payload.password = formData.password;
      }

      const url = esEdicion ? `/api/v1/personal/${seleccionado.id}` : '/api/v1/personal';
      const method = esEdicion ? 'PUT' : 'POST';

      const res = await fetch(url, {
        method,
        headers: authHeaders(),
        body: JSON.stringify(payload),
      });

      const json = await res.json().catch(() => ({}));

      if (!res.ok) {
        if (json.errors && typeof json.errors === 'object') {
          const mapped: Record<string, string> = {};
          for (const [key, val] of Object.entries(json.errors)) {
            mapped[key] = Array.isArray(val) ? String(val[0]) : String(val);
          }
          setFormErrors(mapped);
        }
        setFeedbackMsg({
          type: 'err',
          text: json.error || json.message || 'No se pudo guardar el registro.',
        });
        return;
      }

      const saved: PersonalItem | undefined = json.data;
      await cargarPersonal(true);
      if (saved) {
        setSeleccionado(saved);
      }
      setFeedbackMsg({
        type: 'ok',
        text: json.message || (esEdicion ? 'Registro actualizado.' : 'Personal registrado.'),
      });
      setVistaPanel('ficha');
    } catch {
      setFeedbackMsg({ type: 'err', text: 'Error de red al guardar el registro.' });
    } finally {
      setFormSubmitting(false);
    }
  };

  const ejecutarResetPassword = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!seleccionado) return;
    if (resetPwd.length < 8) {
      setResetFeedback({ type: 'err', text: 'La nueva contraseña debe tener al menos 8 caracteres.' });
      return;
    }

    setResetSubmitting(true);
    setResetFeedback(null);

    try {
      const res = await fetch(`/api/v1/personal/${seleccionado.id}/reset-password`, {
        method: 'POST',
        headers: authHeaders(),
        body: JSON.stringify({ nueva_password: resetPwd }),
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok) {
        setResetFeedback({ type: 'err', text: json.error || json.message || 'No se pudo restablecer la contraseña.' });
        return;
      }
      setResetPwd('');
      setResetFeedback({ type: 'ok', text: json.message || 'Contraseña restablecida exitosamente.' });
    } catch {
      setResetFeedback({ type: 'err', text: 'Error de conexión al restablecer contraseña.' });
    } finally {
      setResetSubmitting(false);
    }
  };

  const ejecutarBaja = async () => {
    if (!seleccionado) return;
    setBajaProcesando(true);
    try {
      const res = await fetch(`/api/v1/personal/${seleccionado.id}/baja`, {
        method: 'POST',
        headers: authHeaders(),
        body: JSON.stringify({ motivo: 'Baja administrativa desde módulo Personal' }),
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok) {
        setFeedbackMsg({ type: 'err', text: json.error || json.message || 'No se pudo procesar la baja.' });
      } else {
        setModalBajaOpen(false);
        setSeleccionado(null);
        setFeedbackMsg({ type: 'ok', text: json.message || 'Funcionario dado de baja.' });
        await cargarPersonal(true);
      }
    } catch {
      setFeedbackMsg({ type: 'err', text: 'Error de red al ejecutar la baja.' });
    } finally {
      setBajaProcesando(false);
    }
  };

  const ejecutarReactivar = async (item: PersonalItem) => {
    if (!puedeGestionarItem(item)) return;
    setReactivarProcesando(true);
    setFeedbackMsg(null);
    try {
      const res = await fetch(`/api/v1/personal/${item.id}/reactivar`, {
        method: 'POST',
        headers: authHeaders(),
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok) {
        setFeedbackMsg({ type: 'err', text: json.error || json.message || 'No se pudo reactivar el registro.' });
        return;
      }
      await cargarPersonal(true);
      if (json.data) setSeleccionado(json.data);
      setFeedbackMsg({ type: 'ok', text: json.message || 'Funcionario reactivado.' });
    } catch {
      setFeedbackMsg({ type: 'err', text: 'Error de red al reactivar.' });
    } finally {
      setReactivarProcesando(false);
    }
  };

  const reportColumns: ReportColumn<PersonalItem>[] = [
    {
      key: 'nombre',
      label: 'Grado y Nombre Completo',
      render: (r) => nombreCompletoItem(r),
      csvValue: (r) => nombreCompletoItem(r),
    },
    { key: 'ci', label: 'C.I.', csvValue: (r) => r.ci },
    { key: 'rol', label: 'Rol Sistema', render: (r) => rolLabel(r.rol), csvValue: (r) => rolLabel(r.rol) },
    { key: 'area', label: 'Área Asignada', render: (r) => r.area_asignada ?? '—', csvValue: (r) => r.area_asignada ?? '' },
    { key: 'email', label: 'Correo Institucional', csvValue: (r) => r.email },
    { key: 'telefono', label: 'Teléfono', csvValue: (r) => r.telefono },
    {
      key: 'estado',
      label: 'Estado',
      align: 'center',
      render: (r) => r.estado.toUpperCase(),
      csvValue: (r) => r.estado.toUpperCase(),
    },
  ];

  const reportResumen: ReportSummaryItem[] = [
    { label: 'Total Listado', valor: personal.length },
    { label: 'Activos', valor: personal.filter((p) => p.estado === 'activo').length, highlight: 'emerald' },
    { label: 'Administradores', valor: personal.filter((p) => p.rol === 'administrador').length, highlight: 'amber' },
    { label: 'Operativos (Caja/Alm)', valor: personal.filter((p) => ['cajero', 'almacenero'].includes(p.rol)).length },
  ];

  if (!puedeAcceder) {
    return (
      <div className="p-6 max-w-xl mx-auto mt-10 border border-red-500/30 bg-red-500/5 rounded-[4px] font-mono">
        <div className="flex items-center gap-2 text-red-600 dark:text-red-400 font-bold text-sm uppercase tracking-wider mb-2">
          <ShieldCheck className="w-5 h-5" />
          403
        </div>
        <p className="text-xs text-[var(--text-secondary)]">
          Este módulo está reservado exclusivamente para los roles Administrador del Sistema y Jefe Académico.
        </p>
      </div>
    );
  }

  const paginationConfig: PaginationConfig = {
    currentPage,
    totalPages,
    totalItems,
    pageSize,
    onPageChange: setPage,
  };

  const renderInspectorContent = () => {
    if (vistaPanel === 'crear' || vistaPanel === 'editar') {
      const esEdicion = vistaPanel === 'editar';
      return (
        <form onSubmit={guardarPersonal} className="space-y-3">
          {feedbackMsg && (
            <div
              className={`p-2.5 rounded-[3px] border text-[11px] font-mono flex items-start gap-2 ${
                feedbackMsg.type === 'ok'
                  ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-300'
                  : 'bg-red-500/10 border-red-500/30 text-red-700 dark:text-red-300'
              }`}
            >
              {feedbackMsg.type === 'ok' ? (
                <CheckCircle2 className="w-4 h-4 shrink-0 mt-0.5" />
              ) : (
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
              )}
              <span>{feedbackMsg.text}</span>
            </div>
          )}

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
              <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Nombres *
              </label>
              <input
                type="text"
                value={formData.nombres}
                onChange={(e) => setFormData({ ...formData, nombres: e.target.value })}
                placeholder="Ej. Roberto Carlos"
                className="w-full px-2.5 py-1.5 text-xs bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
              />
              {formErrors.nombres && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.nombres}</p>}
            </div>

            <div>
              <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Apellidos *
              </label>
              <input
                type="text"
                value={formData.apellidos}
                onChange={(e) => setFormData({ ...formData, apellidos: e.target.value })}
                placeholder="Ej. Méndez Silva"
                className="w-full px-2.5 py-1.5 text-xs bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
              />
              {formErrors.apellidos && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.apellidos}</p>}
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
              <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Grado / Cargo
              </label>
              <input
                type="text"
                value={formData.grado_cargo}
                onChange={(e) => setFormData({ ...formData, grado_cargo: e.target.value })}
                placeholder="Ej. Cnl. DAEN., Cap., Lic."
                className="w-full px-2.5 py-1.5 text-xs bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
              />
              {formErrors.grado_cargo && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.grado_cargo}</p>}
            </div>

            <div>
              <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Rol en Sistema *
              </label>
              <select
                value={formData.rol}
                onChange={(e) => setFormData({ ...formData, rol: e.target.value })}
                className="w-full px-2.5 py-1.5 text-xs bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
              >
                {rolesFormulario.map((r) => (
                  <option key={r.value} value={r.value}>
                    {r.label}
                  </option>
                ))}
              </select>
              {formErrors.rol && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.rol}</p>}
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
              <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Cédula de Identidad *
              </label>
              <input
                type="text"
                value={formData.ci}
                onChange={(e) => setFormData({ ...formData, ci: e.target.value.replace(/\D/g, '').slice(0, 10) })}
                placeholder="6 a 10 dígitos"
                className="w-full px-2.5 py-1.5 text-xs font-mono bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
              />
              {formErrors.ci && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.ci}</p>}
            </div>

            <div>
              <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Teléfono Celular *
              </label>
              <input
                type="text"
                value={formData.telefono}
                onChange={(e) => setFormData({ ...formData, telefono: e.target.value.replace(/\D/g, '').slice(0, 8) })}
                placeholder="8 dígitos (Ej. 71540218)"
                className="w-full px-2.5 py-1.5 text-xs font-mono bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
              />
              {formErrors.telefono && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.telefono}</p>}
            </div>
          </div>

          <div>
            <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
              Correo Institucional *
            </label>
            <input
              type="email"
              value={formData.email}
              onChange={(e) => setFormData({ ...formData, email: e.target.value })}
              placeholder="usuario@idiomas.ejercito.mil.bo"
              className="w-full px-2.5 py-1.5 text-xs font-mono bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
            />
            {formErrors.email && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.email}</p>}
          </div>

          <div>
            <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
              Área / Dependencia Asignada
            </label>
            <input
              type="text"
              value={formData.area_asignada}
              onChange={(e) => setFormData({ ...formData, area_asignada: e.target.value })}
              placeholder="Ej. Jefatura Académica, Ventanilla Caja 1, Almacén Central"
              className="w-full px-2.5 py-1.5 text-xs bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
            />
            {formErrors.area_asignada && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.area_asignada}</p>}
          </div>

          {!esEdicion && (
            <div>
              <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Contraseña Inicial *
              </label>
              <div className="relative">
                <input
                  type={showCreatePwd ? 'text' : 'password'}
                  value={formData.password}
                  onChange={(e) => setFormData({ ...formData, password: e.target.value })}
                  placeholder="Mínimo 8 caracteres"
                  className="w-full px-2.5 py-1.5 pr-9 text-xs font-mono bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
                />
                <button
                  type="button"
                  onClick={() => setShowCreatePwd((v) => !v)}
                  className="absolute right-2 top-1/2 -translate-y-1/2 text-[var(--text-muted)] hover:text-[var(--text-primary)]"
                >
                  {showCreatePwd ? <EyeOff className="w-3.5 h-3.5" /> : <Eye className="w-3.5 h-3.5" />}
                </button>
              </div>
              {formErrors.password && <p className="text-[10px] text-red-500 mt-0.5">{formErrors.password}</p>}
            </div>
          )}

          <div className="pt-2 flex items-center gap-2 border-t border-[var(--border-subtle)]">
            <button
              type="submit"
              disabled={formSubmitting}
              className="flex-1 btn-primary text-xs py-1.5 font-mono uppercase tracking-wider disabled:opacity-50"
            >
              {formSubmitting ? 'Guardando...' : esEdicion ? 'Guardar Cambios' : 'Registrar Personal'}
            </button>
            <button
              type="button"
              onClick={() => setVistaPanel('ficha')}
              className="btn-secondary text-xs py-1.5 px-3 font-mono"
            >
              Cancelar
            </button>
          </div>
        </form>
      );
    }

    if (vistaPanel === 'resetPassword' && seleccionado) {
      return (
        <form onSubmit={ejecutarResetPassword} className="space-y-3">
          <div className="p-2.5 rounded-[3px] bg-amber-500/10 border border-amber-500/30 text-[11px] font-mono text-amber-700 dark:text-amber-300">
            Restableciendo credencial de acceso para <strong>{nombreCompletoItem(seleccionado)}</strong> ({seleccionado.email}).
          </div>

          {resetFeedback && (
            <div
              className={`p-2.5 rounded-[3px] border text-[11px] font-mono ${
                resetFeedback.type === 'ok'
                  ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-300'
                  : 'bg-red-500/10 border-red-500/30 text-red-700 dark:text-red-300'
              }`}
            >
              {resetFeedback.text}
            </div>
          )}

          <div>
            <label className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)] mb-1">
              Nueva Contraseña *
            </label>
            <div className="relative">
              <input
                type={showResetPwd ? 'text' : 'password'}
                value={resetPwd}
                onChange={(e) => setResetPwd(e.target.value)}
                placeholder="Mínimo 8 caracteres"
                className="w-full px-2.5 py-1.5 pr-9 text-xs font-mono bg-[var(--bg-primary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
              />
              <button
                type="button"
                onClick={() => setShowResetPwd((v) => !v)}
                className="absolute right-2 top-1/2 -translate-y-1/2 text-[var(--text-muted)] hover:text-[var(--text-primary)]"
              >
                {showResetPwd ? <EyeOff className="w-3.5 h-3.5" /> : <Eye className="w-3.5 h-3.5" />}
              </button>
            </div>
          </div>

          <div className="pt-2 flex items-center gap-2 border-t border-[var(--border-subtle)]">
            <button
              type="submit"
              disabled={resetSubmitting}
              className="flex-1 btn-primary text-xs py-1.5 font-mono uppercase tracking-wider disabled:opacity-50"
            >
              {resetSubmitting ? 'Actualizando...' : 'Confirmar Contraseña'}
            </button>
            <button
              type="button"
              onClick={() => setVistaPanel('ficha')}
              className="btn-secondary text-xs py-1.5 px-3 font-mono"
            >
              Volver
            </button>
          </div>
        </form>
      );
    }

    if (!seleccionado) return null;

    const gestionable = puedeGestionarItem(seleccionado);
    const esPropio = esMiPropiaCuenta(seleccionado);

    return (
      <div className="space-y-4">
        {feedbackMsg && (
          <div
            className={`p-2.5 rounded-[3px] border text-[11px] font-mono flex items-start gap-2 ${
              feedbackMsg.type === 'ok'
                ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-300'
                : 'bg-red-500/10 border-red-500/30 text-red-700 dark:text-red-300'
            }`}
          >
            {feedbackMsg.type === 'ok' ? (
              <CheckCircle2 className="w-4 h-4 shrink-0 mt-0.5" />
            ) : (
              <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
            )}
            <span>{feedbackMsg.text}</span>
          </div>
        )}

        <div className="p-3 rounded-[4px] border border-[var(--border-subtle)] bg-[var(--bg-primary)] space-y-2">
          <div className="flex items-start justify-between gap-2">
            <div>
              <div className="text-[10px] font-mono uppercase tracking-wider text-amber-600 dark:text-amber-400">
                {seleccionado.grado_cargo || 'Personal Institucional'}
              </div>
              <h3 className="text-sm font-bold text-[var(--text-primary)]">
                {seleccionado.nombres} {seleccionado.apellidos}
              </h3>
            </div>
            <EstadoBadge estado={seleccionado.estado} />
          </div>

          <div className="flex flex-wrap items-center gap-1.5 pt-1">
            <span className={rolBadgeClass(seleccionado.rol)}>{rolLabel(seleccionado.rol)}</span>
            {esPropio && (
              <span className="px-1.5 py-0.5 rounded-[2px] text-[10px] font-mono bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/30">
                SESIÓN ACTUAL
              </span>
            )}
          </div>
        </div>

        <div className="space-y-2 text-xs">
          <div className="flex items-center justify-between py-1.5 border-b border-[var(--border-subtle)]">
            <span className="flex items-center gap-1.5 text-[var(--text-muted)] font-mono text-[11px]">
              <CreditCard className="w-3.5 h-3.5" /> C.I.
            </span>
            <span className="font-mono font-semibold text-[var(--text-primary)]">{seleccionado.ci}</span>
          </div>

          <div className="flex items-center justify-between py-1.5 border-b border-[var(--border-subtle)]">
            <span className="flex items-center gap-1.5 text-[var(--text-muted)] font-mono text-[11px]">
              <Phone className="w-3.5 h-3.5" /> Teléfono
            </span>
            <span className="font-mono text-[var(--text-primary)]">{seleccionado.telefono}</span>
          </div>

          <div className="flex items-center justify-between gap-2 py-1.5 border-b border-[var(--border-subtle)]">
            <span className="flex items-center gap-1.5 text-[var(--text-muted)] font-mono text-[11px] shrink-0">
              <Mail className="w-3.5 h-3.5" /> Correo
            </span>
            <span className="font-mono text-[11px] text-[var(--text-primary)] truncate">{seleccionado.email}</span>
          </div>

          <div className="flex items-center justify-between gap-2 py-1.5 border-b border-[var(--border-subtle)]">
            <span className="flex items-center gap-1.5 text-[var(--text-muted)] font-mono text-[11px] shrink-0">
              <Building2 className="w-3.5 h-3.5" /> Área
            </span>
            <span className="text-[var(--text-primary)] text-right">
              {seleccionado.area_asignada || 'No asignada'}
            </span>
          </div>

          <div className="flex items-center justify-between gap-2 py-1.5 border-b border-[var(--border-subtle)]">
            <span className="flex items-center gap-1.5 text-[var(--text-muted)] font-mono text-[11px] shrink-0">
              <Clock className="w-3.5 h-3.5" /> Último Acceso
            </span>
            <span className="font-mono text-[11px] text-[var(--text-secondary)]">
              {formatFecha(seleccionado.usuario?.ultimo_acceso_usuario)}
            </span>
          </div>
        </div>

        {!gestionable && (
          <div className="p-2.5 rounded-[3px] border border-amber-500/30 bg-amber-500/5 text-[11px] font-mono text-amber-700 dark:text-amber-300">
            Restricción jerárquica: como Jefe Académico solo puede gestionar personal operativo (Cajero / Almacenero).
          </div>
        )}
      </div>
    );
  };

  const renderInspectorActions = () => {
    if (vistaPanel !== 'ficha' || !seleccionado) return null;
    if (!puedeGestionarItem(seleccionado)) return null;

    const esPropio = esMiPropiaCuenta(seleccionado);
    const estaActivo = seleccionado.estado.toLowerCase() === 'activo';

    return (
      <div className="flex flex-wrap items-center gap-2">
        <button
          type="button"
          onClick={() => abrirEditar(seleccionado)}
          className="flex-1 btn-secondary text-[11px] py-1.5 px-2.5 font-mono inline-flex items-center justify-center gap-1.5"
        >
          <Edit3 className="w-3.5 h-3.5" />
          Editar
        </button>

        <button
          type="button"
          onClick={() => abrirResetPassword(seleccionado)}
          className="flex-1 btn-secondary text-[11px] py-1.5 px-2.5 font-mono inline-flex items-center justify-center gap-1.5"
        >
          <KeyRound className="w-3.5 h-3.5" />
          Clave
        </button>

        {estaActivo ? (
          <button
            type="button"
            disabled={esPropio}
            onClick={() => setModalBajaOpen(true)}
            title={esPropio ? 'No puede dar de baja su propia cuenta' : 'Dar de baja lógica'}
            className="w-full py-1.5 px-3 rounded-[3px] border border-red-500/40 bg-red-500/10 hover:bg-red-500/20 text-red-600 dark:text-red-400 text-[11px] font-mono font-semibold inline-flex items-center justify-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
          >
            <UserX className="w-3.5 h-3.5" />
            {esPropio ? 'Cuenta Activa Propia' : 'Dar de Baja Lógica'}
          </button>
        ) : (
          <button
            type="button"
            disabled={reactivarProcesando}
            onClick={() => ejecutarReactivar(seleccionado)}
            className="w-full py-1.5 px-3 rounded-[3px] border border-emerald-500/40 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-[11px] font-mono font-semibold inline-flex items-center justify-center gap-1.5 disabled:opacity-50 transition-colors"
          >
            <UserCheck className="w-3.5 h-3.5" />
            {reactivarProcesando ? 'Reactivando...' : 'Reactivar Funcionario'}
          </button>
        )}
      </div>
    );
  };

  const hasInspectorSelection =
    vistaPanel === 'crear' || vistaPanel === 'editar' || vistaPanel === 'resetPassword' || seleccionado !== null;

  const inspectorTitle =
    vistaPanel === 'crear'
      ? 'ALTA DE PERSONAL // NUEVO'
      : vistaPanel === 'editar'
      ? 'EDICIÓN // EXPEDIENTE'
      : vistaPanel === 'resetPassword'
      ? 'SEGURIDAD // CREDENCIAL'
      : 'FICHA DE PERSONAL // DETALLE';

  return (
    <>
      <WorkspaceSplitLayout
        title="PERSONAL ADMINISTRATIVO Y ROLES"
        subtitle="Gestión de Administradores, Jefes Académicos, Cajeros y Almaceneros — SACA CEDMIL"
        metrics={metrics}
        searchQuery={search}
        onSearchChange={(val) => {
          setSearch(val);
          setPage(1);
        }}
        searchPlaceholder="Buscar por nombre, CI, correo o área..."
        filterControls={
          <div className="flex flex-wrap sm:flex-nowrap items-center gap-2 shrink-0">
            <select
              value={filtroRol}
              autoComplete="off"
              onChange={(e) => {
                setFiltroRol(e.target.value);
                setPage(1);
              }}
              className="w-40 h-9 px-2.5 text-xs font-mono shrink-0 bg-[var(--bg-secondary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
            >
              <option value="todos">Todos los roles</option>
              <option value="administrador">Administrador</option>
              <option value="jefe_academico">Jefe Académico</option>
              <option value="cajero">Cajero</option>
              <option value="almacenero">Almacenero</option>
            </select>

            <select
              value={filtroEstado}
              onChange={(e) => {
                setFiltroEstado(e.target.value);
                setPage(1);
              }}
              className="w-40 h-9 px-2.5 text-xs font-mono shrink-0 bg-[var(--bg-secondary)] border border-[var(--border-subtle)] rounded-[3px] focus:outline-none focus:border-amber-500"
            >
              <option value="">Todos los estados</option>
              <option value="activo">Activos</option>
              <option value="baja">Baja</option>
            </select>
          </div>
        }
        onNew={abrirCrear}
        newLabel="Nuevo Personal"
        onRefresh={() => cargarPersonal(true)}
        isRefreshing={refreshing}
        isLoading={loading}
        extraActions={
          <button
            type="button"
            onClick={() => setReporteOpen(true)}
            className="btn-secondary text-xs py-1.5 px-2.5 font-mono inline-flex items-center gap-1.5"
          >
            <FileText className="w-3.5 h-3.5" />
            <span className="hidden sm:inline">Reporte PDF</span>
          </button>
        }
        rowHeight={44}
        onPageSizeChange={setPageSize}
        skeletonColumns={7}
        pagination={paginationConfig}
        hasSelection={hasInspectorSelection}
        isEditing={vistaPanel !== 'ficha'}
        inspectorTitle={inspectorTitle}
        inspectorSubtitle={
          seleccionado && vistaPanel === 'ficha'
            ? `ID #${seleccionado.id} • CI ${seleccionado.ci}`
            : undefined
        }
        inspectorContent={renderInspectorContent()}
        inspectorActions={renderInspectorActions()}
        onCloseInspector={() => {
          setSeleccionado(null);
          setVistaPanel('ficha');
        }}
        emptyInspectorMessage="Seleccione un funcionario de la tabla para inspeccionar su expediente o pulse [+ Nuevo Personal]."
        tableContent={
          <table className="w-full text-left border-collapse">
            <thead className="sticky top-0 z-10 bg-[var(--bg-secondary)] border-b border-[var(--border-subtle)]">
              <tr className="text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)]">
                <th className="py-2.5 px-3">Nombre Completo</th>
                <th className="py-2.5 px-3">C.I.</th>
                <th className="py-2.5 px-3 hidden md:table-cell">Correo</th>
                <th className="py-2.5 px-3 hidden sm:table-cell">Teléfono</th>
                <th className="py-2.5 px-3">Rol</th>
                <th className="py-2.5 px-3 hidden lg:table-cell">Área</th>
                <th className="py-2.5 px-3 text-center">Estado</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[var(--border-subtle)] text-xs">
              {apiError && (
                <tr>
                  <td colSpan={7} className="p-4 text-center text-red-500 font-mono text-xs">
                    {apiError}
                  </td>
                </tr>
              )}
              {!apiError && paginados.length === 0 && !loading && (
                <tr>
                  <td colSpan={7} className="p-8 text-center text-[var(--text-muted)] font-mono text-xs">
                    <UserCog className="w-7 h-7 mx-auto mb-2 opacity-40" />
                    No se encontraron registros de personal administrativo.
                  </td>
                </tr>
              )}
              {paginados.map((item) => {
                const selected = seleccionado?.id === item.id && vistaPanel === 'ficha';
                return (
                  <tr
                    key={item.id}
                    onClick={() => seleccionarFila(item)}
                    className={`cursor-pointer h-[44px] transition-colors ${
                      selected
                        ? 'bg-amber-500/10 border-l-2 border-l-amber-500'
                        : 'hover:bg-[var(--bg-hover)]'
                    }`}
                  >
                    <td className="px-3 py-2 font-medium text-[var(--text-primary)] truncate max-w-[220px]">
                      {nombreCompletoItem(item)}
                    </td>
                    <td className="px-3 py-2 font-mono text-[11px] text-[var(--text-secondary)]">
                      {item.ci}
                    </td>
                    <td className="px-3 py-2 font-mono text-[11px] text-[var(--text-secondary)] hidden md:table-cell truncate max-w-[220px]">
                      {item.email}
                    </td>
                    <td className="px-3 py-2 font-mono text-[11px] text-[var(--text-secondary)] hidden sm:table-cell">
                      {item.telefono}
                    </td>
                    <td className="px-3 py-2">
                      <span className={rolBadgeClass(item.rol)}>{rolLabel(item.rol)}</span>
                    </td>
                    <td className="px-3 py-2 text-[11px] text-[var(--text-secondary)] hidden lg:table-cell truncate max-w-[160px]">
                      {item.area_asignada || '—'}
                    </td>
                    <td className="px-3 py-2 text-center">
                      <EstadoBadge estado={item.estado} />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        }
      />

      <ConfirmBajaModal
        open={modalBajaOpen}
        loading={bajaProcesando}
        onClose={() => setModalBajaOpen(false)}
        onConfirm={ejecutarBaja}
        nombreRegistro={seleccionado ? nombreCompletoItem(seleccionado) : ''}
        titulo="Confirmar Baja Lógica de Personal"
        descripcion="Esta acción revocará el acceso inmediato del funcionario al sistema SACA-CEDMIL y moverá su registro al historial de bajas."
      />

      <InstitutionalReportModal
        isOpen={reporteOpen}
        onClose={() => setReporteOpen(false)}
        title="Nómina de Personal Administrativo y Roles"
        subtitle="Escuela de Idiomas del Ejército de Bolivia — SACA CEDMIL"
        codigoDoc="SACA-ADM-PER-01"
        usuarioEmisor={usuario?.nombre}
        resumen={reportResumen}
        columns={reportColumns}
        rows={personal}
        csvFilename="nomina_personal_administrativo"
      />
    </>
  );
}
