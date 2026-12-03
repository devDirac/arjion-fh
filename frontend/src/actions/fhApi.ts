import axios, { AxiosError } from "axios";
import env from "react-dotenv";

/**
 * Cliente HTTP del módulo de Factor Humano.
 * - Base: API_URL (del .env) + "/fh".
 * - Manda el token de sesión en cada petición (Bearer).
 * - Un 401 dispara el evento "fh:sesion-vencida" (lo escucha App y muestra la pantalla de sesión).
 */
export const TOKEN_KEY = "fh_token";

const api = axios.create({ baseURL: `${env.API_URL}/fh`, headers: { Accept: "application/json" } });

api.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_KEY);
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

api.interceptors.response.use(
  (r) => r,
  (error: AxiosError) => {
    if (error.response?.status === 401 && !String(error.config?.url).includes("iniciarSesion")) {
      localStorage.removeItem(TOKEN_KEY);
      window.dispatchEvent(new Event("fh:sesion-vencida"));
    }
    return Promise.reject(error);
  }
);

/** Mensaje legible de un error de la API ({success:false, message, data}). */
export const mensajeError = (err: any): string =>
  err?.response?.data?.message || err?.message || "Ocurrió un error inesperado.";

/** Errores de validación por campo (422): { campo: ["mensaje"] } -> { campo: "mensaje" }. */
export const erroresCampos = (err: any): Record<string, string> => {
  const data = err?.response?.data?.data;
  if (err?.response?.status !== 422 || !data || Array.isArray(data)) {
    return {};
  }
  return Object.fromEntries(
    Object.entries(data).map(([k, v]) => [k, Array.isArray(v) ? String(v[0]) : String(v)])
  );
};

const limpiar = (params?: Record<string, any>) =>
  Object.fromEntries(
    Object.entries(params || {}).filter(([, v]) => v !== "" && v !== null && v !== undefined)
  );

export const fh = {
  get: async <T = any>(ruta: string, params?: Record<string, any>): Promise<T> =>
    (await api.get(ruta, { params: limpiar(params) })).data,
  post: async <T = any>(ruta: string, datos?: any): Promise<T> =>
    (await api.post(ruta, datos)).data,
  put: async <T = any>(ruta: string, datos?: any): Promise<T> => (await api.put(ruta, datos)).data,
  del: async <T = any>(ruta: string, params?: Record<string, any>): Promise<T> =>
    (await api.delete(ruta, { params })).data,

  /**
   * Envía multipart (archivos). Los valores null/undefined no se envían; booleanos como 1/0;
   * listas como campo[] (p. ej. varios adjuntos) y objetos como JSON.
   */
  upload: async <T = any>(ruta: string, datos: Record<string, any>): Promise<T> => {
    const form = new FormData();
    Object.entries(datos).forEach(([k, v]) => {
      if (v === null || v === undefined || v === "") return;
      if (Array.isArray(v)) {
        v.forEach((x) => form.append(`${k}[]`, x));
      } else if (typeof v === "boolean") {
        form.append(k, v ? "1" : "0");
      } else if (typeof v === "object" && !(v instanceof Blob)) {
        form.append(k, JSON.stringify(v));
      } else {
        form.append(k, v);
      }
    });
    return (await api.post(ruta, form)).data;
  },

  /**
   * Descarga un archivo protegido (con token). Usa el nombre que manda el servidor si lo hay.
   * Si la API responde con error, lo convierte de blob a JSON para que mensajeError lo lea.
   */
  descargar: async (ruta: string, params: Record<string, any>, nombre?: string) => {
    const r = await obtenerBlob(ruta, params);
    const disposicion = String(r.headers["content-disposition"] || "");
    const delServidor = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposicion)?.[1];
    const url = URL.createObjectURL(r.data);
    const a = document.createElement("a");
    a.href = url;
    a.download = nombre || (delServidor ? decodeURIComponent(delServidor) : "archivo");
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  },

  /** URL local (blob:) de un archivo protegido, para mostrar imágenes. Quien la usa debe revocarla. */
  urlArchivo: async (ruta: string, params: Record<string, any>): Promise<string> =>
    URL.createObjectURL((await obtenerBlob(ruta, params)).data),
};

const obtenerBlob = async (ruta: string, params: Record<string, any>) => {
  try {
    return await api.get(ruta, { params, responseType: "blob" });
  } catch (e: any) {
    const datos = e?.response?.data;
    if (datos instanceof Blob) {
      try {
        e.response.data = JSON.parse(await datos.text());
      } catch {
        // no era JSON: se queda el mensaje genérico
      }
    }
    throw e;
  }
};

export default api;
