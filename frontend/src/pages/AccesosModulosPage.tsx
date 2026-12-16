import React, { useEffect, useMemo, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Card,
  Checkbox,
  Chip,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControlLabel,
  Grid,
  Icon,
  IconButton,
  InputAdornment,
  LinearProgress,
  List,
  ListItemButton,
  MenuItem,
  Switch,
  Tab,
  Tabs,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import { alpha } from "@mui/material/styles";
import PaginaFH from "components/FH/PaginaFH";
import TablaFH from "components/FH/TablaFH";
import { Confirmar } from "components/FH/Formulario";
import { SelectColaborador } from "components/FH/Selectores";
import { useAviso } from "components/FH/Avisos";
import { fh, erroresCampos, mensajeError } from "actions/fhApi";
import { formatoFecha, useCarga } from "hooks/useFh";
import { EstadoModulo, ModuloSuite, TipoModulo } from "types/fh";
import { marca } from "tema/temaFH";

const ESTADOS: Record<EstadoModulo, { texto: string; color: "success" | "default" | "warning" }> = {
  ACTIVO: { texto: "Activo", color: "success" },
  PROXIMAMENTE: { texto: "Próximamente", color: "warning" },
  INACTIVO: { texto: "Oculto", color: "default" },
};

const TIPOS: Record<TipoModulo, string> = {
  INTERNO: "Dentro de la suite (ruta)",
  ARJION_ID: "Otra app de Arjion (entra con el id cifrado)",
  EXTERNO: "Sitio externo (se abre en otra pestaña)",
};

const IconoModulo: React.FC<{ m: Pick<ModuloSuite, "icono" | "color">; tamano?: number }> = ({
  m,
  tamano = 40,
}) => (
  <Box
    sx={{
      width: tamano,
      height: tamano,
      flexShrink: 0,
      borderRadius: "10px",
      display: "grid",
      placeItems: "center",
      color: m.color,
      background: alpha(m.color, 0.12),
    }}
  >
    <Icon sx={{ fontSize: tamano * 0.55 }}>{m.icono}</Icon>
  </Box>
);

const quienVe = (m: ModuloSuite) =>
  m.estado === "INACTIVO"
    ? "Nadie (oculto)"
    : m.estado === "PROXIMAMENTE"
    ? "Se ve, sin entrar"
    : m.acceso_general
    ? "Todos los usuarios"
    : `${m.asignados} persona${m.asignados === 1 ? "" : "s"}`;

/* ------------------------------ Configuración de un módulo ------------------------------ */

const DialogoModulo: React.FC<{
  modulo: ModuloSuite | null;
  onCerrar: () => void;
  onGuardado: (m: ModuloSuite) => void;
}> = ({ modulo, onCerrar, onGuardado }) => {
  const [d, setD] = useState<ModuloSuite | null>(modulo);
  const [errores, setErrores] = useState<Record<string, string>>({});
  const [error, setError] = useState("");
  const [guardando, setGuardando] = useState(false);
  useEffect(() => {
    setD(modulo);
    setErrores({});
    setError("");
  }, [modulo]);
  if (!d) return null;
  const esFh = d.clave === "fh";
  const set = (cambios: Partial<ModuloSuite>) => setD({ ...d, ...cambios });

  const guardar = async () => {
    setGuardando(true);
    setErrores({});
    setError("");
    try {
      const r = await fh.put<ModuloSuite>("editarModulo", d);
      onGuardado(r);
    } catch (e) {
      setErrores(erroresCampos(e));
      setError(mensajeError(e));
    } finally {
      setGuardando(false);
    }
  };

  return (
    <Dialog open={!!modulo} onClose={onCerrar} maxWidth="sm" fullWidth>
      <DialogTitle sx={{ display: "flex", alignItems: "center", gap: 1.5 }}>
        <IconoModulo m={d} tamano={36} />
        Configurar {modulo?.nombre}
      </DialogTitle>
      <DialogContent>
        {error && !Object.keys(errores).length && (
          <Alert severity="error" sx={{ mb: 2 }}>
            {error}
          </Alert>
        )}
        <Grid container spacing={2} pt={1}>
          <Grid item xs={12} sm={7}>
            <TextField
              fullWidth
              label="Nombre"
              value={d.nombre}
              onChange={(e) => set({ nombre: e.target.value })}
              error={!!errores.nombre}
              helperText={errores.nombre}
            />
          </Grid>
          <Grid item xs={12} sm={5}>
            <TextField
              select
              fullWidth
              label="Estado"
              value={d.estado}
              disabled={esFh}
              onChange={(e) => set({ estado: e.target.value as EstadoModulo })}
              helperText={esFh ? "Factor Humano siempre está activo" : undefined}
            >
              <MenuItem value="ACTIVO">Activo</MenuItem>
              <MenuItem value="PROXIMAMENTE">Próximamente (se ve, no entra)</MenuItem>
              <MenuItem value="INACTIVO">Oculto</MenuItem>
            </TextField>
          </Grid>
          <Grid item xs={12}>
            <TextField
              fullWidth
              label="Descripción"
              value={d.descripcion || ""}
              onChange={(e) => set({ descripcion: e.target.value })}
              error={!!errores.descripcion}
              helperText={errores.descripcion || "Texto de la tarjeta en el portal"}
            />
          </Grid>
          <Grid item xs={12}>
            <TextField
              select
              fullWidth
              label="Cómo se entra"
              value={d.tipo}
              disabled={esFh}
              onChange={(e) => set({ tipo: e.target.value as TipoModulo })}
            >
              {Object.entries(TIPOS).map(([k, v]) => (
                <MenuItem key={k} value={k}>
                  {v}
                </MenuItem>
              ))}
            </TextField>
          </Grid>
          <Grid item xs={12}>
            {d.tipo === "INTERNO" ? (
              <TextField
                fullWidth
                label="Ruta"
                value={d.ruta || ""}
                disabled={esFh}
                onChange={(e) => set({ ruta: e.target.value })}
                error={!!errores.ruta}
                helperText={errores.ruta || "Por ejemplo /sgi"}
              />
            ) : (
              <TextField
                fullWidth
                label="Dirección (URL)"
                value={d.url || ""}
                onChange={(e) => set({ url: e.target.value })}
                error={!!errores.url}
                helperText={
                  errores.url ||
                  (d.tipo === "ARJION_ID"
                    ? "Completa (https://…) o ruta de este sitio (/sandbox/app/sandbox). Se le agrega ?id=<id cifrado>"
                    : "Completa (https://…) o ruta de este sitio. Se abre en otra pestaña")
                }
                placeholder="https://… o /ruta"
              />
            )}
          </Grid>
          <Grid item xs={12} sm={5}>
            <TextField
              fullWidth
              label="Ícono"
              value={d.icono}
              onChange={(e) => set({ icono: e.target.value.trim() })}
              error={!!errores.icono}
              helperText={errores.icono || "Nombre de Material Icons"}
              InputProps={{
                startAdornment: (
                  <InputAdornment position="start">
                    <Icon sx={{ color: d.color }}>{d.icono}</Icon>
                  </InputAdornment>
                ),
              }}
            />
          </Grid>
          <Grid item xs={6} sm={4}>
            <TextField
              fullWidth
              label="Color"
              type="color"
              value={d.color}
              onChange={(e) => set({ color: e.target.value.toUpperCase() })}
              error={!!errores.color}
              helperText={errores.color}
            />
          </Grid>
          <Grid item xs={6} sm={3}>
            <TextField
              fullWidth
              label="Orden"
              type="number"
              value={d.orden}
              onChange={(e) => set({ orden: Number(e.target.value) })}
            />
          </Grid>
          <Grid item xs={12}>
            <FormControlLabel
              control={
                <Switch
                  checked={d.acceso_general}
                  onChange={(e) => set({ acceso_general: e.target.checked })}
                />
              }
              label="Acceso general: lo ven todos los usuarios"
            />
          </Grid>
        </Grid>
      </DialogContent>
      <DialogActions sx={{ px: 3, pb: 2 }}>
        <Button onClick={onCerrar}>Cancelar</Button>
        <Button variant="contained" onClick={guardar} disabled={guardando}>
          {guardando ? "Guardando..." : "Guardar"}
        </Button>
      </DialogActions>
    </Dialog>
  );
};

/* ------------------------------ Por módulo ------------------------------ */

interface PersonaModulo {
  id: number;
  nombre_completo: string;
  no_control?: string | null;
  estatus?: string;
  puesto?: string | null;
  area?: string | null;
  asignado_el?: string | null;
  asignado_por?: string | null;
}

const PorModulo: React.FC<{
  modulos: ModuloSuite[];
  cargando: boolean;
  onCambio: (m: ModuloSuite) => void;
  recargar: () => void;
}> = ({ modulos, cargando, onCambio, recargar }) => {
  const aviso = useAviso();
  const [idSel, setIdSel] = useState<number | null>(null);
  const [configurando, setConfigurando] = useState<ModuloSuite | null>(null);
  const [quitando, setQuitando] = useState<PersonaModulo | null>(null);
  const [buscar, setBuscar] = useState("");
  const [agregando, setAgregando] = useState(false);
  const sel = modulos.find((m) => m.id === idSel) || modulos[0];

  const personas = useCarga<PersonaModulo[]>(
    () => (sel ? fh.get("getColaboradoresModulo", { id_modulo: sel.id }) : Promise.resolve([])),
    [sel?.id],
    []
  );

  const filtradas = useMemo(() => {
    const t = buscar.trim().toLowerCase();
    return t
      ? personas.datos.filter((p) =>
          [p.nombre_completo, p.puesto, p.area, p.no_control]
            .filter(Boolean)
            .some((x) => String(x).toLowerCase().includes(t))
        )
      : personas.datos;
  }, [buscar, personas.datos]);

  const agregar = async (id: number | null) => {
    if (!id || !sel) return;
    setAgregando(true);
    try {
      await fh.post("asignarModulo", { id_modulo: sel.id, colaboradores: [id] });
      aviso.exito(`Acceso a ${sel.nombre} asignado.`);
      personas.recargar();
      recargar();
    } catch (e) {
      aviso.error(e);
    } finally {
      setAgregando(false);
    }
  };

  const cambiarGeneral = async (valor: boolean) => {
    if (!sel) return;
    try {
      onCambio(await fh.put<ModuloSuite>("editarModulo", { ...sel, acceso_general: valor }));
      aviso.exito(valor ? `${sel.nombre}: lo ven todos.` : `${sel.nombre}: solo los asignados.`);
    } catch (e) {
      aviso.error(e);
    }
  };

  if (!sel) return cargando ? <LinearProgress /> : null;

  return (
    <Grid container spacing={2.5}>
      <Grid item xs={12} md={4}>
        <List disablePadding sx={{ display: "grid", gap: 1 }}>
          {modulos.map((m) => (
            <ListItemButton
              key={m.id}
              selected={m.id === sel.id}
              onClick={() => {
                setIdSel(m.id);
                setBuscar("");
              }}
              sx={{
                borderRadius: "12px",
                border: `1px solid ${marca.borde}`,
                bgcolor: "#fff",
                gap: 1.5,
                py: 1.25,
                opacity: m.estado === "INACTIVO" ? 0.6 : 1,
                "&.Mui-selected": {
                  bgcolor: alpha(m.color, 0.06),
                  borderColor: alpha(m.color, 0.5),
                },
                "&.Mui-selected:hover": { bgcolor: alpha(m.color, 0.1) },
              }}
            >
              <IconoModulo m={m} />
              <Box minWidth={0} flex={1}>
                <Typography variant="subtitle1" noWrap>
                  {m.nombre}
                </Typography>
                <Typography variant="caption" color="text.secondary" noWrap component="div">
                  {quienVe(m)}
                </Typography>
              </Box>
              {m.estado !== "ACTIVO" && (
                <Chip
                  size="small"
                  label={ESTADOS[m.estado].texto}
                  color={ESTADOS[m.estado].color}
                  variant="outlined"
                />
              )}
            </ListItemButton>
          ))}
        </List>
      </Grid>

      <Grid item xs={12} md={8}>
        <Card sx={{ p: { xs: 2, md: 3 } }}>
          <Box display="flex" alignItems="center" gap={2} flexWrap="wrap">
            <IconoModulo m={sel} tamano={52} />
            <Box flex={1} minWidth={200}>
              <Box display="flex" alignItems="center" gap={1} flexWrap="wrap">
                <Typography variant="h4">{sel.nombre}</Typography>
                <Chip
                  size="small"
                  label={ESTADOS[sel.estado].texto}
                  color={ESTADOS[sel.estado].color}
                />
              </Box>
              <Typography variant="body2" color="text.secondary" noWrap>
                {sel.tipo === "INTERNO" ? sel.ruta : sel.url || "Sin dirección configurada"}
              </Typography>
            </Box>
            <Button
              variant="outlined"
              startIcon={<Icon>tune</Icon>}
              onClick={() => setConfigurando(sel)}
            >
              Configurar
            </Button>
          </Box>

          <Box
            mt={2.5}
            p={2}
            display="flex"
            alignItems="center"
            justifyContent="space-between"
            gap={2}
            sx={{ borderRadius: "12px", bgcolor: marca.fondo, border: `1px solid ${marca.borde}` }}
          >
            <Box>
              <Typography variant="subtitle2">Acceso general</Typography>
              <Typography variant="body2" color="text.secondary">
                {sel.acceso_general
                  ? "Todos los usuarios ven este módulo. Las personas asignadas se conservan por si lo quitas."
                  : "Solo lo ven las personas asignadas abajo."}
              </Typography>
            </Box>
            <Switch
              checked={sel.acceso_general}
              onChange={(e) => cambiarGeneral(e.target.checked)}
              inputProps={{ "aria-label": "Acceso general" }}
            />
          </Box>
          {sel.estado === "PROXIMAMENTE" && (
            <Alert severity="info" sx={{ mt: 2 }}>
              Está como <b>próximamente</b>: todos ven la tarjeta, pero nadie entra. Puedes asignar
              personas desde ya; en cuanto lo actives, lo verán solo ellas (o todos, con acceso
              general).
            </Alert>
          )}

          <Box mt={3} display="flex" gap={2} flexWrap="wrap" alignItems="flex-start">
            <Box flex="1 1 320px">
              <SelectColaborador
                etiqueta="Dar acceso a…"
                valor={null}
                onCambio={agregar}
                deshabilitado={agregando}
                excluir={personas.datos.map((p) => p.id)}
              />
            </Box>
            <TextField
              sx={{ flex: "1 1 220px" }}
              label="Buscar en la lista"
              value={buscar}
              onChange={(e) => setBuscar(e.target.value)}
              InputProps={{
                startAdornment: (
                  <InputAdornment position="start">
                    <Icon fontSize="small">search</Icon>
                  </InputAdornment>
                ),
              }}
            />
          </Box>

          <Box mt={2}>
            {personas.cargando && <LinearProgress sx={{ mb: 1 }} />}
            <TablaFH<PersonaModulo>
              denso
              filas={filtradas}
              vacio={
                sel.acceso_general
                  ? "Sin asignaciones particulares (todos lo ven por el acceso general)."
                  : "Nadie tiene este módulo asignado todavía."
              }
              columnas={[
                {
                  campo: "nombre_completo",
                  titulo: "Colaborador",
                  render: (p) => (
                    <Box>
                      <Typography variant="body2" fontWeight={600}>
                        {p.nombre_completo}
                      </Typography>
                      {p.estatus && p.estatus !== "ACTIVO" && (
                        <Typography variant="caption" color="error">
                          {p.estatus === "BAJA" ? "Dado de baja" : p.estatus}
                        </Typography>
                      )}
                    </Box>
                  ),
                },
                { campo: "puesto", titulo: "Puesto" },
                { campo: "area", titulo: "Área" },
                {
                  campo: "asignado_el",
                  titulo: "Asignado",
                  render: (p) => (
                    <Box sx={{ whiteSpace: "nowrap" }}>
                      <Typography variant="body2">{formatoFecha(p.asignado_el)}</Typography>
                      {p.asignado_por && (
                        <Typography variant="caption" color="text.secondary">
                          por {p.asignado_por}
                        </Typography>
                      )}
                    </Box>
                  ),
                },
              ]}
              acciones={(p) => (
                <Tooltip title="Quitar acceso">
                  <IconButton size="small" onClick={() => setQuitando(p)}>
                    <Icon fontSize="small">person_remove</Icon>
                  </IconButton>
                </Tooltip>
              )}
            />
          </Box>
        </Card>
      </Grid>

      <DialogoModulo
        modulo={configurando}
        onCerrar={() => setConfigurando(null)}
        onGuardado={(m) => {
          setConfigurando(null);
          onCambio(m);
          aviso.exito("Módulo guardado.");
        }}
      />
      <Confirmar
        abierto={!!quitando}
        titulo="Quitar acceso"
        mensaje={
          <>
            ¿Quitarle a <b>{quitando?.nombre_completo}</b> el acceso a <b>{sel.nombre}</b>?
            {sel.acceso_general && " Lo seguirá viendo mientras el módulo tenga acceso general."}
          </>
        }
        textoConfirmar="Quitar"
        peligro
        onCerrar={() => setQuitando(null)}
        onConfirmar={async () => {
          await fh.post("quitarModulo", { id_modulo: sel.id, colaboradores: [quitando!.id] });
          aviso.exito("Acceso quitado.");
          personas.recargar();
          recargar();
        }}
      />
    </Grid>
  );
};

/* ------------------------------ Por colaborador ------------------------------ */

interface ModuloDeColaborador {
  id: number;
  clave: string;
  nombre: string;
  icono: string;
  color: string;
  estado: EstadoModulo;
  acceso_general: boolean;
  asignado: boolean;
  tiene_acceso: boolean;
}

const PorColaborador: React.FC<{ recargar: () => void }> = ({ recargar }) => {
  const aviso = useAviso();
  const [id, setId] = useState<number | null>(null);
  const [marcados, setMarcados] = useState<number[]>([]);
  const [guardando, setGuardando] = useState(false);
  const lista = useCarga<ModuloDeColaborador[]>(
    () => (id ? fh.get("getModulosColaborador", { id_colaborador: id }) : Promise.resolve([])),
    [id],
    []
  );
  useEffect(() => {
    setMarcados(lista.datos.filter((m) => m.asignado).map((m) => m.id));
  }, [lista.datos]);
  const cambios =
    [...marcados].sort().join(",") !==
    lista.datos
      .filter((m) => m.asignado)
      .map((m) => m.id)
      .sort()
      .join(",");

  const guardar = async () => {
    setGuardando(true);
    try {
      await fh.put("guardarModulosColaborador", { id_colaborador: id, modulos: marcados });
      aviso.exito("Accesos guardados.");
      lista.recargar();
      recargar();
    } catch (e) {
      aviso.error(e);
    } finally {
      setGuardando(false);
    }
  };

  return (
    <Card sx={{ p: { xs: 2, md: 3 }, maxWidth: 880 }}>
      <SelectColaborador etiqueta="Colaborador" valor={id} onCambio={setId} />
      {!id && (
        <Typography variant="body2" color="text.secondary" mt={2}>
          Elige a una persona para ver y cambiar los módulos que tiene.
        </Typography>
      )}
      {lista.cargando && !!id && <LinearProgress sx={{ mt: 2 }} />}
      {!!id && !lista.cargando && (
        <>
          <Box mt={2.5} display="grid" gap={1}>
            {lista.datos.map((m) => {
              const marcado = marcados.includes(m.id);
              const entra = m.estado === "ACTIVO" && (m.acceso_general || marcado);
              return (
                <Box
                  key={m.id}
                  display="flex"
                  alignItems="center"
                  gap={1.5}
                  px={1.5}
                  py={1}
                  sx={{ border: `1px solid ${marca.borde}`, borderRadius: "12px" }}
                >
                  <Checkbox
                    checked={marcado}
                    onChange={(e) =>
                      setMarcados((a) =>
                        e.target.checked ? [...a, m.id] : a.filter((x) => x !== m.id)
                      )
                    }
                    inputProps={{ "aria-label": `Asignar ${m.nombre}` }}
                  />
                  <IconoModulo m={m} tamano={36} />
                  <Box flex={1} minWidth={0}>
                    <Typography variant="subtitle2">{m.nombre}</Typography>
                    <Typography variant="caption" color="text.secondary">
                      {m.estado === "INACTIVO"
                        ? "Oculto para todos"
                        : m.estado === "PROXIMAMENTE"
                        ? "Próximamente"
                        : m.acceso_general
                        ? "Acceso general: lo ven todos"
                        : "Solo asignados"}
                    </Typography>
                  </Box>
                  <Chip
                    size="small"
                    variant={entra ? "filled" : "outlined"}
                    color={entra ? "success" : "default"}
                    label={entra ? "Entra" : "No entra"}
                  />
                </Box>
              );
            })}
          </Box>
          <Box mt={2.5} display="flex" justifyContent="flex-end" gap={1}>
            <Button
              disabled={!cambios || guardando}
              onClick={() => setMarcados(lista.datos.filter((m) => m.asignado).map((m) => m.id))}
            >
              Deshacer
            </Button>
            <Button variant="contained" disabled={!cambios || guardando} onClick={guardar}>
              {guardando ? "Guardando..." : "Guardar accesos"}
            </Button>
          </Box>
        </>
      )}
    </Card>
  );
};

/* ------------------------------ Página ------------------------------ */

/**
 * Accesos a los módulos de la suite (portal después del login): configuración de cada módulo
 * y quién lo ve, por módulo o por persona.
 */
const AccesosModulosPage: React.FC = () => {
  const [pestana, setPestana] = useState(0);
  const { datos, setDatos, cargando, error, recargar } = useCarga<ModuloSuite[]>(
    () => fh.get("getModulos"),
    [],
    []
  );
  const reemplazar = (m: ModuloSuite) =>
    setDatos((a) => a.map((x) => (x.id === m.id ? m : x)).sort((x, y) => x.orden - y.orden));

  return (
    <PaginaFH
      titulo="Accesos a módulos"
      subtitulo="Qué módulos de la suite ve cada persona en el portal. Los de acceso general los ven todos; los demás, solo quien esté asignado."
      error={error}
      sinTarjeta
    >
      <Tabs value={pestana} onChange={(_, v) => setPestana(v)} sx={{ mb: 2.5 }}>
        <Tab icon={<Icon fontSize="small">apps</Icon>} iconPosition="start" label="Por módulo" />
        <Tab
          icon={<Icon fontSize="small">person</Icon>}
          iconPosition="start"
          label="Por colaborador"
        />
      </Tabs>
      {pestana === 0 ? (
        <PorModulo modulos={datos} cargando={cargando} onCambio={reemplazar} recargar={recargar} />
      ) : (
        <PorColaborador recargar={recargar} />
      )}
    </PaginaFH>
  );
};

export default AccesosModulosPage;
