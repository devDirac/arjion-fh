import React, { useState } from "react";
import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Divider,
  Grid,
  Icon,
  IconButton,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import { useNavigate } from "react-router-dom";
import PaginaFH from "components/FH/PaginaFH";
import TablaFH from "components/FH/TablaFH";
import { ModalFormulario } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import DetalleTransferencia from "components/FH/DetalleTransferencia";
import { fh, mensajeError } from "actions/fhApi";
import { formatoFecha, formatoMoneda, nombrePersona, useCarga } from "hooks/useFh";
import { usePermisos } from "hooks/useSesion";
import { Autorizacion } from "types/fh";

/** Bandeja de autorizaciones del usuario (incluye las delegadas) y sus delegaciones. */
const AutorizacionesPage: React.FC = () => {
  const aviso = useAviso();
  const { usuario, puede } = usePermisos();
  const [respuesta, setRespuesta] = useState<{ a: Autorizacion; autoriza: boolean } | null>(null);
  const [delegando, setDelegando] = useState(false);

  const {
    datos: pendientes,
    cargando,
    error,
    recargar,
  } = useCarga<Autorizacion[]>(() => fh.get("getMisAutorizacionesPendientes"), [], []);
  const { datos: delegaciones, recargar: recargarDelegaciones } = useCarga<any[]>(
    () => fh.get("getDelegaciones"),
    [],
    []
  );

  return (
    <PaginaFH
      titulo="Mis autorizaciones"
      subtitulo="Trámites que esperan tu respuesta."
      cargando={cargando}
      error={error}
    >
      {pendientes.length === 0 && !cargando && (
        <Alert severity="success" sx={{ mb: 3 }}>
          No tienes autorizaciones pendientes.
        </Alert>
      )}
      <Grid container spacing={2} mb={4}>
        {pendientes.map((a) => (
          <Grid item xs={12} lg={6} key={a.id}>
            <Card sx={{ border: "1px solid #e0e0e0", height: "100%" }}>
              <CardContent>
                <Box display="flex" justifyContent="space-between" alignItems="center" mb={1}>
                  <Typography variant="h6">{tituloTramite(a)}</Typography>
                  {a.rol && (
                    <Chip
                      size="small"
                      variant="outlined"
                      label={`Para: ${a.rol.nombre}${a.empresa ? ` · ${a.empresa.clave}` : ""}`}
                    />
                  )}
                  {a.delegada && (
                    <Chip
                      size="small"
                      color="warning"
                      label={`Delegada por ${nombrePersona(a.autorizador)}`}
                    />
                  )}
                </Box>
                {a.tipo_tramite === "TRANSFERENCIA" && a.tramite && (
                  <DetalleTransferencia t={a.tramite} />
                )}
                {a.tipo_tramite === "INCIDENCIA" && a.tramite && (
                  <DetalleIncidencia i={a.tramite} />
                )}
                {a.tipo_tramite === "REQUISICION" && a.tramite && (
                  <DetalleRequisicion r={a.tramite} />
                )}
                {a.tipo_tramite === "SUELDO" && a.tramite && <DetalleSueldo s={a.tramite} />}
                <Divider sx={{ my: 2 }} />
                <Box display="flex" justifyContent="flex-end" gap={1}>
                  <Button
                    variant="outlined"
                    color="error"
                    startIcon={<Icon>close</Icon>}
                    onClick={() => setRespuesta({ a, autoriza: false })}
                  >
                    Rechazar
                  </Button>
                  <Button
                    variant="contained"
                    startIcon={<Icon>check</Icon>}
                    color="success"
                    onClick={() => setRespuesta({ a, autoriza: true })}
                  >
                    Autorizar
                  </Button>
                </Box>
              </CardContent>
            </Card>
          </Grid>
        ))}
      </Grid>

      <Box display="flex" justifyContent="space-between" alignItems="center" mb={1}>
        <Box>
          <Typography variant="h6">Delegaciones</Typography>
          <Typography variant="body2" color="text.secondary">
            Si vas a estar ausente, nombra a un suplente para que responda por ti en esas fechas.
          </Typography>
        </Box>
        <Button
          size="small"
          startIcon={<Icon>person_add_alt</Icon>}
          onClick={() => setDelegando(true)}
        >
          Delegar mis autorizaciones
        </Button>
      </Box>
      <TablaFH
        denso
        filas={delegaciones}
        vacio="Sin delegaciones vigentes."
        columnas={[
          {
            campo: "autorizador",
            titulo: "Autorizador",
            render: (d: any) => nombrePersona(d.autorizador),
          },
          { campo: "suplente", titulo: "Suplente", render: (d: any) => nombrePersona(d.suplente) },
          {
            campo: "fecha_inicio",
            titulo: "Del",
            render: (d: any) => formatoFecha(d.fecha_inicio),
          },
          { campo: "fecha_fin", titulo: "Al", render: (d: any) => formatoFecha(d.fecha_fin) },
        ]}
        acciones={(d: any) =>
          d.id_autorizador === usuario?.id || puede("seguridad.administrar") ? (
            <Tooltip title="Cancelar delegación">
              <IconButton
                size="small"
                onClick={async () => {
                  try {
                    await fh.put("cancelarDelegacion", { id: d.id });
                    aviso.exito("Delegación cancelada.");
                    recargarDelegaciones();
                  } catch (e) {
                    aviso.error(e);
                  }
                }}
              >
                <Icon>cancel</Icon>
              </IconButton>
            </Tooltip>
          ) : null
        }
      />

      <Responder
        respuesta={respuesta}
        onCerrar={() => setRespuesta(null)}
        onHecho={(t: any) => {
          aviso.exito(
            t.estatus === "APLICADA"
              ? "Autorizada y aplicada al expediente."
              : t.estatus === "AUTORIZADA" && respuesta?.a.tipo_tramite === "TRANSFERENCIA"
              ? "Autorizada; se aplicará en la fecha efectiva."
              : t.estatus === "AUTORIZADA" && respuesta?.a.tipo_tramite === "SUELDO"
              ? "Autorizado; el sueldo cambiará en su fecha de inicio."
              : t.estatus === "AUTORIZADA" && respuesta?.a.tipo_tramite === "REQUISICION"
              ? "Requisición autorizada; pasa a Factor Humano para reclutamiento."
              : t.estatus === "AUTORIZADA"
              ? "Autorizada."
              : t.estatus === "RECHAZADA"
              ? "Rechazada; se notificó al solicitante."
              : "Respuesta registrada; sigue el siguiente autorizador."
          );
          recargar();
        }}
      />

      <ModalFormulario
        abierto={delegando}
        titulo="Delegar mis autorizaciones"
        ancho="sm"
        campos={[
          ...(puede("seguridad.administrar")
            ? [
                {
                  nombre: "id_autorizador",
                  etiqueta: "Autorizador (vacío = yo)",
                  tipo: "colaborador" as const,
                  ancho: 12 as const,
                },
              ]
            : []),
          {
            nombre: "id_suplente",
            etiqueta: "Suplente",
            tipo: "colaborador",
            requerido: true,
            ancho: 12,
          },
          { nombre: "fecha_inicio", etiqueta: "Del", tipo: "fecha", requerido: true, ancho: 6 },
          { nombre: "fecha_fin", etiqueta: "Al", tipo: "fecha", requerido: true, ancho: 6 },
        ]}
        onCerrar={() => setDelegando(false)}
        onGuardar={async (v) => {
          await fh.post("createDelegacion", v);
          aviso.exito("Delegación registrada.");
          recargarDelegaciones();
        }}
      />
    </PaginaFH>
  );
};

