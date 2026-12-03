import React, { useState } from "react";
import {
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Grid,
  Icon,
  IconButton,
  MenuItem,
  TextField,
  Tooltip,
} from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import TablaFH from "components/FH/TablaFH";
import { Confirmar, Estatus } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import SolicitarTransferencia from "components/FH/SolicitarTransferencia";
import DetalleTransferencia from "components/FH/DetalleTransferencia";
import { fh } from "actions/fhApi";
import { formatoFecha, nombrePersona, useCarga } from "hooks/useFh";
import { usePermisos } from "hooks/useSesion";
import { Transferencia } from "types/fh";

const TransferenciasPage: React.FC = () => {
  const aviso = useAviso();
  const { puede, usuario, alcance } = usePermisos();
  const [estatus, setEstatus] = useState("");
  const [pagina, setPagina] = useState(1);
  const [nueva, setNueva] = useState(false);
  const [detalle, setDetalle] = useState<Transferencia | null>(null);
  const [cancelando, setCancelando] = useState<Transferencia | null>(null);

  const { datos, cargando, error, recargar } = useCarga<any>(
    () => fh.get("getTransferencias", { estatus, page: pagina }),
    [estatus, pagina],
    { data: [], total: 0 }
  );

  const abrir = async (t: Transferencia) => {
    try {
      setDetalle(await fh.get("getTransferenciaPorId", { id: t.id }));
    } catch (e) {
      aviso.error(e);
    }
  };

  return (
    <PaginaFH
      titulo="Transferencias"
      subtitulo="Cambios de área, dirección o proyecto principal. Se aplican al expediente en la fecha efectiva."
      cargando={cargando}
      error={error}
      acciones={
        puede("transferencias.solicitar") && (
          <Button
            variant="contained"
            sx={estiloBotonPrincipal}
            startIcon={<Icon>move_up</Icon>}
            onClick={() => setNueva(true)}
          >
            Solicitar transferencia
          </Button>
        )
      }
    >
      <Grid container spacing={2} mb={2}>
        <Grid item xs={12} md={3}>
          <TextField
            select
            fullWidth
            label="Estatus"
            value={estatus}
            onChange={(e) => {
              setEstatus(e.target.value);
              setPagina(1);
            }}
          >
            <MenuItem value="">Todos</MenuItem>
            {["PENDIENTE", "AUTORIZADA", "APLICADA", "RECHAZADA", "CANCELADA"].map((e) => (
              <MenuItem key={e} value={e}>
                {e.charAt(0) + e.slice(1).toLowerCase()}
              </MenuItem>
            ))}
          </TextField>
        </Grid>
      </Grid>
      <TablaFH<Transferencia>
        denso
        filas={datos.data}
        onFila={abrir}
        vacio={cargando ? "Cargando..." : "Sin transferencias."}
        columnas={[
          { campo: "id", titulo: "Folio" },
          {
            campo: "colaborador",
            titulo: "Colaborador",
            render: (t) => nombrePersona(t.colaborador),
          },
          {
            campo: "origen",
            titulo: "De",
            render: (t) =>
              [t.area_origen?.nombre, t.proyecto_origen?.nombre].filter(Boolean).join(" · "),
          },
          {
            campo: "destino",
            titulo: "A",
            render: (t) =>
              [t.area_destino?.nombre, t.proyecto_destino?.nombre].filter(Boolean).join(" · "),
          },
          {
            campo: "fecha_efectiva",
            titulo: "Efectiva",
            render: (t) => formatoFecha(t.fecha_efectiva),
          },
          { campo: "solicitante", titulo: "Solicitó", render: (t) => nombrePersona(t.solicitante) },
          { campo: "estatus", titulo: "Estatus", render: (t) => <Estatus valor={t.estatus} /> },
        ]}
        acciones={(t) => (
          <>
            <Tooltip title="Ver detalle">
              <IconButton size="small" onClick={() => abrir(t)}>
                <Icon>visibility</Icon>
              </IconButton>
            </Tooltip>
            {["PENDIENTE", "AUTORIZADA"].includes(t.estatus) &&
              (t.solicitado_por === usuario?.id ||
                alcance("transferencias.solicitar") === "TODO") && (
                <Tooltip title="Cancelar">
                  <IconButton size="small" onClick={() => setCancelando(t)}>
                    <Icon>cancel</Icon>
                  </IconButton>
                </Tooltip>
              )}
          </>
        )}
        paginacion={{ pagina, total: datos.total, porPagina: 50, onPagina: setPagina }}
      />

      <SolicitarTransferencia abierto={nueva} onCerrar={() => setNueva(false)} onHecho={recargar} />

      <Dialog open={!!detalle} onClose={() => setDetalle(null)} maxWidth="md" fullWidth>
        <DialogTitle>
          Transferencia #{detalle?.id} · {nombrePersona(detalle?.colaborador)}
        </DialogTitle>
        <DialogContent sx={{ pt: "20px !important" }}>
          {detalle && <DetalleTransferencia t={detalle} />}
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setDetalle(null)}>Cerrar</Button>
        </DialogActions>
      </Dialog>

      <Confirmar
        abierto={!!cancelando}
        titulo="Cancelar transferencia"
        mensaje={`Transferencia de ${nombrePersona(cancelando?.colaborador)}`}
        pedirMotivo="obligatorio"
        peligro
        textoConfirmar="Cancelar transferencia"
        onCerrar={() => setCancelando(null)}
        onConfirmar={async (motivo) => {
          await fh.put("cancelarTransferencia", { id: cancelando!.id, motivo });
          aviso.exito("Transferencia cancelada.");
          recargar();
        }}
      />
    </PaginaFH>
  );
};

export default TransferenciasPage;
