import React, { useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Checkbox,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControlLabel,
  Grid,
  MenuItem,
  TextField,
  Typography,
} from "@mui/material";
import { erroresCampos, mensajeError } from "actions/fhApi";
import { SelectAreaCascada, SelectCatalogo, SelectColaborador } from "./Selectores";
import { estiloBotonPrincipal } from "./PaginaFH";

export type TipoCampo =
  | "texto"
  | "numero"
  | "fecha"
  | "hora"
  | "area_texto"
  | "select"
  | "catalogo"
  | "area"
  | "colaborador"
  | "booleano"
  | "archivo"
  | "correo";

export interface CampoFH {
  nombre: string;
  etiqueta: string;
  tipo?: TipoCampo;
  requerido?: boolean;
  opciones?: { valor: any; etiqueta: string }[];
  catalogo?: string;
  paramsCatalogo?: Record<string, any>;
  ayuda?: string;
  ancho?: 2 | 3 | 4 | 5 | 6 | 8 | 12; // columnas en pantallas medianas
  deshabilitado?: boolean;
  mayusculas?: boolean;
  etiquetaInicial?: string; // texto a mostrar para un colaborador ya seleccionado
  aceptar?: string; // tipos de archivo aceptados, p. ej. .pdf,.docx
  visible?: (valores: Record<string, any>) => boolean;
}

interface CampoProps {
  campo: CampoFH;
  valor: any;
  error?: string;
  onCambio: (v: any) => void;
}

export const Campo: React.FC<CampoProps> = ({ campo, valor, error, onCambio }) => {
  const comun = {
    etiqueta: campo.etiqueta,
    valor,
    onCambio,
    error,
    requerido: campo.requerido,
    deshabilitado: campo.deshabilitado,
    ayuda: campo.ayuda,
  };
  switch (campo.tipo) {
    case "catalogo":
      return <SelectCatalogo {...comun} catalogo={campo.catalogo!} params={campo.paramsCatalogo} />;
    case "area":
      return <SelectAreaCascada {...comun} />;
    case "colaborador":
      return <SelectColaborador {...comun} etiquetaInicial={campo.etiquetaInicial} />;
    case "booleano":
      return (
        <FormControlLabel
          control={
            <Checkbox
              checked={!!valor}
              onChange={(e) => onCambio(e.target.checked)}
              disabled={campo.deshabilitado}
            />
          }
          label={campo.etiqueta}
        />
      );
    case "archivo":
      return (
        <Box>
          <Button variant="outlined" component="label" size="small">
            {campo.etiqueta}
            <input
              hidden
              type="file"
              accept={campo.aceptar || ".pdf,.jpg,.jpeg,.png"}
              onChange={(e) => onCambio(e.target.files?.[0] || null)}
            />
          </Button>
          <Typography variant="caption" display="block" color={error ? "error" : "text.secondary"}>
            {error || (valor?.name ? valor.name : campo.ayuda || "PDF, JPG o PNG, máximo 10 MB")}
          </Typography>
        </Box>
      );
    case "select":
      return (
        <TextField
          select
          fullWidth
          label={campo.etiqueta}
          value={valor ?? ""}
          required={campo.requerido}
          onChange={(e) => onCambio(e.target.value === "" ? null : e.target.value)}
          error={!!error}
          helperText={error || campo.ayuda}
          disabled={campo.deshabilitado}
        >
          {!campo.requerido && (
            <MenuItem value="">
              <em>Sin seleccionar</em>
            </MenuItem>
          )}
          {(campo.opciones || []).map((o) => (
            <MenuItem key={String(o.valor)} value={o.valor}>
              {o.etiqueta}
            </MenuItem>
          ))}
        </TextField>
      );
    default: {
      const tipoInput =
        { numero: "number", fecha: "date", hora: "time", correo: "email" }[campo.tipo as string] ||
        "text";
      return (
        <TextField
          fullWidth
          label={campo.etiqueta}
          type={tipoInput}
          value={valor ?? ""}
          required={campo.requerido}
          disabled={campo.deshabilitado}
          multiline={campo.tipo === "area_texto"}
          minRows={campo.tipo === "area_texto" ? 2 : undefined}
          InputLabelProps={
            ["fecha", "hora"].includes(campo.tipo || "") ? { shrink: true } : undefined
          }
          onChange={(e) => {
            const v = e.target.value;
            if (v === "") return onCambio(null);
            onCambio(campo.tipo === "numero" ? Number(v) : campo.mayusculas ? v.toUpperCase() : v);
          }}
          error={!!error}
          helperText={error || campo.ayuda}
        />
      );
    }
  }
};

