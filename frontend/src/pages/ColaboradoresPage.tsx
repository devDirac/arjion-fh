import React, { useEffect, useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import {
  Alert,
  Box,
  Button,
  Grid,
  Icon,
  IconButton,
  InputAdornment,
  MenuItem,
  TextField,
  Tooltip,
} from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import TablaFH from "components/FH/TablaFH";
import { Estatus } from "components/FH/Formulario";
import { SelectArea, SelectCatalogo } from "components/FH/Selectores";
import { FotoColaborador } from "components/FH/FotoColaborador";
import ImportarColaboradores from "components/FH/ImportarColaboradores";
import { useAviso } from "components/FH/Avisos";
import { fh } from "actions/fhApi";
import { formatoFecha, nombrePersona, useCarga } from "hooks/useFh";
import { usePermisos } from "hooks/useSesion";
import { Colaborador, Paginado } from "types/fh";

const filtrosIniciales = {
  search: "",
  estatus: "ACTIVO",
  id_empresa: null,
  id_direccion: null,
  id_area: null,
  id_puesto: null,
  id_proyecto: null,
};

/** Padrón de colaboradores (sustituye "Empleados DIRAC / Dielem / ... / Todos / Bajas" de Arjion). */
const ColaboradoresPage: React.FC = () => {
  const navigate = useNavigate();
  const { puede } = usePermisos();
  const aviso = useAviso();
  const [importando, setImportando] = useState(false);
  const [exportando, setExportando] = useState(false);
  const [params] = useSearchParams();
  const [filtros, setFiltros] = useState<Record<string, any>>({
    ...filtrosIniciales,
    estatus: params.get("estatus") || filtrosIniciales.estatus,
  });
  const [texto, setTexto] = useState("");
  const [pagina, setPagina] = useState(1);
  const [porPagina, setPorPagina] = useState(50);

  const { datos, cargando, error, recargar } = useCarga<Paginado<Colaborador>>(
    () => fh.get("getColaboradores", { ...filtros, page: pagina, per_page: porPagina }),
    [JSON.stringify(filtros), pagina, porPagina],
    { current_page: 1, data: [], last_page: 1, per_page: 50, total: 0 }
  );

  // Los borradores no salen entre los activos: se avisa cuántos hay para no perderlos de vista
  const verBorradores = puede("colaboradores.crear", "colaboradores.editar");
  const { datos: borradores } = useCarga<number>(
    () =>
      verBorradores
        ? fh.get("getColaboradores", { estatus: "BORRADOR", per_page: 1 }).then((r: any) => r.total)
        : Promise.resolve(0),
    [verBorradores],
    0
  );

  const filtrar = (campo: string, valor: any) => {
    setFiltros((f) => ({ ...f, [campo]: valor }));
    setPagina(1);
  };

  // Busca mientras se escribe (medio segundo después de la última tecla)
  useEffect(() => {
    if (texto.trim() === (filtros.search || "")) return;
    const t = setTimeout(() => filtrar("search", texto.trim()), 500);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [texto]);

  return (
    <PaginaFH
      titulo="Colaboradores"
      subtitulo={`${datos.total} ${
        filtros.estatus === "BAJA"
          ? "dados de baja"
          : filtros.estatus === "BORRADOR"
          ? "en borrador"
          : "activos"
      }`}
      cargando={cargando}
      error={error}
      acciones={
        <>
          {puede("colaboradores.exportar") && (
            <Tooltip describeChild title="Descarga el padrón con los filtros actuales">
              <Button
                variant="outlined"
                startIcon={<Icon>{exportando ? "hourglass_top" : "download"}</Icon>}
                disabled={exportando}
                onClick={async () => {
                  setExportando(true);
                  try {
                    await fh.descargar("exportarColaboradores", filtrosApi(filtros));
                  } catch (e) {
                    aviso.error(e);
                  } finally {
                    setExportando(false);
                  }
                }}
              >
                Exportar a Excel
              </Button>
            </Tooltip>
          )}
          {puede("colaboradores.crear") && (
            <Button
              variant="outlined"
              startIcon={<Icon>upload_file</Icon>}
              onClick={() => setImportando(true)}
            >
              Importar de Excel
            </Button>
          )}
          {puede("colaboradores.crear") && (
            <Button
              variant="contained"
              sx={estiloBotonPrincipal}
              startIcon={<Icon>person_add</Icon>}
              onClick={() => navigate("/fh/colaboradores/nuevo")}
            >
              Registrar colaborador
            </Button>
          )}
        </>
      }
    >
      {filtros.estatus !== "BORRADOR" && borradores > 0 && (
        <Alert
          severity="warning"
          icon={<Icon>edit_note</Icon>}
          sx={{ mb: 2, alignItems: "center" }}
          action={
            <Button color="inherit" size="small" onClick={() => filtrar("estatus", "BORRADOR")}>
              Ver borradores
            </Button>
          }
        >
          Hay <b>{borradores}</b> {borradores === 1 ? "registro" : "registros"} en borrador sin
          activar.
        </Alert>
      )}
      <Grid container spacing={2} mb={2}>
        <Grid item xs={12} md={4}>
          <TextField
            fullWidth
            label="Buscar"
            placeholder="Nombre, no. de control, correo o usuario"
            value={texto}
            onChange={(e) => setTexto(e.target.value)}
            onKeyDown={(e) => e.key === "Enter" && filtrar("search", texto)}
            InputProps={{
              endAdornment: (
                <InputAdornment position="end">
                  <IconButton size="small" onClick={() => filtrar("search", texto)}>
                    <Icon>search</Icon>
                  </IconButton>
                </InputAdornment>
              ),
            }}
          />
        </Grid>
        <Grid item xs={6} md={2}>
          <TextField
            select
            fullWidth
            label="Estatus"
            value={filtros.estatus}
            onChange={(e) => filtrar("estatus", e.target.value)}
          >
            <MenuItem value="ACTIVO">Activos</MenuItem>
            <MenuItem value="BORRADOR">Borradores</MenuItem>
            <MenuItem value="BAJA">Bajas</MenuItem>
          </TextField>
        </Grid>
        <Grid item xs={6} md={3}>
          <SelectCatalogo
            catalogo="empresas"
            etiqueta="Empresa"
            valor={filtros.id_empresa}
            onCambio={(v) => filtrar("id_empresa", v)}
          />
        </Grid>
        <Grid item xs={12} md={3}>
          <SelectCatalogo
            catalogo="direcciones"
            etiqueta="Dirección"
            valor={filtros.id_direccion}
            onCambio={(v) => filtrar("id_direccion", v)}
          />
        </Grid>
        <Grid item xs={12} md={4}>
          <SelectArea
            etiqueta="Área"
            valor={filtros.id_area}
            onCambio={(v) => filtrar("id_area", v)}
          />
        </Grid>
        <Grid item xs={6} md={3}>
          <SelectCatalogo
            catalogo="puestos"
            etiqueta="Puesto"
            valor={filtros.id_puesto}
            onCambio={(v) => filtrar("id_puesto", v)}
          />
        </Grid>
        <Grid item xs={6} md={3}>
          <SelectCatalogo
            catalogo="proyectos"
            etiqueta="Proyecto"
            valor={filtros.id_proyecto}
            onCambio={(v) => filtrar("id_proyecto", v)}
          />
        </Grid>
        <Grid item xs={12} md={2} display="flex" alignItems="flex-end">
          <Button
            size="small"
            onClick={() => {
              setFiltros(filtrosIniciales);
              setTexto("");
              setPagina(1);
            }}
          >
            Limpiar filtros
          </Button>
        </Grid>
      </Grid>

      <TablaFH<Colaborador>
        denso
        filas={datos.data}
        onFila={(c) => navigate(`/fh/colaboradores/${c.id}`)}
        vacio={cargando ? "Cargando..." : "No hay colaboradores con esos filtros."}
        columnas={[
          { campo: "no_control", titulo: "No. control" },
          {
            campo: "nombre_completo",
            titulo: "Nombre",
            render: (c) => (
              <Box display="flex" alignItems="center" gap={1.5}>
                <FotoColaborador
                  id={c.id}
                  nombre={c.nombre_completo}
                  tieneFoto={c.tiene_foto}
                  tamano={32}
                />
                <b>{c.nombre_completo}</b>
              </Box>
            ),
          },
          { campo: "puesto.nombre", titulo: "Puesto" },
          {
            campo: "area.nombre",
            titulo: "Área",
            render: (c) => (
              <Box>
                {c.area?.nombre || "—"}
                <Box component="span" display="block" fontSize={12} color="text.secondary">
                  {c.area?.empresa_direccion?.direccion?.nombre}
                </Box>
              </Box>
            ),
          },
          {
            campo: "empresa.nombre",
            titulo: "Empresa",
            render: (c) => c.empresa?.nombre || c.empresa?.clave || "—",
          },
          {
            campo: "proyectos",
            titulo: "Proyectos",
            render: (c) =>
              (c.asignaciones_vigentes || [])
                .map((a) => `${a.proyecto?.nombre} ${a.porcentaje}%`)
                .join(", ") || "—",
          },
          {
            campo: "jefe_inmediato",
            titulo: "Jefe inmediato",
            render: (c) => nombrePersona(c.jefe_inmediato),
          },
          {
            campo: "fecha_ingreso",
            titulo: "Ingreso",
            render: (c) => formatoFecha(c.fecha_ingreso),
          },
          { campo: "estatus", titulo: "Estatus", render: (c) => <Estatus valor={c.estatus} /> },
        ]}
        acciones={(c) => (
          <Tooltip title="Abrir expediente">
            <IconButton size="small" onClick={() => navigate(`/fh/colaboradores/${c.id}`)}>
              <Icon>folder_open</Icon>
            </IconButton>
          </Tooltip>
        )}
        paginacion={{
          pagina,
          total: datos.total,
          porPagina,
          onPagina: setPagina,
          onPorPagina: (n) => {
            setPorPagina(n);
            setPagina(1);
          },
        }}
      />
      <ImportarColaboradores
        abierto={importando}
        onCerrar={() => setImportando(false)}
        onHecho={recargar}
      />
    </PaginaFH>
  );
};

const filtrosApi = (f: Record<string, any>) =>
  Object.fromEntries(Object.entries(f).filter(([, v]) => v !== null && v !== ""));

export default ColaboradoresPage;
