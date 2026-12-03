import React, { useMemo, useState } from "react";
import {
  Box,
  Button,
  Chip,
  Grid,
  Icon,
  IconButton,
  List,
  ListItemButton,
  ListItemText,
  MenuItem,
  TextField,
  Tooltip,
} from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import TablaFH, { ColumnaFH } from "components/FH/TablaFH";
import { CampoFH, ModalFormulario } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import { fh } from "actions/fhApi";
import { formatoFecha, invalidarCatalogo, nombrePersona, useCarga } from "hooks/useFh";

interface DefCatalogo {
  titulo: string;
  ayuda?: string;
  columnas: ColumnaFH<any>[];
  campos: CampoFH[];
}

const clave: CampoFH = {
  nombre: "clave",
  etiqueta: "Clave",
  requerido: true,
  ancho: 4,
  mayusculas: true,
};
const nombre: CampoFH = { nombre: "nombre", etiqueta: "Nombre", requerido: true, ancho: 8 };
const descripcion: CampoFH = { nombre: "descripcion", etiqueta: "Descripción", ancho: 12 };
const colClave: ColumnaFH<any> = { campo: "clave", titulo: "Clave", ancho: 100 };
const colNombre: ColumnaFH<any> = { campo: "nombre", titulo: "Nombre" };
const si = (v: any) => (v ? "Sí" : "No");

