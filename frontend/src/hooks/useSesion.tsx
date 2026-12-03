import { useCallback, useEffect, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { useDispatch, useSelector } from "react-redux";
import { fh, mensajeError, TOKEN_KEY } from "actions/fhApi";
import { resetState, setSesion } from "actions/auth";
import { Alcance, Sesion } from "types/fh";

type EstadoSesion = "cargando" | "lista" | "sin-sesion";

/**
 * Entrada al módulo:
 *  1) Arjion abre la app con ?id=<id_usuario cifrado>  -> iniciarSesion -> token.
 *  2) Si ya hay token guardado -> getSesion (refresca usuario y permisos).
 *  3) Sin ninguno -> pantalla de entrada con usuario y contraseña (iniciarSesionUsuario).
 */
export const useSesion = () => {
  const dispatch = useDispatch();
  const [params, setParams] = useSearchParams();
  const [estado, setEstado] = useState<EstadoSesion>("cargando");
  const [error, setError] = useState("");

  const entrarConId = useCallback(
    async (idCifrado: string) => {
      setEstado("cargando");
      try {
        const r = await fh.post<Sesion & { token: string }>("iniciarSesion", { id: idCifrado });
        localStorage.setItem(TOKEN_KEY, r.token);
        dispatch(setSesion({ usuario: r.usuario, permisos: r.permisos }));
        setEstado("lista");
      } catch (e) {
        setError(mensajeError(e));
        setEstado("sin-sesion");
      }
    },
    [dispatch]
  );

  /** Entrada con usuario (o correo) y contraseña. Lanza el error para que la pantalla lo muestre. */
  const entrarConUsuario = useCallback(
    async (usuario: string, password: string) => {
      const r = await fh.post<Sesion & { token: string }>("iniciarSesionUsuario", {
        usuario,
        password,
      });
      localStorage.setItem(TOKEN_KEY, r.token);
      dispatch(setSesion({ usuario: r.usuario, permisos: r.permisos }));
      setError("");
      setEstado("lista");
    },
    [dispatch]
  );

  /** Refresca usuario y permisos (por ejemplo, después de cambiar la contraseña). */
  const actualizarSesion = useCallback((s: Sesion) => dispatch(setSesion(s)), [dispatch]);

  const entrarConToken = useCallback(
    async (token?: string) => {
      if (token) localStorage.setItem(TOKEN_KEY, token);
      if (!localStorage.getItem(TOKEN_KEY)) {
        setEstado("sin-sesion");
        return;
      }
      setEstado("cargando");
      try {
        const r = await fh.get<Sesion>("getSesion");
        dispatch(setSesion(r));
        setEstado("lista");
      } catch (e) {
        localStorage.removeItem(TOKEN_KEY);
        setError(mensajeError(e));
        setEstado("sin-sesion");
      }
    },
    [dispatch]
  );

  const cerrarSesion = useCallback(async () => {
    try {
      await fh.post("cerrarSesion");
    } catch {
      // aunque falle, se limpia localmente
    }
    localStorage.removeItem(TOKEN_KEY);
    dispatch(resetState());
    setEstado("sin-sesion");
  }, [dispatch]);

  useEffect(() => {
    const id = params.get("id");
    if (id) {
      params.delete("id");
      setParams(params, { replace: true }); // no dejar el id cifrado en la barra de direcciones
      entrarConId(id);
    } else {
      entrarConToken();
    }
    const vencida = () => {
      setError("Tu sesión venció. Vuelve a entrar.");
      setEstado("sin-sesion");
    };
    window.addEventListener("fh:sesion-vencida", vencida);
    return () => window.removeEventListener("fh:sesion-vencida", vencida);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  return {
    estado,
    error,
    entrarConId,
    entrarConToken,
    entrarConUsuario,
    actualizarSesion,
    cerrarSesion,
  };
};

/** Permisos del usuario en sesión: puede("colaboradores.editar"), alcance("colaboradores.ver"). */
export const usePermisos = () => {
  const sesion = useSelector((s: any) => s?.app?.sesion as Sesion);
  const permisos = { ...(sesion?.permisos || {}) };
  // Registrar vacaciones del equipo solo aplica a quien tiene colaboradores a su cargo (la API lo valida igual)
  if (!sesion?.usuario?.tiene_equipo) {
    delete permisos["incidencias.equipo"];
  }
  return {
    usuario: sesion?.usuario,
    permisos,
    puede: (...claves: string[]) => claves.some((c) => !!permisos[c]),
    alcance: (clave: string): Alcance | undefined => permisos[clave],
  };
};