interface FormularioProps {
  campos: CampoFH[];
  valores: Record<string, any>;
  errores?: Record<string, string>;
  onCambio: (nombre: string, valor: any) => void;
}

/** Rejilla de campos a partir de su configuración. */
export const Formulario: React.FC<FormularioProps> = ({
  campos,
  valores,
  errores = {},
  onCambio,
}) => (
  <Grid container spacing={2}>
    {campos
      .filter((c) => !c.visible || c.visible(valores))
      .map((c) => (
        <Grid item xs={12} md={c.ancho || 6} key={c.nombre}>
          <Campo
            campo={c}
            valor={valores[c.nombre]}
            error={errores[c.nombre]}
            onCambio={(v) => onCambio(c.nombre, v)}
          />
        </Grid>
      ))}
  </Grid>
);

/** Estado de un formulario con errores de la API mapeados por campo. */
export const useFormulario = (iniciales: Record<string, any>) => {
  const [valores, setValores] = useState<Record<string, any>>(iniciales);
  const [errores, setErrores] = useState<Record<string, string>>({});
  const cambiar = (nombre: string, valor: any) => {
    setValores((v) => ({ ...v, [nombre]: valor }));
    setErrores((e) => ({ ...e, [nombre]: "" }));
  };
  return { valores, setValores, errores, setErrores, cambiar };
};

interface ModalFormularioProps {
  abierto: boolean;
  titulo: string;
  descripcion?: React.ReactNode;
  campos: CampoFH[];
  iniciales?: Record<string, any>;
  textoGuardar?: string;
  onCerrar: () => void;
  onGuardar: (valores: Record<string, any>) => Promise<any>;
  ancho?: "sm" | "md" | "lg";
}