/** Mismo registro de catálogos que la API (CatalogoRegistry); agregar uno = agregar una entrada aquí y allá. */
const CATALOGOS: Record<string, DefCatalogo> = {
  empresas: {
    titulo: "Empresas",
    columnas: [
      colClave,
      colNombre,
      { campo: "razon_social", titulo: "Razón social" },
      { campo: "rfc", titulo: "RFC" },
    ],
    campos: [
      clave,
      nombre,
      { nombre: "razon_social", etiqueta: "Razón social", ancho: 8 },
      { nombre: "rfc", etiqueta: "RFC", ancho: 4, mayusculas: true },
    ],
  },
  direcciones: {
    titulo: "Direcciones",
    ayuda: "Catálogo único. Se vinculan con cada empresa en “Direcciones por empresa”.",
    columnas: [
      colClave,
      colNombre,
      {
        campo: "empresas",
        titulo: "Empresas",
        render: (d) =>
          (d.empresas || []).map((e: any) => (
            <Chip key={e.id} size="small" label={e.clave} sx={{ mr: 0.5 }} />
          )),
      },
    ],
    campos: [clave, nombre, descripcion],
  },
  "empresa-direccion": {
    titulo: "Direcciones por empresa",
    ayuda:
      "Vincula una dirección con una empresa y asigna a su director. Las áreas cuelgan de este vínculo.",
    columnas: [
      { campo: "empresa.nombre", titulo: "Empresa" },
      { campo: "direccion.nombre", titulo: "Dirección" },
      { campo: "director", titulo: "Director", render: (r) => nombrePersona(r.director) },
    ],
    campos: [
      {
        nombre: "id_empresa",
        etiqueta: "Empresa",
        tipo: "catalogo",
        catalogo: "empresas",
        requerido: true,
        ancho: 6,
      },
      {
        nombre: "id_direccion",
        etiqueta: "Dirección",
        tipo: "catalogo",
        catalogo: "direcciones",
        requerido: true,
        ancho: 6,
      },
      { nombre: "id_director", etiqueta: "Director", tipo: "colaborador", ancho: 12 },
    ],
  },
  areas: {
    titulo: "Áreas",
    columnas: [
      colClave,
      colNombre,
      {
        campo: "empresa_direccion",
        titulo: "Empresa · Dirección",
        render: (a) =>
          `${a.empresa_direccion?.empresa?.clave} · ${a.empresa_direccion?.direccion?.nombre}`,
      },
      { campo: "responsable", titulo: "Responsable", render: (a) => nombrePersona(a.responsable) },
    ],
    campos: [
      {
        nombre: "id_empresa_direccion",
        etiqueta: "Empresa · Dirección",
        tipo: "catalogo",
        catalogo: "empresa-direccion",
        requerido: true,
        ancho: 12,
      },
      clave,
      nombre,
      descripcion,
      {
        nombre: "id_responsable",
        etiqueta: "Responsable del área",
        tipo: "colaborador",
        ancho: 12,
      },
    ],
  },
  puestos: {
    titulo: "Puestos",
    columnas: [
      colClave,
      colNombre,
      { campo: "nombre_ingles", titulo: "En inglés" },
      { campo: "nivel_jerarquico.nombre", titulo: "Nivel" },
      { campo: "requiere_titulo", titulo: "Requiere título", render: (p) => si(p.requiere_titulo) },
    ],
    campos: [
      clave,
      nombre,
      { nombre: "nombre_ingles", etiqueta: "Nombre en inglés", ancho: 6 },
      {
        nombre: "id_nivel_jerarquico",
        etiqueta: "Nivel jerárquico",
        tipo: "catalogo",
        catalogo: "niveles-jerarquicos",
        ancho: 6,
      },
      { nombre: "descripcion", etiqueta: "Descripción / funciones", tipo: "area_texto", ancho: 12 },
      { nombre: "requiere_titulo", etiqueta: "Requiere título", tipo: "booleano", ancho: 6 },
      { nombre: "evaluacion", etiqueta: "Se evalúa", tipo: "booleano", ancho: 6 },
    ],
  },
  "niveles-jerarquicos": {
    titulo: "Niveles jerárquicos",
    ayuda: "Orden 1 = el más alto. Se usa en organigrama y reportes, no en permisos.",
    columnas: [{ campo: "orden", titulo: "Orden", ancho: 80 }, colNombre],
    campos: [
      { nombre: "orden", etiqueta: "Orden", tipo: "numero", requerido: true, ancho: 4 },
      nombre,
    ],
  },
  proyectos: {
    titulo: "Proyectos",
    columnas: [
      colClave,
      colNombre,
      { campo: "empresa.clave", titulo: "Empresa" },
      { campo: "direccion.nombre", titulo: "Dirección responsable" },
      { campo: "fecha_inicio", titulo: "Inicio", render: (p) => formatoFecha(p.fecha_inicio) },
      { campo: "fecha_fin", titulo: "Fin", render: (p) => formatoFecha(p.fecha_fin) },
    ],
    campos: [
      clave,
      nombre,
      {
        nombre: "id_empresa",
        etiqueta: "Empresa",
        tipo: "catalogo",
        catalogo: "empresas",
        ancho: 6,
      },
      {
        nombre: "id_direccion",
        etiqueta: "Dirección responsable",
        tipo: "catalogo",
        catalogo: "direcciones",
        ancho: 6,
        ayuda: "Su director autoriza las transferencias a este proyecto",
      },
      { nombre: "fecha_inicio", etiqueta: "Inicio", tipo: "fecha", ancho: 6 },
      { nombre: "fecha_fin", etiqueta: "Fin", tipo: "fecha", ancho: 6 },
    ],
  },
  ubicaciones: {
    titulo: "Ubicaciones físicas",
    columnas: [colClave, colNombre, { campo: "domicilio", titulo: "Domicilio" }],
    campos: [clave, nombre, { nombre: "domicilio", etiqueta: "Domicilio", ancho: 12 }],
  },
  transportes: { titulo: "Transportes", columnas: [colClave, colNombre], campos: [clave, nombre] },
  escolaridades: {
    titulo: "Escolaridades",
    columnas: [colClave, colNombre, { campo: "valor", titulo: "Orden" }],
    campos: [
      clave,
      nombre,
      { nombre: "valor", etiqueta: "Orden (mayor = más grado)", tipo: "numero", ancho: 4 },
    ],
  },
  certificaciones: {
    titulo: "Certificaciones",
    columnas: [colClave, colNombre, { campo: "descripcion", titulo: "Descripción" }],
    campos: [clave, nombre, descripcion],
  },
  "tipos-documento": {
    titulo: "Tipos de documento",
    ayuda: "Los obligatorios cuentan para el avance del expediente.",
    columnas: [
      colClave,
      colNombre,
      { campo: "obligatorio", titulo: "Obligatorio", render: (t) => si(t.obligatorio) },
      { campo: "maneja_vencimiento", titulo: "Vence", render: (t) => si(t.maneja_vencimiento) },
    ],
    campos: [
      clave,
      nombre,
      descripcion,
      { nombre: "obligatorio", etiqueta: "Obligatorio", tipo: "booleano", ancho: 6 },
      {
        nombre: "maneja_vencimiento",
        etiqueta: "Tiene fecha de vencimiento",
        tipo: "booleano",
        ancho: 6,
      },
    ],
  },
  vacunas: {
    titulo: "Vacunas",
    columnas: [colClave, colNombre, { campo: "dosis", titulo: "Dosis" }],
    campos: [
      clave,
      nombre,
      { nombre: "dosis", etiqueta: "Número de dosis", tipo: "numero", requerido: true, ancho: 4 },
    ],
  },
  "tipos-incidencia": {
    titulo: "Tipos de incidencia",
    columnas: [
      colClave,
      colNombre,
      { campo: "requiere_folio", titulo: "Requiere folio", render: (t) => si(t.requiere_folio) },
    ],
    campos: [
      clave,
      nombre,
      {
        nombre: "descuenta_vacaciones",
        etiqueta: "Descuenta vacaciones",
        tipo: "booleano",
        ancho: 6,
      },
      { nombre: "requiere_folio", etiqueta: "Requiere folio", tipo: "booleano", ancho: 6 },
    ],
  },
  "motivos-baja": {
    titulo: "Motivos de baja",
    columnas: [colClave, colNombre],
    campos: [clave, nombre],
  },
};

