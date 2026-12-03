import { DependencyList, useCallback, useEffect, useRef, useState } from "react";
import { fh, mensajeError } from "actions/fhApi";
import { Catalogo } from "types/fh";

/** Carga datos de la API: { datos, cargando, error, recargar }. */
export function useCarga<T>(cargar: () => Promise<T>, deps: DependencyList, inicial: T) {
  const [datos, setDatos] = useState<T>(inicial);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState("");
  const vigente = useRef(0);

  const recargar = useCallback(async () => {
    const turno = ++vigente.current;
    setCargando(true);
    setError("");
    try {
      const r = await cargar();
      if (turno === vigente.current) setDatos(r);
    } catch (e) {
      if (turno === vigente.current) setError(mensajeError(e));
    } finally {
      if (turno === vigente.current) setCargando(false);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);

  useEffect(() => {
    recargar();
  }, [recargar]);

  return { datos, setDatos, cargando, error, recargar };
}

// Caché de catálogos por sesión de navegador (se invalida al guardar en el catálogo)
const cacheCatalogos = new Map<string, Promise<Catalogo[]>>();

export const invalidarCatalogo = (nombre: string) => {
  Array.from(cacheCatalogos.keys())
    .filter((k) => k.startsWith(`${nombre}?`))
    .forEach((k) => cacheCatalogos.delete(k));
};

/** Catálogo activo para selects: useCatalogo("puestos"). */
export const useCatalogo = (nombre: string | null, params: Record<string, any> = {}) => {
  const clave = `${nombre}?${JSON.stringify(params)}`;
  return useCarga<Catalogo[]>(
    () => {
      if (!nombre) return Promise.resolve([]);
      if (!cacheCatalogos.has(clave)) {
        const p = fh
          .get<Catalogo[]>(`getCatalogo/${nombre}`, { estatus: 1, ...params })
          .catch((e) => {
            cacheCatalogos.delete(clave);
            throw e;
          });
        cacheCatalogos.set(clave, p);
      }
      return cacheCatalogos.get(clave)!;
    },
    [clave],
    []
  );
};

export const formatoFecha = (f?: string | null) => {
  if (!f) return "—";
  // Fechas con hora vienen en UTC (created_at, respondida_at): se muestran en la hora local
  if (f.length > 10 && f.includes("T")) {
    const d = new Date(f);
    if (!isNaN(d.getTime())) {
      return d.toLocaleDateString("es-MX", { day: "2-digit", month: "2-digit", year: "numeric" });
    }
  }
  const [a, m, d] = f.slice(0, 10).split("-");
  return `${d}/${m}/${a}`;
};

export const formatoMoneda = (v?: string | number | null) =>
  v === null || v === undefined || v === ""
    ? "—"
    : Number(v).toLocaleString("es-MX", { style: "currency", currency: "MXN" });

export const nombrePersona = (
  p?: {
    nombre?: string;
    apellido_paterno?: string;
    apellido_materno?: string | null;
    nombre_completo?: string;
  } | null
) =>
  p
    ? p.nombre_completo ||
      [p.nombre, p.apellido_paterno, p.apellido_materno].filter(Boolean).join(" ")
    : "—";
