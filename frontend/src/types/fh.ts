// Tipos del módulo de Factor Humano (reflejan las respuestas de fh-arjion-back)

export type Alcance = "PROPIO" | "EQUIPO" | "AREA" | "DIRECCION" | "EMPRESA" | "TODO";
export type Permisos = Record<string, Alcance>;

export interface UsuarioSesion {
  id: number;
  id_usuario: number | null;
  usuario?: string | null;
  tiene_password?: boolean;
  debe_cambiar_password?: boolean;
  nombre?: string;
  nombre_completo: string;
  correo?: string | null;
  tiene_foto?: boolean;
  tiene_equipo?: boolean;
  id_area?: number | null;
  direccion?: string | null;
  puesto?: string | null;
  area?: string | null;
  empresa?: string | null;
  /** Módulos de la suite a los que puede entrar (claves: fh, sgi, sandbox, tareas, apm, compras). */
  modulos?: string[];
}

export interface Sesion {
  usuario: UsuarioSesion | null;
  permisos: Permisos;
}

export interface Catalogo {
  id: number;
  clave?: string;
  nombre: string;
  estatus?: number;
  [k: string]: any;
}

export interface PersonaCorta {
  id: number;
  nombre: string;
  apellido_paterno: string;
  apellido_materno?: string | null;
  nombre_completo?: string;
  puesto?: { id: number; nombre: string } | null;
}

export interface Asignacion {
  id: number;
  id_colaborador: number;
  id_proyecto: number;
  porcentaje: number;
  es_principal: boolean;
  fecha_inicio: string;
  fecha_fin: string | null;
  proyecto?: Catalogo;
}

export interface Domicilio {
  calle?: string | null;
  numero_ext?: string | null;
  numero_int?: string | null;
  colonia?: string | null;
  municipio?: string | null;
  estado?: string | null;
  codigo_postal?: string | null;
  pais?: string | null;
  latitud?: number | null;
  longitud?: number | null;
  contacto_emergencia_nombre?: string | null;
  contacto_emergencia_telefono?: string | null;
  contacto_emergencia_parentesco?: string | null;
}

export interface Colaborador {
  id: number;
  legacy_id_usuario?: number | null;
  no_control?: string | null;
  usuario?: string | null;
  nombre: string;
  apellido_paterno: string;
  apellido_materno?: string | null;
  nombre_completo: string;
  tiene_foto?: boolean;
  genero?: string | null;
  fecha_nacimiento?: string | null;
  curp?: string | null;
  rfc?: string | null;
  nss?: string | null;
  tipo_sangre?: string | null;
  alergias?: string | null;
  no_dependientes?: number | null;
  correo?: string | null;
  correo_personal?: string | null;
  telefono?: string | null;
  telefono_empresa?: string | null;
  extension?: string | null;
  celular?: string | null;
  id_escolaridad?: number | null;
  estatus_titulo?: string | null;
  titulo_profesional?: string | null;
  titulo_abrev?: string | null;
  id_empresa?: number | null;
  id_area?: number | null;
  id_puesto?: number | null;
  id_jefe_inmediato?: number | null;
  id_ubicacion?: number | null;
  id_transporte?: number | null;
  id_horario?: number | null;
  rfid?: string | null;
  fecha_ingreso?: string | null;
  estatus: "BORRADOR" | "ACTIVO" | "BAJA";
  fecha_baja?: string | null;
  sueldo_contrato?: string | number | null;
  empresa?: Catalogo | null;
  area?: (Catalogo & { empresa_direccion?: any }) | null;
  puesto?: Catalogo | null;
  jefe_inmediato?: PersonaCorta | null;
  ubicacion?: Catalogo | null;
  transporte?: Catalogo | null;
  escolaridad?: Catalogo | null;
  horario?: any;
  motivo_baja?: Catalogo | null;
  domicilio?: Domicilio | null;
  roles?: Catalogo[];
  asignaciones_vigentes?: Asignacion[];
  acceso?: import("components/FH/Acceso").ResumenAcceso;
  acceso_nuevo?: import("components/FH/Acceso").AccesoNuevo;
  avance_expediente?: AvanceExpediente;
  subordinados_directos?: number;
}

export interface AvanceExpediente {
  porcentaje: number;
  documentos_faltantes: string[];
  datos_faltantes: string[];
  faltantes_para_activar: string[];
}

export interface Paginado<T> {
  current_page: number;
  data: T[];
  last_page: number;
  per_page: number;
  total: number;
}

export interface Autorizacion {
  id: number;
  tipo_tramite: string;
  id_tramite: number;
  orden: number;
  id_autorizador: number | null; // null = paso asignado a un rol (cualquiera con el rol responde)
  id_rol?: number | null;
  id_empresa?: number | null;
  rol?: { id: number; clave: string; nombre: string } | null;
  empresa?: { id: number; clave: string } | null;
  id_respondio: number | null;
  estatus: "EN_ESPERA" | "PENDIENTE" | "AUTORIZADA" | "RECHAZADA" | "CANCELADA";
  comentario: string | null;
  respondida_at: string | null;
  autorizador?: PersonaCorta;
  respondio?: PersonaCorta | null;
  tramite?: any; // Transferencia, Incidencia o Requisición según tipo_tramite
  delegada?: boolean;
}

export interface Transferencia {
  id: number;
  id_colaborador: number;
  tipo: "PROYECTO" | "DIRECCION" | "AMBOS";
  estatus: "PENDIENTE" | "AUTORIZADA" | "RECHAZADA" | "CANCELADA" | "APLICADA";
  fecha_efectiva: string;
  motivo: string;
  solicitado_por: number;
  created_at: string;
  colaborador?: PersonaCorta;
  solicitante?: PersonaCorta;
  area_origen?: Catalogo | null;
  area_destino?: Catalogo | null;
  proyecto_origen?: Catalogo | null;
  proyecto_destino?: Catalogo | null;
  puesto_destino?: Catalogo | null;
  jefe_destino?: PersonaCorta | null;
  sueldo_destino?: string | null;
  autorizaciones?: Autorizacion[];
}

export interface NodoOrganigrama {
  id: number;
  nombre: string;
  puesto: string | null;
  area: string | null;
  id_jefe_inmediato: number | null;
  subordinados: NodoOrganigrama[];
  tiene_foto?: boolean;
}

/* ---------- Suite de Arjion ---------- */

export type TipoModulo = "INTERNO" | "ARJION_ID" | "EXTERNO";
export type EstadoModulo = "ACTIVO" | "PROXIMAMENTE" | "INACTIVO";

/** Tarjeta del portal (getMisModulos). */
export interface ModuloTarjeta {
  clave: string;
  nombre: string;
  descripcion?: string | null;
  icono: string;
  color: string;
  tipo: TipoModulo;
  estado: EstadoModulo;
  ruta: string | null;
  url: string | null;
  disponible: boolean;
  externo: boolean;
  motivo: string | null;
}

/** Módulo en la pantalla de Accesos a módulos (getModulos). */
export interface ModuloSuite {
  id: number;
  clave: string;
  nombre: string;
  descripcion: string | null;
  icono: string;
  color: string;
  tipo: TipoModulo;
  ruta: string | null;
  url: string | null;
  estado: EstadoModulo;
  acceso_general: boolean;
  orden: number;
  asignados: number;
}
