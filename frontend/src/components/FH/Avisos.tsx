import React, { createContext, useCallback, useContext, useState } from "react";
import { Alert, Snackbar } from "@mui/material";
import { mensajeError } from "actions/fhApi";

type Aviso = { tipo: "success" | "error" | "info" | "warning"; texto: string };

const AvisoCtx = createContext<{
  exito: (t: string) => void;
  error: (e: any) => void;
  info: (t: string) => void;
}>({ exito: () => undefined, error: () => undefined, info: () => undefined });

/** Avisos tipo "snackbar" para toda la app: const aviso = useAviso(); aviso.exito("Guardado"). */
export const AvisoProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [aviso, setAviso] = useState<Aviso | null>(null);
  // Conserva el último aviso mientras se cierra (si no, el recuadro se vacía y cambia de color)
  const [abierto, setAbierto] = useState(false);
  const mostrar = useCallback((a: Aviso) => {
    setAviso(a);
    setAbierto(true);
  }, []);
  const exito = useCallback((texto: string) => mostrar({ tipo: "success", texto }), [mostrar]);
  const info = useCallback((texto: string) => mostrar({ tipo: "info", texto }), [mostrar]);
  const error = useCallback(
    (e: any) => mostrar({ tipo: "error", texto: typeof e === "string" ? e : mensajeError(e) }),
    [mostrar]
  );
  return (
    <AvisoCtx.Provider value={{ exito, error, info }}>
      {children}
      <Snackbar
        open={abierto}
        autoHideDuration={aviso?.tipo === "error" ? 8000 : 4000}
        onClose={(_, motivo) => motivo !== "clickaway" && setAbierto(false)}
        anchorOrigin={{ vertical: "bottom", horizontal: "center" }}
      >
        <Alert
          severity={aviso?.tipo || "info"}
          variant="filled"
          onClose={() => setAbierto(false)}
          sx={{ minWidth: 320 }}
        >
          {aviso?.texto}
        </Alert>
      </Snackbar>
    </AvisoCtx.Provider>
  );
};

export const useAviso = () => useContext(AvisoCtx);