const tituloTramite = (a: Autorizacion) => {
  const t = a.tramite || {};
  switch (a.tipo_tramite) {
    case "TRANSFERENCIA":
      return `Transferencia · ${nombrePersona(t.colaborador)}`;
    case "INCIDENCIA":
      return `${t.tipo?.nombre || "Incidencia"} · ${nombrePersona(t.colaborador)}`;
    case "REQUISICION":
      return `Requisición ${t.folio} · ${t.puesto?.nombre || ""}`;
    case "SUELDO":
      return `Cambio de sueldo · ${nombrePersona(t.colaborador)}`;
    default:
      return a.tipo_tramite;
  }
};

const Fila: React.FC<{ etiqueta: string; children: React.ReactNode }> = ({
  etiqueta,
  children,
}) => (
  <Box display="flex" gap={1} mb={0.5}>
    <Typography variant="body2" color="text.secondary" minWidth={130}>
      {etiqueta}
    </Typography>
    <Typography variant="body2" component="div">
      {children}
    </Typography>
  </Box>
);

const DetalleIncidencia: React.FC<{ i: any }> = ({ i }) => (
  <Box>
    <Fila etiqueta="Periodo">
      Del {formatoFecha(i.fecha_inicio)} al {formatoFecha(i.fecha_fin)} · <b>{i.dias}</b> días
      hábiles
    </Fila>
    {i.folio && <Fila etiqueta="Folio">{i.folio}</Fila>}
    <Fila etiqueta="Registró">{nombrePersona(i.registro)}</Fila>
    {i.comentario && <Fila etiqueta="Comentario">{i.comentario}</Fila>}
  </Box>
);

const DetalleRequisicion: React.FC<{ r: any }> = ({ r }) => {
  const navigate = useNavigate();
  return (
    <Box>
      <Fila etiqueta="Vacante">
        {r.plazas} plaza{r.plazas === 1 ? "" : "s"} de <b>{r.puesto?.nombre}</b> en {r.area?.nombre}{" "}
        ({r.empresa?.clave})
      </Fila>
      <Fila etiqueta="Sueldo">
        Hasta {formatoMoneda(r.sueldo_autorizado ?? r.sueldo_pretendido)}
      </Fila>
      <Fila etiqueta="Solicitó">{nombrePersona(r.solicitante)}</Fila>
      <Fila etiqueta="Justificación">{r.justificacion}</Fila>
      <Button
        size="small"
        startIcon={<Icon>open_in_new</Icon>}
        onClick={() => navigate(`/fh/requisiciones/${r.id}`)}
      >
        Ver requisición completa
      </Button>
    </Box>
  );
};

