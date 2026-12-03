export interface TipoUsuario {
  id: number;
  tipo: string;
  created_at: string;
  updated_at: string;
}
export interface UserD {
  id_usuario?: number;
  id_direccion?: number;
  nombre?: string;
  apellidos?: string;
  imagen?: string;
  correo?: string;
  telefono?: string;
  foto?: string;
  tipo_usuario?: number;
  usuario?: string;
  created_at?: string;
  updated_at?: string;
}
export interface LoginAction {
  usuario?: UserD | string;
  data?: UserD;
  token?: string;
  password?: string;
}
export interface LoginFormProps {
  procesando: boolean;
  enAccion: (data: LoginAction) => void;
}
