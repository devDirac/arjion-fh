import React, { useEffect, useMemo, useState } from "react";
import {
  Autocomplete,
  Box,
  CircularProgress,
  Grid,
  Icon,
  ListItemText,
  MenuItem,
  TextField,
  Typography,
} from "@mui/material";
import { fh } from "actions/fhApi";
import { useCatalogo } from "hooks/useFh";
import { Catalogo, Colaborador } from "types/fh";

interface BaseProps {
  etiqueta: string;
  valor: any;
  onCambio: (v: any) => void;
  error?: string;
  requerido?: boolean;
  deshabilitado?: boolean;
  ayuda?: string;
}

/** Select de un catálogo de la API (empresas, puestos, proyectos, ...). */
export const SelectCatalogo: React.FC<
  BaseProps & {
    catalogo: string;
    params?: Record<string, any>;
    etiquetaOpcion?: (c: Catalogo) => string;
  }
> = ({
  catalogo,
  params,
  etiquetaOpcion,
  etiqueta,
  valor,
  onCambio,
  error,
  requerido,
  deshabilitado,
  ayuda,
}) => {
  const { datos, cargando } = useCatalogo(catalogo, params);
  return (
    <TextField
      select
      fullWidth
      label={etiqueta}
      value={valor ?? ""}
      onChange={(e) => onCambio(e.target.value === "" ? null : Number(e.target.value))}
      error={!!error}
      helperText={error || ayuda}
      required={requerido}
      disabled={deshabilitado}
      InputProps={{
        endAdornment: cargando ? <CircularProgress size={16} sx={{ mr: 3 }} /> : undefined,
      }}
    >
      <MenuItem value="">
        <em>Sin seleccionar</em>
      </MenuItem>
      {datos.map((c) => (
        <MenuItem key={c.id} value={c.id}>
          {etiquetaOpcion
            ? etiquetaOpcion(c)
            : catalogo === "empresa-direccion" // vínculo empresa–dirección
            ? `${c.empresa.clave} · ${c.direccion.nombre}`
            : c.clave
            ? `${c.clave} · ${c.nombre}`
            : c.nombre}
        </MenuItem>
      ))}
    </TextField>
  );
};

/** Área mostrando a qué empresa y dirección pertenece. */
export const SelectArea: React.FC<BaseProps> = (props) => (
  <SelectCatalogo
    {...props}
    catalogo="areas"
    etiquetaOpcion={(a: any) =>
      `${a.empresa_direccion?.empresa?.clave ?? ""} · ${
        a.empresa_direccion?.direccion?.nombre ?? ""
      } · ${a.nombre}`
    }
  />
);

const persona = (p?: any) =>
  p ? [p.nombre, p.apellido_paterno, p.apellido_materno].filter(Boolean).join(" ") : "";

/**
 * Área en tres pasos: empresa → dirección → área. Cada lista muestra quién dirige o es responsable,
 * y abajo se resume la ubicación completa. Devuelve el id del área.
 */
export const SelectAreaCascada: React.FC<BaseProps> = ({
  etiqueta,
  valor,
  onCambio,
  error,
  requerido,
  deshabilitado,
  ayuda,
}) => {
  const { datos: areas, cargando } = useCatalogo("areas");
  const actual = areas.find((a: any) => a.id === valor) as any;
  const [empresa, setEmpresa] = useState<number | null>(null);
  const [direccion, setDireccion] = useState<number | null>(null);

  // Al editar un registro existente, se colocan empresa y dirección del área elegida
  useEffect(() => {
    if (actual) {
      setEmpresa(actual.empresa_direccion?.empresa?.id ?? null);
      setDireccion(actual.id_empresa_direccion ?? null);
    }
  }, [actual]);

  const empresas = useMemo(() => {
    const m = new Map<number, any>();
    areas.forEach(
      (a: any) =>
        a.empresa_direccion?.empresa &&
        m.set(a.empresa_direccion.empresa.id, a.empresa_direccion.empresa)
    );
    return Array.from(m.values()).sort((a, b) => a.nombre.localeCompare(b.nombre));
  }, [areas]);
  const direcciones = useMemo(() => {
    const m = new Map<number, any>();
    areas
      .filter((a: any) => a.empresa_direccion?.empresa?.id === empresa)
      .forEach((a: any) => m.set(a.id_empresa_direccion, a.empresa_direccion));
    return Array.from(m.values()).sort((a, b) =>
      a.direccion.nombre.localeCompare(b.direccion.nombre)
    );
  }, [areas, empresa]);
  const areasDe = areas
    .filter((a: any) => a.id_empresa_direccion === direccion)
    .sort((a: any, b: any) => a.nombre.localeCompare(b.nombre));
  const ed = direcciones.find((d) => d.id === direccion);

  const lista = (
    label: string,
    value: number | null,
    opciones: { id: number; titulo: string; detalle?: string }[],
    onChange: (v: number | null) => void,
    bloqueada: boolean,
    marcarError = false
  ) => (
    <TextField
      select
      fullWidth
      label={label}
      value={value ?? ""}
      required={requerido}
      disabled={deshabilitado || bloqueada}
      error={marcarError}
      onChange={(e) => onChange(e.target.value === "" ? null : Number(e.target.value))}
      SelectProps={{ renderValue: (v: any) => opciones.find((o) => o.id === v)?.titulo || "" }}
      InputProps={{
        endAdornment: cargando ? <CircularProgress size={16} sx={{ mr: 3 }} /> : undefined,
      }}
    >
      {opciones.length === 0 && (
        <MenuItem disabled value="">
          <em>{bloqueada ? "Elige el paso anterior" : "Sin opciones"}</em>
        </MenuItem>
      )}
      {opciones.map((o) => (
        <MenuItem key={o.id} value={o.id}>
          <ListItemText
            primary={o.titulo}
            secondary={o.detalle}
            primaryTypographyProps={{ fontSize: 14 }}
          />
        </MenuItem>
      ))}
    </TextField>
  );

  return (
    <Box>
      <Typography variant="caption" color="text.secondary" fontWeight={600} display="block" mb={1}>
        {etiqueta}
        {requerido ? " *" : ""}
      </Typography>
      <Grid container spacing={1.5}>
        <Grid item xs={12} md={4}>
          {lista(
            "Empresa",
            empresa,
            empresas.map((e) => ({ id: e.id, titulo: e.nombre, detalle: e.clave })),
            (v) => {
              setEmpresa(v);
              setDireccion(null);
              onCambio(null);
            },
            false
          )}
        </Grid>
        <Grid item xs={12} md={4}>
          {lista(
            "Dirección",
            direccion,
            direcciones.map((d) => ({
              id: d.id,
              titulo: d.direccion.nombre,
              detalle: d.director ? `Director: ${persona(d.director)}` : "Sin director asignado",
            })),
            (v) => {
              setDireccion(v);
              onCambio(null);
            },
            !empresa
          )}
        </Grid>
        <Grid item xs={12} md={4}>
          {lista(
            "Área",
            valor ?? null,
            areasDe.map((a: any) => ({
              id: a.id,
              titulo: a.nombre,
              detalle: [a.clave, a.responsable ? `Responsable: ${persona(a.responsable)}` : null]
                .filter(Boolean)
                .join(" · "),
            })),
            (v) => onCambio(v),
            !direccion,
            !!error
          )}
        </Grid>
      </Grid>
      {(error || ayuda || actual || ed) && (
        <Box display="flex" alignItems="center" gap={0.75} mt={0.75}>
          {!error && actual && (
            <Icon sx={{ fontSize: 16, color: "success.main" }}>check_circle</Icon>
          )}
          <Typography variant="caption" color={error ? "error" : "text.secondary"}>
            {error ||
              (actual
                ? `${actual.empresa_direccion?.empresa?.nombre} › ${actual.empresa_direccion?.direccion?.nombre} › ${actual.nombre}` +
                  (actual.empresa_direccion?.director
                    ? ` · Dirige: ${persona(actual.empresa_direccion.director)}`
                    : "")
                : ed
                ? `${ed.empresa?.nombre ?? ""} › ${ed.direccion.nombre}${
                    ed.director ? ` · Dirige: ${persona(ed.director)}` : ""
                  }`
                : ayuda)}
          </Typography>
        </Box>
      )}
    </Box>
  );
};

