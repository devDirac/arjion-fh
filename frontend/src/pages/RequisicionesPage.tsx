import React, { useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import {
  Button,
  Chip,
  FormControlLabel,
  Grid,
  Icon,
  MenuItem,
  Switch,
  TextField,
} from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import TablaFH from "components/FH/TablaFH";
import { Estatus } from "components/FH/Formulario";
import { fh } from "actions/fhApi";
import { formatoFecha, formatoMoneda, nombrePersona, useCarga } from "hooks/useFh";
import { usePermisos } from "hooks/useSesion";

export const ESTATUS_REQUISICION: Record<string, string> = {
  POR_AUTORIZAR: "Por autorizar",
  AUTORIZADA: "En reclutamiento",
  CUBIERTA: "Cubierta",
  RECHAZADA: "Rechazada",
  CANCELADA: "Cancelada",
};

/** Requisiciones de personal (sustituye Reclutamiento y selección de personal / SC-FO-DAF-02). */
const RequisicionesPage: React.FC = () => {
  const navigate = useNavigate();
  const { puede } = usePermisos();
  const [params] = useSearchParams();
  const [estatus, setEstatus] = useState("");
  const [porAlta, setPorAlta] = useState(params.get("por_alta") === "1");
  const [buscar, setBuscar] = useState("");
  const [pagina, setPagina] = useState(1);
  const { datos, cargando, error } = useCarga<any>(
    () =>
      fh.get("getRequisiciones", {
        estatus,
        search: buscar,
        page: pagina,
        por_alta: porAlta ? 1 : undefined,
      }),
    [estatus, buscar, pagina, porAlta],
    { data: [], total: 0 }
  );

  return (
    <PaginaFH
      titulo="Requisiciones de personal"
      subtitulo="La solicita el director del área; la autorizan el director y la Dirección General; Factor Humano recluta y da de alta."
      cargando={cargando}
      error={error}
      acciones={
        puede("requisiciones.solicitar") && (
          <Button
            variant="contained"
            sx={estiloBotonPrincipal}
            startIcon={<Icon>person_search</Icon>}
            onClick={() => navigate("/fh/requisiciones/nueva")}
          >
            Nueva requisición
          </Button>
        )
      }
    >
      <Grid container spacing={2} mb={2}>
        <Grid item xs={12} md={4}>
          <TextField
            fullWidth
            label="Buscar folio o puesto"
            value={buscar}
            onChange={(e) => {
              setBuscar(e.target.value);
              setPagina(1);
            }}
          />
        </Grid>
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
            <MenuItem value="">Todas</MenuItem>
            {Object.entries(ESTATUS_REQUISICION).map(([k, v]) => (
              <MenuItem key={k} value={k}>
                {v}
              </MenuItem>
            ))}
          </TextField>
        </Grid>
        <Grid item xs={12} md={4} display="flex" alignItems="center">
          <FormControlLabel
            control={
              <Switch
                checked={porAlta}
                onChange={(e) => {
                  setPorAlta(e.target.checked);
                  setPagina(1);
                }}
              />
            }
            label="Con candidato seleccionado por dar de alta"
          />
        </Grid>
      </Grid>
      <TablaFH
        denso
        filas={datos.data}
        onFila={(r: any) => navigate(`/fh/requisiciones/${r.id}`)}
        vacio={cargando ? "Cargando..." : "Sin requisiciones."}
        columnas={[
          { campo: "folio", titulo: "Folio" },
          { campo: "puesto.nombre", titulo: "Puesto" },
          {
            campo: "area",
            titulo: "Área",
            render: (r: any) => `${r.area?.nombre} · ${r.empresa?.clave}`,
          },
          {
            campo: "plazas",
            titulo: "Plazas",
            alinear: "center",
            render: (r: any) => `${r.contratados_count}/${r.plazas}`,
          },
          {
            campo: "sueldo",
            titulo: "Sueldo hasta",
            alinear: "right",
            render: (r: any) => formatoMoneda(r.sueldo_autorizado ?? r.sueldo_pretendido),
          },
          {
            campo: "candidatos_count",
            titulo: "Candidatos",
            alinear: "center",
            render: (r: any) =>
              r.estatus === "AUTORIZADA" && r.por_alta_count > 0 ? (
                <Chip
                  size="small"
                  color="success"
                  icon={<Icon>how_to_reg</Icon>}
                  label={`${r.por_alta_count} por dar de alta`}
                />
              ) : (
                r.candidatos_count
              ),
          },
          {
            campo: "solicitante",
            titulo: "Solicitó",
            render: (r: any) => nombrePersona(r.solicitante),
          },
          { campo: "created_at", titulo: "Fecha", render: (r: any) => formatoFecha(r.created_at) },
          {
            campo: "estatus",
            titulo: "Estatus",
            render: (r: any) =>
              r.estatus === "AUTORIZADA" ? (
                <Estatus valor="EN_RECLUTAMIENTO" />
              ) : (
                <Estatus valor={r.estatus} />
              ),
          },
        ]}
        paginacion={{ pagina, total: datos.total, porPagina: 50, onPagina: setPagina }}
      />
    </PaginaFH>
  );
};

export default RequisicionesPage;
