import React, { useState } from "react";
import { useNavigate } from "react-router-dom";
import { Button, Grid, Icon, MenuItem, TextField } from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import { SelectCatalogo } from "components/FH/Selectores";
import { RegistrarIncidencia, TablaIncidencias } from "components/FH/expediente/Pestanas";
import { fh } from "actions/fhApi";
import { useCarga } from "hooks/useFh";
import { usePermisos } from "hooks/useSesion";

const hoy = new Date();
const iso = (d: Date) => d.toISOString().slice(0, 10);

/** Quién está de vacaciones, Home Office o incapacidad en un periodo. */
const IncidenciasPage: React.FC = () => {
  const navigate = useNavigate();
  const { puede } = usePermisos();
  const [filtros, setFiltros] = useState<Record<string, any>>({
    desde: iso(new Date(hoy.getFullYear(), hoy.getMonth(), 1)),
    hasta: iso(new Date(hoy.getFullYear(), hoy.getMonth() + 1, 0)),
    id_tipo_incidencia: null,
    estatus: "",
  });
  const [pagina, setPagina] = useState(1);
  const [registrando, setRegistrando] = useState(false);
  const { datos, cargando, error, recargar } = useCarga<any>(
    () => fh.get("getIncidencias", { ...filtros, page: pagina }),
    [JSON.stringify(filtros), pagina],
    { data: [], total: 0 }
  );
  const filtrar = (k: string, v: any) => {
    setFiltros((f) => ({ ...f, [k]: v }));
    setPagina(1);
  };

  return (
    <PaginaFH
      titulo="Incidencias"
      subtitulo="Home Office, vacaciones e incapacidades del periodo. Vacaciones y Home Office los registra el jefe; las incapacidades, el director del área. Las autoriza el director del área."
      cargando={cargando}
      error={error}
      acciones={
        puede("incidencias.registrar", "incidencias.equipo") && (
          <Button
            variant="contained"
            sx={estiloBotonPrincipal}
            startIcon={<Icon>add</Icon>}
            onClick={() => setRegistrando(true)}
          >
            Registrar
          </Button>
        )
      }
    >
      <Grid container spacing={2} mb={2}>
        <Grid item xs={6} md={3}>
          <TextField
            type="date"
            fullWidth
            label="Desde"
            InputLabelProps={{ shrink: true }}
            value={filtros.desde}
            onChange={(e) => filtrar("desde", e.target.value)}
          />
        </Grid>
        <Grid item xs={6} md={3}>
          <TextField
            type="date"
            fullWidth
            label="Hasta"
            InputLabelProps={{ shrink: true }}
            value={filtros.hasta}
            onChange={(e) => filtrar("hasta", e.target.value)}
          />
        </Grid>
        <Grid item xs={6} md={3}>
          <TextField
            select
            fullWidth
            label="Estatus"
            value={filtros.estatus}
            onChange={(e) => filtrar("estatus", e.target.value)}
          >
            <MenuItem value="">Por autorizar y autorizadas</MenuItem>
            <MenuItem value="POR_AUTORIZAR">Por autorizar</MenuItem>
            <MenuItem value="AUTORIZADA">Autorizadas</MenuItem>
            <MenuItem value="RECHAZADA">Rechazadas</MenuItem>
            <MenuItem value="CANCELADA">Canceladas</MenuItem>
          </TextField>
        </Grid>
        <Grid item xs={6} md={3}>
          <SelectCatalogo
            catalogo="tipos-incidencia"
            etiqueta="Tipo"
            valor={filtros.id_tipo_incidencia}
            onCambio={(v) => filtrar("id_tipo_incidencia", v)}
          />
        </Grid>
      </Grid>
      <TablaIncidencias
        conColaborador
        filas={datos.data}
        onCambio={recargar}
        onFila={(i: any) => navigate(`/fh/colaboradores/${i.id_colaborador}?tab=incidencias`)}
        vacio={cargando ? "Cargando..." : "Sin incidencias en el periodo."}
      />
      {datos.total > 100 && <Pie pagina={pagina} total={datos.total} onPagina={setPagina} />}
      <RegistrarIncidencia
        abierto={registrando}
        onCerrar={() => setRegistrando(false)}
        onHecho={recargar}
      />
    </PaginaFH>
  );
};

/** Paginación simple (100 por página). */
const Pie: React.FC<{ pagina: number; total: number; onPagina: (p: number) => void }> = ({
  pagina,
  total,
  onPagina,
}) => (
  <Grid container justifyContent="flex-end" gap={1} mt={1}>
    <Button size="small" disabled={pagina <= 1} onClick={() => onPagina(pagina - 1)}>
      Anterior
    </Button>
    <Button size="small" disabled={pagina * 100 >= total} onClick={() => onPagina(pagina + 1)}>
      Siguiente
    </Button>
  </Grid>
);

export default IncidenciasPage;
