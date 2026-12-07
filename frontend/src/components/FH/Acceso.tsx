import React, { useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Checkbox,
  Chip,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControlLabel,
  Icon,
  IconButton,
  InputAdornment,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import { erroresCampos, fh, mensajeError } from "actions/fhApi";
import { useAviso } from "./Avisos";
import { Sesion } from "types/fh";
import { marca } from "tema/temaFH";

export interface AccesoNuevo {
  usuario: string;
  password_temporal: string;
  enviado_a?: string | null;
  url?: string;
}

export interface ResumenAcceso {
  usuario: string | null;
  tiene_password: boolean;
  password_de_arjion?: boolean;
  debe_cambiar_password: boolean;
  password_actualizado_at: string | null;
  ultimo_acceso_at: string | null;
  entra_por_arjion: boolean;
}

/** Campo de contraseña con botón para mostrarla. */
export const CampoPassword: React.FC<{
  etiqueta: string;
  valor: string;
  onCambio: (v: string) => void;
  error?: string;
  autoFocus?: boolean;
  autoComplete?: string;
  ayuda?: string;
  onEnter?: () => void;
}> = ({ etiqueta, valor, onCambio, error, autoFocus, autoComplete, ayuda, onEnter }) => {
  const [ver, setVer] = useState(false);
  return (
    <TextField
      fullWidth
      label={etiqueta}
      type={ver ? "text" : "password"}
      value={valor}
      autoFocus={autoFocus}
      autoComplete={autoComplete}
      onChange={(e) => onCambio(e.target.value)}
      onKeyDown={(e) => e.key === "Enter" && onEnter?.()}
      error={!!error}
      helperText={error || ayuda}
      InputProps={{
        endAdornment: (
          <InputAdornment position="end">
            <IconButton
              size="small"
              aria-label={ver ? "Ocultar contraseña" : "Mostrar contraseña"}
              onClick={() => setVer((v) => !v)}
              edge="end"
            >
              <Icon fontSize="small">{ver ? "visibility_off" : "visibility"}</Icon>
            </IconButton>
          </InputAdornment>
        ),
      }}
    />
  );
};

const REGLAS = [
  { texto: "8 caracteres o más", ok: (p: string) => p.length >= 8 },
  { texto: "Al menos una letra", ok: (p: string) => /[A-Za-zÁÉÍÓÚÑáéíóúñ]/.test(p) },
  { texto: "Al menos un número", ok: (p: string) => /\d/.test(p) },
];

/** Formulario para cambiar la contraseña propia. Devuelve la sesión actualizada. */
export const FormCambiarPassword: React.FC<{
  temporal?: boolean;
  sinActual?: boolean; // quien entra desde Arjion y aún no tiene contraseña propia
  onListo: (s: Sesion) => void;
  onCancelar?: () => void;
}> = ({ temporal, sinActual, onListo, onCancelar }) => {
  const [actual, setActual] = useState("");
  const [nueva, setNueva] = useState("");
  const [confirmacion, setConfirmacion] = useState("");
  const [errores, setErrores] = useState<Record<string, string>>({});
  const [error, setError] = useState("");
  const [guardando, setGuardando] = useState(false);
  const valida =
    REGLAS.every((r) => r.ok(nueva)) && nueva === confirmacion && (sinActual || !!actual);

  const guardar = async () => {
    if (!valida) return;
    setGuardando(true);
    setError("");
    setErrores({});
    try {
      const s = await fh.put<Sesion>("cambiarMiPassword", {
        password_actual: sinActual ? undefined : actual,
        password: nueva,
        password_confirmation: confirmacion,
      });
      onListo(s);
    } catch (e) {
      const porCampo = erroresCampos(e);
      setErrores(porCampo);
      setError(Object.keys(porCampo).length ? "" : mensajeError(e));
    } finally {
      setGuardando(false);
    }
  };

  return (
    <Box display="grid" gap={2}>
      {error && <Alert severity="error">{error}</Alert>}
      {!sinActual && (
        <CampoPassword
          etiqueta={temporal ? "Contraseña temporal" : "Contraseña actual"}
          valor={actual}
          onCambio={setActual}
          error={errores.password_actual}
          autoFocus
          autoComplete="current-password"
        />
      )}
      <CampoPassword
        etiqueta="Nueva contraseña"
        valor={nueva}
        onCambio={setNueva}
        error={errores.password}
        autoComplete="new-password"
      />
      <CampoPassword
        etiqueta="Confirma la nueva contraseña"
        valor={confirmacion}
        onCambio={setConfirmacion}
        error={
          confirmacion && confirmacion !== nueva ? "No coincide con la nueva contraseña" : undefined
        }
        autoComplete="new-password"
        onEnter={guardar}
      />
      <Box display="flex" gap={1} flexWrap="wrap">
        {REGLAS.map((r) => {
          const ok = r.ok(nueva);
          return (
            <Chip
              key={r.texto}
              size="small"
              icon={
                <Icon sx={{ fontSize: "16px !important" }}>
                  {ok ? "check_circle" : "radio_button_unchecked"}
                </Icon>
              }
              label={r.texto}
              color={ok ? "success" : "default"}
              variant={ok ? "filled" : "outlined"}
            />
          );
        })}
      </Box>
      <Box display="flex" justifyContent="flex-end" gap={1}>
        {onCancelar && (
          <Button onClick={onCancelar} disabled={guardando}>
            Cancelar
          </Button>
        )}
        <Button variant="contained" onClick={guardar} disabled={!valida || guardando}>
          {guardando ? "Guardando..." : "Guardar contraseña"}
        </Button>
      </Box>
    </Box>
  );
};

export const DialogoCambiarPassword: React.FC<{
  abierto: boolean;
  sinActual?: boolean;
  onCerrar: () => void;
  onListo: (s: Sesion) => void;
}> = ({ abierto, sinActual, onCerrar, onListo }) => (
  <Dialog open={abierto} onClose={onCerrar} maxWidth="xs" fullWidth>
    <DialogTitle>{sinActual ? "Crear contraseña" : "Cambiar contraseña"}</DialogTitle>
    <DialogContent>
      <Box pt={1}>
        {sinActual && (
          <Typography variant="body2" color="text.secondary" mb={2}>
            Con ella también podrás entrar directo, sin pasar por Arjion.
          </Typography>
        )}
        {abierto && (
          <FormCambiarPassword sinActual={sinActual} onListo={onListo} onCancelar={onCerrar} />
        )}
      </Box>
    </DialogContent>
  </Dialog>
);

const Copiable: React.FC<{ etiqueta: string; valor: string; mono?: boolean }> = ({
  etiqueta,
  valor,
  mono,
}) => {
  const aviso = useAviso();
  return (
    <Box
      display="flex"
      alignItems="center"
      justifyContent="space-between"
      px={2}
      py={1.25}
      sx={{ border: `1px solid ${marca.borde}`, borderRadius: 2, bgcolor: marca.fondo }}
    >
      <Box minWidth={0}>
        <Typography variant="caption" color="text.secondary">
          {etiqueta}
        </Typography>
        <Typography
          sx={{
            fontWeight: 700,
            fontSize: mono ? 18 : 15,
            letterSpacing: mono ? 1 : 0,
            fontFamily: mono
              ? "ui-monospace, SFMono-Regular, Menlo, Consolas, monospace"
              : undefined,
            wordBreak: "break-all",
          }}
        >
          {valor}
        </Typography>
      </Box>
      <Tooltip title="Copiar">
        <IconButton
          aria-label={`Copiar ${etiqueta.toLowerCase()}`}
          onClick={() => {
            navigator.clipboard?.writeText(valor);
            aviso.exito(`${etiqueta} copiado.`);
          }}
        >
          <Icon fontSize="small">content_copy</Icon>
        </IconButton>
      </Tooltip>
    </Box>
  );
};

/** Muestra una sola vez el usuario y la contraseña temporal recién generados. */
export const DialogoCredenciales: React.FC<{
  acceso: AccesoNuevo | null;
  nombre?: string;
  onCerrar: () => void;
}> = ({ acceso: actual, nombre, onCerrar }) => {
  // Conserva los datos mientras el diálogo se cierra, para que no se vacíe en la animación
  const [ultimo, setUltimo] = useState<AccesoNuevo | null>(actual);
  useEffect(() => {
    if (actual) setUltimo(actual);
  }, [actual]);
  const acceso = actual || ultimo;
  const url = acceso?.url || window.location.origin;
  const texto = acceso
    ? `Tu acceso a Arjion · Factor Humano\nDirección: ${url}\nUsuario: ${acceso.usuario}\nContraseña temporal: ${acceso.password_temporal}\nAl entrar te pedirá cambiarla.`
    : "";
  const aviso = useAviso();
  return (
    <Dialog open={!!actual} maxWidth="xs" fullWidth onClose={onCerrar}>
      <DialogTitle>Acceso al sistema{nombre ? ` · ${nombre}` : ""}</DialogTitle>
      <DialogContent>
        {acceso && (
          <Box display="grid" gap={1.5}>
            <Alert severity="warning" icon={<Icon>visibility</Icon>}>
              La contraseña temporal <b>solo se muestra ahora</b>. Entrégala al colaborador; al
              entrar por primera vez deberá cambiarla.
            </Alert>
            {acceso.enviado_a && (
              <Alert severity="success">Se envió por correo a {acceso.enviado_a}.</Alert>
            )}
            <Copiable etiqueta="Usuario" valor={acceso.usuario} />
            <Copiable etiqueta="Contraseña temporal" valor={acceso.password_temporal} mono />
            <Typography variant="caption" color="text.secondary">
              Dirección para entrar: {url}
            </Typography>
          </Box>
        )}
      </DialogContent>
      <DialogActions>
        <Button
          startIcon={<Icon>content_copy</Icon>}
          onClick={() => {
            navigator.clipboard?.writeText(texto);
            aviso.exito("Datos de acceso copiados.");
          }}
        >
          Copiar todo
        </Button>
        <Button variant="contained" onClick={onCerrar}>
          Listo
        </Button>
      </DialogActions>
    </Dialog>
  );
};

const fechaHora = (v?: string | null) =>
  v
    ? new Date(v.replace(" ", "T")).toLocaleString("es-MX", {
        dateStyle: "medium",
        timeStyle: "short",
      })
    : "—";

/** Recuadro "Acceso al sistema" del expediente (solo para quien puede editar al colaborador). */
export const PanelAcceso: React.FC<{
  idColaborador: number;
  nombre: string;
  activo: boolean;
  correo?: string | null;
  acceso: ResumenAcceso;
  onCambio: () => void;
}> = ({ idColaborador, nombre, activo, correo, acceso, onCambio }) => {
  const [confirmando, setConfirmando] = useState(false);
  const [enviar, setEnviar] = useState(!!correo);
  const [generando, setGenerando] = useState(false);
  const [error, setError] = useState("");
  const [nuevo, setNuevo] = useState<AccesoNuevo | null>(null);

  const estado = acceso.password_de_arjion
    ? { color: "info" as const, texto: "Entra con su contraseña de Arjion" }
    : !acceso.tiene_password
    ? acceso.entra_por_arjion
      ? { color: "default" as const, texto: "Entra desde Arjion (sin contraseña propia)" }
      : { color: "warning" as const, texto: "Sin contraseña" }
    : acceso.debe_cambiar_password
    ? { color: "warning" as const, texto: "Contraseña temporal pendiente de cambio" }
    : { color: "success" as const, texto: "Contraseña asignada" };

  const generar = async () => {
    setGenerando(true);
    setError("");
    try {
      const r = await fh.post<AccesoNuevo>("generarAccesoColaborador", {
        id: idColaborador,
        enviar_correo: enviar,
      });
      setConfirmando(false);
      setNuevo(r);
    } catch (e) {
      setError(mensajeError(e));
    } finally {
      setGenerando(false);
    }
  };

  return (
    <Box
      p={2}
      mb={3}
      sx={{ border: `1px solid ${marca.borde}`, borderRadius: 3, bgcolor: "#fff" }}
      display="flex"
      alignItems={{ xs: "flex-start", md: "center" }}
      flexDirection={{ xs: "column", md: "row" }}
      gap={2}
    >
      <Box
        sx={{
          width: 40,
          height: 40,
          borderRadius: 2,
          display: "grid",
          placeItems: "center",
          bgcolor: `${marca.indigo}14`,
          color: marca.indigo,
          flex: "0 0 auto",
        }}
      >
        <Icon>key</Icon>
      </Box>
      <Box flex={1} minWidth={0}>
        <Box display="flex" alignItems="center" gap={1} flexWrap="wrap">
          <Typography variant="subtitle1" fontWeight={700}>
            Acceso al sistema
          </Typography>
          <Chip size="small" color={estado.color} label={estado.texto} />
        </Box>
        <Typography variant="body2" color="text.secondary">
          Usuario: <b>{acceso.usuario || "se asigna al generar la contraseña"}</b> · Último acceso:{" "}
          {fechaHora(acceso.ultimo_acceso_at)}
        </Typography>
      </Box>
      {activo ? (
        <Button
          variant="outlined"
          startIcon={<Icon>{acceso.tiene_password ? "lock_reset" : "vpn_key"}</Icon>}
          onClick={() => setConfirmando(true)}
        >
          {acceso.tiene_password ? "Restablecer contraseña" : "Generar contraseña"}
        </Button>
      ) : (
        <Typography variant="caption" color="text.secondary">
          Se genera al activar al colaborador.
        </Typography>
      )}

      <Dialog open={confirmando} onClose={() => setConfirmando(false)} maxWidth="xs" fullWidth>
        <DialogTitle>
          {acceso.tiene_password ? "Restablecer contraseña" : "Generar contraseña"}
        </DialogTitle>
        <DialogContent>
          {error && (
            <Alert severity="error" sx={{ mb: 2 }}>
              {error}
            </Alert>
          )}
          <Typography variant="body2" mb={2}>
            Se creará una contraseña temporal para <b>{nombre}</b>
            {acceso.tiene_password
              ? "; la anterior deja de funcionar y se cierran sus sesiones"
              : ""}
            . Al entrar, el sistema le pedirá cambiarla.
          </Typography>
          <FormControlLabel
            control={
              <Checkbox
                checked={enviar}
                disabled={!correo}
                onChange={(e) => setEnviar(e.target.checked)}
              />
            }
            label={correo ? `Enviarla también a ${correo}` : "Sin correo registrado para enviarla"}
          />
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setConfirmando(false)} disabled={generando}>
            Cancelar
          </Button>
          <Button variant="contained" onClick={generar} disabled={generando}>
            {generando ? "Generando..." : "Generar"}
          </Button>
        </DialogActions>
      </Dialog>
      <DialogoCredenciales
        acceso={nuevo}
        nombre={nombre}
        onCerrar={() => {
          setNuevo(null);
          onCambio();
        }}
      />
    </Box>
  );
};