/** Búsqueda de colaborador por nombre, número de control o correo. Devuelve el id. */
export const SelectColaborador: React.FC<
  BaseProps & {
    etiquetaInicial?: string;
    excluir?: number[];
    onSeleccion?: (o: { id: number; nombre_completo: string } | null) => void;
    /** Solo personas sobre las que el usuario tiene alguno de estos permisos (coma). */
    permisos?: string;
  }
> = ({
  etiqueta,
  valor,
  onCambio,
  error,
  requerido,
  deshabilitado,
  ayuda,
  etiquetaInicial,
  excluir = [],
  onSeleccion,
  permisos,
}) => {
  const [texto, setTexto] = useState("");
  const [opciones, setOpciones] = useState<Colaborador[]>([]);
  const [cargando, setCargando] = useState(false);
  const [seleccion, setSeleccion] = useState<{ id: number; nombre_completo: string } | null>(
    valor ? { id: valor, nombre_completo: etiquetaInicial || `#${valor}` } : null
  );

  useEffect(() => {
    if (!valor) setSeleccion(null);
    else if (seleccion?.id !== valor)
      setSeleccion({ id: valor, nombre_completo: etiquetaInicial || `#${valor}` });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [valor, etiquetaInicial]);

  useEffect(() => {
    let vigente = true;
    const t = setTimeout(async () => {
      setCargando(true);
      try {
        const r = await fh.get<Colaborador[]>("buscarColaboradores", {
          search: texto,
          limit: 20,
          permisos,
        });
        if (vigente) setOpciones(r);
      } catch {
        if (vigente) setOpciones([]);
      } finally {
        if (vigente) setCargando(false);
      }
    }, 300);
    return () => {
      vigente = false;
      clearTimeout(t);
    };
  }, [texto, permisos]);

  const filtradas = useMemo(
    () => opciones.filter((o) => !excluir.includes(o.id)),
    [opciones, excluir]
  );

  return (
    <Autocomplete
      options={filtradas as any[]}
      value={seleccion}
      disabled={deshabilitado}
      loading={cargando}
      filterOptions={(x) => x}
      isOptionEqualToValue={(a: any, b: any) => a.id === b.id}
      getOptionLabel={(o: any) => o?.nombre_completo || ""}
      renderOption={(p, o: any) => (
        <li {...p} key={o.id}>
          {o.nombre_completo}
          {[o.puesto?.nombre, o.area].filter(Boolean).length
            ? ` · ${[o.puesto?.nombre, o.area].filter(Boolean).join(" · ")}`
            : ""}
        </li>
      )}
      onInputChange={(_, v, motivo) => motivo === "input" && setTexto(v)}
      onChange={(_, o: any) => {
        setSeleccion(o);
        onCambio(o ? o.id : null);
        onSeleccion?.(o);
      }}
      noOptionsText="Sin coincidencias"
      renderInput={(params) => (
        <TextField
          {...params}
          label={etiqueta}
          required={requerido}
          error={!!error}
          helperText={error || ayuda || "Escribe nombre, número de control o correo"}
        />
      )}
    />
  );
};
