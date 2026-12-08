import React, { useEffect, useMemo, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Grid,
  Icon,
  IconButton,
  List,
  ListItemButton,
  ListItemText,
  MenuItem,
  Tab,
  Tabs,
  TextField,
  Typography,
} from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import { ModalFormulario } from "components/FH/Formulario";
import { SelectColaborador } from "components/FH/Selectores";
import { useAviso } from "components/FH/Avisos";
import { fh } from "actions/fhApi";
import { nombrePersona, useCarga } from "hooks/useFh";

const ALCANCES = [
  { valor: "", etiqueta: "Sin acceso" },
  { valor: "PROPIO", etiqueta: "Solo lo propio" },
  { valor: "EQUIPO", etiqueta: "Su equipo" },
  { valor: "AREA", etiqueta: "Su área" },
  { valor: "DIRECCION", etiqueta: "Su dirección" },
  { valor: "EMPRESA", etiqueta: "Su empresa" },
  { valor: "TODO", etiqueta: "Todo" },
];

const TIPOS_AUTORIZADOR = [
  { valor: "JEFE_INMEDIATO", etiqueta: "Jefe inmediato del colaborador" },
  { valor: "DIRECTOR_ORIGEN", etiqueta: "Director de la dirección de origen" },
  { valor: "DIRECTOR_DESTINO", etiqueta: "Director de la dirección que recibe" },
  { valor: "DIRECTOR_GENERAL", etiqueta: "Director General de la empresa (rol Director General)" },
  { valor: "ROL", etiqueta: "Cualquiera que tenga un rol" },
  { valor: "COLABORADOR", etiqueta: "Una persona específica" },
];

/* ------------------------------------------------------------ Roles y matriz de permisos */