const CatalogosPage: React.FC = () => {
  const aviso = useAviso();
  const [actual, setActual] = useState("empresas");
  const [buscar, setBuscar] = useState("");
  const [estatus, setEstatus] = useState("1");
  const [editando, setEditando] = useState<any | null>(null);
  const def = CATALOGOS[actual];

  const { datos, cargando, error, recargar } = useCarga<any[]>(
    () => fh.get(`getCatalogo/${actual}`, { search: buscar, estatus }),
    [actual, buscar, estatus],
    []
  );

  // En edición, el selector de colaborador muestra el nombre actual (id_director -> director)
  const campos = useMemo(
    () =>
      def.campos.map((c) =>
        c.tipo === "colaborador" && editando
          ? { ...c, etiquetaInicial: nombrePersona(editando[c.nombre.replace(/^id_/, "")]) }
          : c
      ),
    [def, editando]
  );

  const guardar = async (v: Record<string, any>) => {
    const datos = Object.fromEntries(
      def.campos.map((c) => [c.nombre, v[c.nombre] ?? (c.tipo === "booleano" ? false : null)])
    );
    if (editando?.id) await fh.put(`editarCatalogo/${actual}`, { ...datos, id: editando.id });
    else await fh.post(`createCatalogo/${actual}`, datos);
    invalidarCatalogo(actual);
    aviso.exito("Guardado.");
    recargar();
  };

  const cambiarEstatus = async (fila: any) => {
    try {
      await fh.put(`${fila.estatus ? "desactivar" : "activar"}Catalogo/${actual}`, { id: fila.id });
      invalidarCatalogo(actual);
      aviso.exito(fila.estatus ? "Desactivado." : "Activado.");
      recargar();
    } catch (e) {
      aviso.error(e);
    }
  };

  return (
    <PaginaFH
      titulo="Catálogos"
      subtitulo={def.ayuda}
      cargando={cargando}
      error={error}
      acciones={
        <Button
          variant="contained"
          sx={estiloBotonPrincipal}
          startIcon={<Icon>add</Icon>}
          onClick={() => setEditando({})}
        >
          Agregar
        </Button>
      }
    >
      <Grid container spacing={2}>
        <Grid item xs={12} md={3}>
          <List dense sx={{ border: "1px solid #e0e0e0", borderRadius: 2 }}>
            {Object.entries(CATALOGOS).map(([k, d]) => (
              <ListItemButton
                key={k}
                selected={k === actual}
                onClick={() => {
                  setActual(k);
                  setBuscar("");
                }}
              >
                <ListItemText primary={d.titulo} />
              </ListItemButton>
            ))}
          </List>
        </Grid>
        <Grid item xs={12} md={9}>
          <Box display="flex" gap={2} mb={2}>
            <TextField
              label={`Buscar en ${def.titulo.toLowerCase()}`}
              value={buscar}
              onChange={(e) => setBuscar(e.target.value)}
              sx={{ flexGrow: 1 }}
            />
            <TextField
              select
              label="Estatus"
              value={estatus}
              onChange={(e) => setEstatus(e.target.value)}
              sx={{ width: 160 }}
            >
              <MenuItem value="1">Activos</MenuItem>
              <MenuItem value="0">Inactivos</MenuItem>
              <MenuItem value="">Todos</MenuItem>
            </TextField>
          </Box>
          <TablaFH
            denso
            filas={datos}
            columnas={def.columnas}
            vacio={cargando ? "Cargando..." : "Sin registros."}
            acciones={(f: any) => (
              <>
                <Tooltip title="Editar">
                  <IconButton size="small" onClick={() => setEditando(f)}>
                    <Icon>edit</Icon>
                  </IconButton>
                </Tooltip>
                <Tooltip title={f.estatus ? "Desactivar" : "Activar"}>
                  <IconButton size="small" onClick={() => cambiarEstatus(f)}>
                    <Icon color={f.estatus ? "inherit" : "success"}>
                      {f.estatus ? "toggle_on" : "toggle_off"}
                    </Icon>
                  </IconButton>
                </Tooltip>
              </>
            )}
          />
        </Grid>
      </Grid>
      <ModalFormulario
        abierto={!!editando}
        titulo={`${editando?.id ? "Editar" : "Agregar"} · ${def.titulo}`}
        campos={campos}
        iniciales={editando || {}}
        onCerrar={() => setEditando(null)}
        onGuardar={guardar}
      />
    </PaginaFH>
  );
};

export default CatalogosPage;