/** Diálogo con formulario. onGuardar lanza el error de la API; los 422 se pintan en cada campo. */
export const ModalFormulario: React.FC<ModalFormularioProps> = ({
  abierto,
  titulo,
  descripcion,
  campos,
  iniciales = {},
  textoGuardar = "Guardar",
  onCerrar,
  onGuardar,
  ancho = "md",
}) => {
  const { valores, setValores, errores, setErrores, cambiar } = useFormulario(iniciales);
  const [guardando, setGuardando] = useState(false);
  const [errorGeneral, setErrorGeneral] = useState("");

  useEffect(() => {
    if (abierto) {
      setValores(iniciales);
      setErrores({});
      setErrorGeneral("");
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [abierto]);

  const guardar = async () => {
    setGuardando(true);
    setErrorGeneral("");
    try {
      await onGuardar(valores);
      onCerrar();
    } catch (e) {
      const porCampo = erroresCampos(e);
      setErrores(porCampo);
      setErrorGeneral(
        Object.keys(porCampo).length ? "Revisa los campos marcados." : mensajeError(e)
      );
    } finally {
      setGuardando(false);
    }
  };

  return (
    <Dialog open={abierto} onClose={guardando ? undefined : onCerrar} maxWidth={ancho} fullWidth>
      <DialogTitle>{titulo}</DialogTitle>
      <DialogContent sx={{ pt: "20px !important" }}>
        {descripcion && <Box mb={2}>{descripcion}</Box>}
        {errorGeneral && (
          <Alert severity="error" sx={{ mb: 2 }}>
            {errorGeneral}
          </Alert>
        )}
        <Formulario campos={campos} valores={valores} errores={errores} onCambio={cambiar} />
      </DialogContent>
      <DialogActions sx={{ px: 3, pb: 2 }}>
        <Button onClick={onCerrar} disabled={guardando} color="inherit">
          Cancelar
        </Button>
        <Button
          variant="contained"
          onClick={guardar}
          disabled={guardando}
          sx={estiloBotonPrincipal}
          startIcon={guardando ? <CircularProgress size={16} color="inherit" /> : undefined}
        >
          {textoGuardar}
        </Button>
      </DialogActions>
    </Dialog>
  );
};

/** Confirmación con motivo opcional u obligatorio. */
export const Confirmar: React.FC<{
  abierto: boolean;
  titulo: string;
  mensaje: React.ReactNode;
  pedirMotivo?: "opcional" | "obligatorio";
  textoConfirmar?: string;
  peligro?: boolean;
  onCerrar: () => void;
  onConfirmar: (motivo: string) => Promise<any>;
}> = ({
  abierto,
  titulo,
  mensaje,
  pedirMotivo,
  textoConfirmar = "Confirmar",
  peligro,
  onCerrar,
  onConfirmar,
}) => {
  const [motivo, setMotivo] = useState("");
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState("");
  useEffect(() => {
    if (abierto) {
      setMotivo("");
      setError("");
    }
  }, [abierto]);
  const confirmar = async () => {
    if (pedirMotivo === "obligatorio" && !motivo.trim()) {
      setError("Escribe el motivo.");
      return;
    }
    setEnviando(true);
    try {
      await onConfirmar(motivo.trim());
      onCerrar();
    } catch (e) {
      setError(mensajeError(e));
    } finally {
      setEnviando(false);
    }
  };
  return (
    <Dialog open={abierto} onClose={enviando ? undefined : onCerrar} maxWidth="sm" fullWidth>
      <DialogTitle sx={{ color: peligro ? "error.main" : "text.primary" }}>{titulo}</DialogTitle>
      <DialogContent sx={{ pt: "20px !important" }}>
        <Typography variant="body2" component="div" mb={pedirMotivo ? 2 : 0}>
          {mensaje}
        </Typography>
        {pedirMotivo && (
          <TextField
            fullWidth
            multiline
            minRows={2}
            value={motivo}
            onChange={(e) => setMotivo(e.target.value)}
            label={pedirMotivo === "obligatorio" ? "Motivo (obligatorio)" : "Comentario (opcional)"}
          />
        )}
        {error && (
          <Alert severity="error" sx={{ mt: 2 }}>
            {error}
          </Alert>
        )}
      </DialogContent>
      <DialogActions sx={{ px: 3, pb: 2 }}>
        <Button onClick={onCerrar} disabled={enviando} color="inherit">
          Cancelar
        </Button>
        <Button
          variant="contained"
          onClick={confirmar}
          disabled={enviando}
          color={peligro ? "error" : "primary"}
        >
          {textoConfirmar}
        </Button>
      </DialogActions>
    </Dialog>
  );
};

const COLORES: Record<string, "default" | "success" | "warning" | "error" | "info"> = {
  ACTIVO: "success",
  BORRADOR: "warning",
  BAJA: "error",
  PENDIENTE: "warning",
  EN_ESPERA: "default",
  AUTORIZADA: "info",
  APLICADA: "success",
  RECHAZADA: "error",
  CANCELADA: "default",
  REGISTRADA: "success",
  CARGADO: "info",
  VALIDADO: "success",
  NO_APLICA: "default",
  NO_CUENTA: "warning",
  POR_AUTORIZAR: "warning",
  CUBIERTA: "success",
  REGISTRADO: "default",
  EN_ENTREVISTA: "info",
  SELECCIONADO: "info",
  DESCARTADO: "default",
  CONTRATADO: "success",
  ENVIADO: "success",
  ERROR: "error",
  SIN_CORREO: "warning",
  EN_COLA: "default",
  ENVIANDO: "info",
  TERMINADO: "success",
  EN_RECLUTAMIENTO: "info",
};

const TEXTOS: Record<string, string> = {
  EN_ESPERA: "En espera",
  NO_APLICA: "No aplica",
  NO_CUENTA: "No cuenta con él",
  POR_AUTORIZAR: "Por autorizar",
  AUTORIZADA: "Autorizada",
  EN_ENTREVISTA: "En entrevista",
  SIN_CORREO: "Sin correo",
  EN_COLA: "En cola",
};

/** Textos especiales por contexto (la requisición autorizada está en reclutamiento). */
export const textoEstatus = (valor: string) =>
  TEXTOS[valor] || valor.charAt(0) + valor.slice(1).toLowerCase().replace(/_/g, " ");

/** Etiqueta de estatus en estilo suave (fondo claro, texto del color). */
const TONOS: Record<string, [string, string]> = {
  success: ["#DCFCE7", "#15803D"],
  warning: ["#FEF3C7", "#B45309"],
  error: ["#FEE2E2", "#B91C1C"],
  info: ["#E0F2FE", "#0369A1"],
  primary: ["#E0E7FF", "#4338CA"],
  secondary: ["#E0F2FE", "#0369A1"],
  default: ["#F1F5F9", "#475569"],
};

export const Estatus: React.FC<{ valor?: string | null }> = ({ valor }) => {
  if (!valor) return null;
  const [fondo, texto] = TONOS[(COLORES[valor] as string) || "default"] || TONOS.default;
  return (
    <Chip
      size="small"
      label={textoEstatus(valor)}
      sx={{
        bgcolor: fondo,
        color: texto,
        "&::before": {
          content: '""',
          width: 6,
          height: 6,
          borderRadius: "50%",
          bgcolor: texto,
          ml: 1,
          mr: -0.25,
        },
      }}
    />
  );
};