const Roles: React.FC = () => {
  const aviso = useAviso();
  const { datos: roles, recargar } = useCarga<any[]>(() => fh.get("getRoles"), [], []);
  const { datos: permisos } = useCarga<any[]>(() => fh.get("getPermisos"), [], []);
  const [idRol, setIdRol] = useState<number | null>(null);
  const [matriz, setMatriz] = useState<Record<number, string>>({});
  const [nuevo, setNuevo] = useState(false);
  const [guardando, setGuardando] = useState(false);
  const rol = roles.find((r) => r.id === idRol);

  useEffect(() => {
    if (!idRol && roles.length) setIdRol(roles[0].id);
  }, [roles, idRol]);
  useEffect(() => {
    setMatriz(Object.fromEntries((rol?.permisos || []).map((p: any) => [p.id, p.pivot.alcance])));
  }, [rol]);

  const porModulo = useMemo(
    () =>
      permisos.reduce(
        (m: Record<string, any[]>, p) => ({ ...m, [p.modulo]: [...(m[p.modulo] || []), p] }),
        {}
      ),
    [permisos]
  );

  const guardar = async () => {
    setGuardando(true);
    try {
      await fh.put("editarRol", {
        id: rol.id,
        clave: rol.clave,
        nombre: rol.nombre,
        descripcion: rol.descripcion,
        permisos: Object.entries(matriz)
          .filter(([, a]) => a)
          .map(([id, alcance]) => ({ id_permiso: Number(id), alcance })),
      });
      aviso.exito("Permisos del rol guardados.");
      recargar();
    } catch (e) {
      aviso.error(e);
    } finally {
      setGuardando(false);
    }
  };

  return (
    <Grid container spacing={2}>
      <Grid item xs={12} md={3}>
        <List dense sx={{ border: "1px solid #e0e0e0", borderRadius: 2 }}>
          {roles.map((r) => (
            <ListItemButton key={r.id} selected={r.id === idRol} onClick={() => setIdRol(r.id)}>
              <ListItemText
                primary={r.nombre}
                secondary={`${r.colaboradores_count} colaborador(es)`}
              />
            </ListItemButton>
          ))}
        </List>
        <Button
          size="small"
          startIcon={<Icon>add</Icon>}
          sx={{ mt: 1 }}
          onClick={() => setNuevo(true)}
        >
          Nuevo rol
        </Button>
      </Grid>
      <Grid item xs={12} md={9}>
        {rol && (
          <>
            <Box display="flex" justifyContent="space-between" alignItems="center" mb={1}>
              <Box>
                <Typography variant="h6">{rol.nombre}</Typography>
                <Typography variant="body2" color="text.secondary">
                  {rol.descripcion}
                </Typography>
              </Box>
              <Button
                variant="contained"
                sx={estiloBotonPrincipal}
                onClick={guardar}
                disabled={guardando}
              >
                Guardar permisos
              </Button>
            </Box>
            <Alert severity="info" sx={{ mb: 2 }}>
              El alcance limita sobre quién aplica el permiso: lo propio, su equipo (subordinados),
              su área, su dirección, su empresa o todo. Los roles se asignan desde el expediente de
              cada colaborador.
            </Alert>
            {(Object.entries(porModulo) as [string, any[]][]).map(([modulo, lista]) => (
              <Box key={modulo} mb={2}>
                <Typography variant="subtitle2" color="text.secondary" mb={0.5}>
                  {modulo}
                </Typography>
                {lista.map((p: any) => (
                  <Grid
                    container
                    key={p.id}
                    alignItems="center"
                    py={0.5}
                    borderBottom="1px solid #f0f0f0"
                  >
                    <Grid item xs={12} sm={8}>
                      <Typography variant="body2">{p.nombre}</Typography>
                      <Typography variant="caption" color="text.secondary">
                        {p.clave}
                      </Typography>
                    </Grid>
                    <Grid item xs={12} sm={4}>
                      <TextField
                        select
                        fullWidth
                        size="small"
                        value={matriz[p.id] || ""}
                        onChange={(e) => setMatriz((m) => ({ ...m, [p.id]: e.target.value }))}
                      >
                        {ALCANCES.map((a) => (
                          <MenuItem key={a.valor} value={a.valor}>
                            {a.etiqueta}
                          </MenuItem>
                        ))}
                      </TextField>
                    </Grid>
                  </Grid>
                ))}
              </Box>
            ))}
          </>
        )}
      </Grid>
      <ModalFormulario
        abierto={nuevo}
        titulo="Nuevo rol"
        ancho="sm"
        campos={[
          { nombre: "clave", etiqueta: "Clave", requerido: true, ancho: 4, mayusculas: true },
          { nombre: "nombre", etiqueta: "Nombre", requerido: true, ancho: 8 },
          { nombre: "descripcion", etiqueta: "Descripción", ancho: 12 },
        ]}
        onCerrar={() => setNuevo(false)}
        onGuardar={async (v) => {
          const r: any = await fh.post("createRol", { ...v, permisos: [] });
          aviso.exito("Rol creado. Ahora define sus permisos.");
          await recargar();
          setIdRol(r.id);
        }}
      />
    </Grid>
  );
};

/* ------------------------------------------------------------ Flujos de autorización */