const DetalleSueldo: React.FC<{ s: any }> = ({ s }) => {
  const navigate = useNavigate();
  const extras = [
    ["Compensaciones", s.compensaciones],
    ["Viáticos", s.viaticos],
    ["Comp. especial", s.compensacion_especial],
    ["Prima vacacional", s.prima_vacacional],
    ["Otros", s.otros],
  ].filter(([, v]) => Number(v) > 0);
  return (
    <Box>
      <Fila etiqueta="Colaborador">
        <b>{nombrePersona(s.colaborador)}</b>
        {s.colaborador?.puesto ? ` · ${s.colaborador.puesto.nombre}` : ""}
        {s.colaborador?.area ? ` · ${s.colaborador.area.nombre}` : ""}
      </Fila>
      <Fila etiqueta="Sueldo">
        {formatoMoneda(s.sueldo_anterior)} → <b>{formatoMoneda(s.sueldo)}</b>
      </Fila>
      {extras.map(([k, v]) => (
        <Fila key={k} etiqueta={k}>
          {formatoMoneda(v)}
        </Fila>
      ))}
      <Fila etiqueta="A partir de">{formatoFecha(s.fecha_inicio)}</Fila>
      <Fila etiqueta="Motivo">{s.motivo}</Fila>
      <Fila etiqueta="Solicitó">{nombrePersona(s.solicitante)}</Fila>
      <Button
        size="small"
        startIcon={<Icon>open_in_new</Icon>}
        onClick={() => navigate(`/fh/colaboradores/${s.id_colaborador}?tab=sueldo`)}
      >
        Ver expediente
      </Button>
    </Box>
  );
};

/** Respuesta a un paso: comentario (obligatorio al rechazar) y, en requisiciones, sueldo autorizado. */
const Responder: React.FC<{
  respuesta: { a: Autorizacion; autoriza: boolean } | null;
  onCerrar: () => void;
  onHecho: (t: any) => void;
}> = ({ respuesta, onCerrar, onHecho }) => {
  const [comentario, setComentario] = useState("");
  const [sueldo, setSueldo] = useState<string>("");
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState("");
  const esRequisicion = respuesta?.a.tipo_tramite === "REQUISICION";
  React.useEffect(() => {
    if (respuesta) {
      setComentario("");
      setError("");
      const r = respuesta.a.tramite;
      setSueldo(esRequisicion ? String(r?.sueldo_autorizado ?? r?.sueldo_pretendido ?? "") : "");
    }
  }, [respuesta, esRequisicion]);
  if (!respuesta) return null;
  const { a, autoriza } = respuesta;
  const enviar = async () => {
    if (!autoriza && !comentario.trim()) {
      setError("Escribe el motivo del rechazo.");
      return;
    }
    setEnviando(true);
    try {
      const t = await fh.put("responderAutorizacion", {
        id_autorizacion: a.id,
        autoriza,
        comentario: comentario.trim() || null,
        sueldo_autorizado: esRequisicion && autoriza && sueldo !== "" ? Number(sueldo) : undefined,
      });
      onHecho(t);
      onCerrar();
    } catch (e) {
      setError(mensajeError(e));
    } finally {
      setEnviando(false);
    }
  };
  return (
    <Dialog open onClose={enviando ? undefined : onCerrar} maxWidth="sm" fullWidth>
      <DialogTitle sx={{ color: autoriza ? "text.primary" : "error.main" }}>
        {autoriza ? "Autorizar" : "Rechazar"} · {tituloTramite(a)}
      </DialogTitle>
      <DialogContent sx={{ pt: "20px !important" }}>
        {esRequisicion && autoriza && (
          <TextField
            fullWidth
            type="number"
            label="Sueldo autorizado (puedes ajustarlo)"
            value={sueldo}
            onChange={(e) => setSueldo(e.target.value)}
            sx={{ mb: 2 }}
          />
        )}
        <TextField
          fullWidth
          multiline
          minRows={2}
          label={autoriza ? "Comentario (opcional)" : "Motivo (obligatorio)"}
          value={comentario}
          onChange={(e) => setComentario(e.target.value)}
        />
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
          onClick={enviar}
          disabled={enviando}
          startIcon={enviando ? <CircularProgress size={16} color="inherit" /> : undefined}
          color={autoriza ? "success" : "error"}
        >
          {autoriza ? "Autorizar" : "Rechazar"}
        </Button>
      </DialogActions>
    </Dialog>
  );
};

export default AutorizacionesPage;