const Flujos: React.FC = () => {
  const aviso = useAviso();
  const [tramite, setTramite] = useState("TRANSFERENCIA");
  const { datos: flujos, recargar } = useCarga<Record<string, any[]>>(
    () => fh.get("getFlujosAutorizacion"),
    [],
    {}
  );
  const { datos: roles } = useCarga<any[]>(() => fh.get("getRoles"), [], []);
  const [pasos, setPasos] = useState<any[]>([]);

  useEffect(() => {
    setPasos(
      (flujos[tramite] || []).map((p: any) => ({
        ...p,
        etiquetaColaborador: nombrePersona(p.colaborador),
      }))
    );
  }, [flujos, tramite]);

  const cambiar = (i: number, campo: string, valor: any) =>
    setPasos((ps) => ps.map((p, j) => (j === i ? { ...p, [campo]: valor } : p)));
  const mover = (i: number, d: number) =>
    setPasos((ps) => {
      const n = [...ps];
      [n[i], n[i + d]] = [n[i + d], n[i]];
      return n;
    });

  const guardar = async () => {
    try {
      await fh.put("guardarFlujoAutorizacion", {
        tipo_tramite: tramite,
        pasos: pasos.map((p) => ({
          tipo_autorizador: p.tipo_autorizador,
          id_rol: p.id_rol || null,
          id_colaborador: p.id_colaborador || null,
        })),
      });
      aviso.exito("Flujo guardado. Aplica a las solicitudes nuevas.");
      recargar();
    } catch (e) {
      aviso.error(e);
    }
  };

  return (
    <Box>
      <Box display="flex" gap={2} alignItems="center" mb={2}>
        <TextField
          select
          label="Trámite"
          value={tramite}
          onChange={(e) => setTramite(e.target.value)}
          sx={{ width: 240 }}
        >
          <MenuItem value="TRANSFERENCIA">Transferencias</MenuItem>
          <MenuItem value="REQUISICION">Requisición de personal</MenuItem>
          <MenuItem value="INCIDENCIA">Incidencias (Home Office, vacaciones, incapacidad)</MenuItem>
          <MenuItem value="SUELDO">Cambios de sueldo</MenuItem>
        </TextField>
        <Box flexGrow={1} />
        <Button
          size="small"
          startIcon={<Icon>add</Icon>}
          onClick={() => setPasos((p) => [...p, { tipo_autorizador: "JEFE_INMEDIATO" }])}
        >
          Agregar paso
        </Button>
        <Button variant="contained" sx={estiloBotonPrincipal} onClick={guardar}>
          Guardar flujo
        </Button>
      </Box>
      <Alert severity="info" sx={{ mb: 2 }}>
        Los pasos se piden en orden. Si quien solicita es también el autorizador de un paso, ese
        paso se autoriza solo. Sin pasos, el trámite queda autorizado al solicitarse.
      </Alert>
      {pasos.length === 0 && (
        <Typography variant="body2" color="text.secondary">
          Sin pasos de autorización.
        </Typography>
      )}
      {pasos.map((p, i) => (
        <Grid
          container
          spacing={2}
          key={i}
          alignItems="flex-end"
          py={1}
          borderBottom="1px solid #f0f0f0"
        >
          <Grid item xs={1}>
            <Typography variant="h6">{i + 1}</Typography>
          </Grid>
          <Grid item xs={11} md={5}>
            <TextField
              select
              fullWidth
              label="Autoriza"
              value={p.tipo_autorizador}
              onChange={(e) => cambiar(i, "tipo_autorizador", e.target.value)}
            >
              {TIPOS_AUTORIZADOR.map((t) => (
                <MenuItem key={t.valor} value={t.valor}>
                  {t.etiqueta}
                </MenuItem>
              ))}
            </TextField>
          </Grid>
          <Grid item xs={12} md={4}>
            {p.tipo_autorizador === "ROL" && (
              <TextField
                select
                fullWidth
                label="Rol"
                value={p.id_rol || ""}
                onChange={(e) => cambiar(i, "id_rol", Number(e.target.value))}
              >
                {roles.map((r) => (
                  <MenuItem key={r.id} value={r.id}>
                    {r.nombre}
                  </MenuItem>
                ))}
              </TextField>
            )}
            {p.tipo_autorizador === "COLABORADOR" && (
              <SelectColaborador
                etiqueta="Persona"
                valor={p.id_colaborador}
                etiquetaInicial={p.etiquetaColaborador}
                onCambio={(v) => cambiar(i, "id_colaborador", v)}
              />
            )}
          </Grid>
          <Grid item xs={12} md={2} textAlign="right">
            <IconButton size="small" disabled={i === 0} onClick={() => mover(i, -1)}>
              <Icon>arrow_upward</Icon>
            </IconButton>
            <IconButton size="small" disabled={i === pasos.length - 1} onClick={() => mover(i, 1)}>
              <Icon>arrow_downward</Icon>
            </IconButton>
            <IconButton size="small" onClick={() => setPasos((ps) => ps.filter((_, j) => j !== i))}>
              <Icon>delete</Icon>
            </IconButton>
          </Grid>
        </Grid>
      ))}
    </Box>
  );
};

const SeguridadPage: React.FC = () => {
  const [pestana, setPestana] = useState("roles");
  return (
    <PaginaFH
      titulo="Roles, permisos y flujos"
      subtitulo="Sustituye el campo “Nivel” de Arjion: qué puede hacer cada quien y quién autoriza cada trámite."
    >
      <Tabs value={pestana} onChange={(_, v) => setPestana(v)} sx={{ mb: 2 }}>
        <Tab value="roles" label="Roles y permisos" />
        <Tab value="flujos" label="Flujos de autorización" />
      </Tabs>
      {pestana === "roles" ? <Roles /> : <Flujos />}
    </PaginaFH>
  );
};

export default SeguridadPage;
