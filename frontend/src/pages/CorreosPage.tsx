import React, { useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Chip,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControlLabel,
  Grid,
  Icon,
  MenuItem,
  Switch,
  Tab,
  Tabs,
  TextField,
  Typography,
} from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import TablaFH from "components/FH/TablaFH";
import EditorCorreo from "components/FH/EditorCorreo";
import { Confirmar, Estatus } from "components/FH/Formulario";
import { SelectArea, SelectCatalogo, SelectColaborador } from "components/FH/Selectores";
import { useAviso } from "components/FH/Avisos";
import { fh } from "actions/fhApi";
import { formatoFecha, nombrePersona, useCarga } from "hooks/useFh";

const VACIO = {
  id_empresa: null,
  id_direccion: null,
  id_area: null,
  id_proyecto: null,
  id_puesto: null,
  genero: "",
};

/** Envío masivo de correos (sustituye "Enviar correos" de GFH). */
const CorreosPage: React.FC = () => {
  const [pestana, setPestana] = useState("nuevo");
  return (
    <PaginaFH
      titulo="Envío de correos"
      subtitulo="Comunicados a colaboradores activos, por filtros o eligiendo personas. Usa {nombre} para personalizar."
    >
      <Tabs value={pestana} onChange={(_, v) => setPestana(v)} sx={{ mb: 2 }}>
        <Tab
          value="nuevo"
          label="Nuevo envío"
          icon={<Icon fontSize="small">edit</Icon>}
          iconPosition="start"
        />
        <Tab
          value="historial"
          label="Historial"
          icon={<Icon fontSize="small">history</Icon>}
          iconPosition="start"
        />
      </Tabs>
      {pestana === "nuevo" ? (
        <NuevoEnvio onEnviado={() => setPestana("historial")} />
      ) : (
        <Historial />
      )}
    </PaginaFH>
  );
};

const NuevoEnvio: React.FC<{ onEnviado: () => void }> = ({ onEnviado }) => {
  const aviso = useAviso();
  const [porPersona, setPorPersona] = useState(false);
  const [filtros, setFiltros] = useState<Record<string, any>>(VACIO);
  const [personas, setPersonas] = useState<{ id: number; nombre: string }[]>([]);
  const [asunto, setAsunto] = useState("");
  const [cuerpo, setCuerpo] = useState("");
  const [adjuntos, setAdjuntos] = useState<File[]>([]);
  const [vista, setVista] = useState<any>(null);
  const [confirmando, setConfirmando] = useState(false);
  const [verLista, setVerLista] = useState(false);
  const [previa, setPrevia] = useState<string | null>(null);

  const criterio = porPersona ? { ids: personas.map((p) => p.id) } : filtros;
  const clave = JSON.stringify(criterio);
  useEffect(() => {
    if (porPersona && personas.length === 0) {
      setVista({ total: 0, sin_correo: 0, destinatarios: [], variables: vista?.variables });
      return;
    }
    let vigente = true;
    const t = setTimeout(() => {
      fh.get("getDestinatariosCorreo", { filtros: limpiar(criterio) })
        .then((r) => vigente && setVista(r))
        .catch((e) => aviso.error(e));
    }, 300);
    return () => {
      vigente = false;
      clearTimeout(t);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [clave, porPersona]);

  const filtrar = (k: string, v: any) => setFiltros((f) => ({ ...f, [k]: v }));
  const listo = asunto.trim() && cuerpo.replace(/<[^>]*>/g, "").trim() && (vista?.total || 0) > 0;

  return (
    <Box>
      <FormControlLabel
        control={<Switch checked={porPersona} onChange={(e) => setPorPersona(e.target.checked)} />}
        label="Elegir personas una por una"
      />
      {porPersona ? (
        <Box mb={2}>
          <AgregarPersona
            onAgregar={(p) => setPersonas((l) => (l.some((x) => x.id === p.id) ? l : [...l, p]))}
            excluir={personas.map((p) => p.id)}
          />
          <Box display="flex" flexWrap="wrap" gap={1} mt={1}>
            {personas.map((p) => (
              <Chip
                key={p.id}
                label={p.nombre}
                onDelete={() => setPersonas((l) => l.filter((x) => x.id !== p.id))}
              />
            ))}
          </Box>
        </Box>
      ) : (
        <Grid container spacing={2} mb={2}>
          <Grid item xs={12} md={4}>
            <SelectCatalogo
              catalogo="empresas"
              etiqueta="Empresa"
              valor={filtros.id_empresa}
              onCambio={(v) => filtrar("id_empresa", v)}
            />
          </Grid>
          <Grid item xs={12} md={4}>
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
          <Grid item xs={12} md={4}>
            <SelectCatalogo
              catalogo="proyectos"
              etiqueta="Proyecto"
              valor={filtros.id_proyecto}
              onCambio={(v) => filtrar("id_proyecto", v)}
            />
          </Grid>
          <Grid item xs={12} md={4}>
            <SelectCatalogo
              catalogo="puestos"
              etiqueta="Puesto"
              valor={filtros.id_puesto}
              onCambio={(v) => filtrar("id_puesto", v)}
            />
          </Grid>
          <Grid item xs={12} md={4}>
            <TextField
              select
              fullWidth
              label="Género"
              value={filtros.genero}
              onChange={(e) => filtrar("genero", e.target.value)}
            >
              <MenuItem value="">Todos</MenuItem>
              <MenuItem value="F">Femenino</MenuItem>
              <MenuItem value="M">Masculino</MenuItem>
              <MenuItem value="X">No binario</MenuItem>
            </TextField>
          </Grid>
        </Grid>
      )}

      {vista && (
        <Alert
          severity={vista.total ? "info" : "warning"}
          sx={{ mb: 2 }}
          action={
            vista.total > 0 && (
              <Button size="small" onClick={() => setVerLista(true)}>
                Ver lista
              </Button>
            )
          }
        >
          {vista.total ? (
            <>
              Se enviará a <b>{vista.total}</b> colaborador{vista.total === 1 ? "" : "es"} activo
              {vista.total === 1 ? "" : "s"}
              {vista.sin_correo > 0 &&
                ` (${vista.sin_correo} sin correo registrado: no les llegará)`}
              .
            </>
          ) : (
            "No hay destinatarios con estos criterios."
          )}
        </Alert>
      )}

      <TextField
        fullWidth
        label="Asunto"
        value={asunto}
        onChange={(e) => setAsunto(e.target.value)}
        sx={{ mb: 2 }}
      />
      <EditorCorreo
        valor={cuerpo}
        onCambio={setCuerpo}
        variables={vista?.variables || ["{nombre}", "{nombre_completo}", "{puesto}", "{area}"]}
      />

      <Box display="flex" alignItems="center" gap={2} mt={2} flexWrap="wrap">
        <Button variant="outlined" component="label" startIcon={<Icon>attach_file</Icon>}>
          Adjuntar archivos
          <input
            hidden
            multiple
            type="file"
            accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.pptx"
            onChange={(e) =>
              setAdjuntos((a) => [...a, ...Array.from(e.target.files || [])].slice(0, 5))
            }
          />
        </Button>
        {adjuntos.map((a, i) => (
          <Chip
            key={i}
            label={`${a.name} (${Math.ceil(a.size / 1024)} KB)`}
            onDelete={() => setAdjuntos((l) => l.filter((_, j) => j !== i))}
          />
        ))}
        <Box flexGrow={1} />
        <Button
          variant="outlined"
          startIcon={<Icon>visibility</Icon>}
          disabled={!cuerpo.replace(/<[^>]*>/g, "").trim()}
          onClick={async () => {
            try {
              const r = await fh.post("vistaPreviaCorreo", { asunto, cuerpo });
              setPrevia(r.html);
            } catch (e) {
              aviso.error(e);
            }
          }}
        >
          Vista previa
        </Button>
        <Button
          variant="contained"
          sx={estiloBotonPrincipal}
          startIcon={<Icon>send</Icon>}
          disabled={!listo}
          onClick={() => setConfirmando(true)}
        >
          Enviar
        </Button>
      </Box>
      <Typography variant="caption" color="text.secondary" display="block" mt={1}>
        Máximo 5 adjuntos y 10 MB en total. El envío sigue en segundo plano; su avance queda en el
        historial.
      </Typography>

      <Confirmar
        abierto={confirmando}
        titulo="Enviar correo"
        mensaje={`«${asunto}» se enviará a ${
          vista?.total || 0
        } colaborador(es). No se puede deshacer.`}
        textoConfirmar="Enviar"
        onCerrar={() => setConfirmando(false)}
        onConfirmar={async () => {
          await fh.upload("enviarCorreoMasivo", {
            asunto,
            cuerpo,
            filtros: limpiar(criterio),
            adjuntos,
          });
          aviso.exito("Envío en curso. Revisa el avance en el historial.");
          setAsunto("");
          setCuerpo("");
          setAdjuntos([]);
          onEnviado();
        }}
      />

      <Dialog open={previa !== null} onClose={() => setPrevia(null)} maxWidth="md" fullWidth>
        <DialogTitle>
          Vista previa
          <Typography variant="body2" color="text.secondary">
            Así le llegará a cada destinatario; las variables se ven con tus datos.
          </Typography>
        </DialogTitle>
        <DialogContent sx={{ p: 0 }}>
          <Box
            component="iframe"
            title="Vista previa del correo"
            srcDoc={previa || ""}
            sandbox=""
            sx={{ width: "100%", height: "70vh", border: 0, display: "block" }}
          />
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setPrevia(null)}>Cerrar</Button>
        </DialogActions>
      </Dialog>

      <Dialog open={verLista} onClose={() => setVerLista(false)} maxWidth="md" fullWidth>
        <DialogTitle>Destinatarios{vista?.total > 300 ? " (primeros 300)" : ""}</DialogTitle>
        <DialogContent>
          <TablaFH
            denso
            filas={vista?.destinatarios || []}
            columnas={[
              { campo: "nombre_completo", titulo: "Nombre" },
              { campo: "puesto", titulo: "Puesto" },
              { campo: "area", titulo: "Área" },
              {
                campo: "correo",
                titulo: "Correo",
                render: (d: any) => d.correo || <Estatus valor="SIN_CORREO" />,
              },
            ]}
          />
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setVerLista(false)}>Cerrar</Button>
        </DialogActions>
      </Dialog>
    </Box>
  );
};

/** Selector que, al elegir a alguien, lo agrega a la lista y se limpia. */
const AgregarPersona: React.FC<{
  onAgregar: (p: { id: number; nombre: string }) => void;
  excluir: number[];
}> = ({ onAgregar, excluir }) => {
  const [clave, setClave] = useState(0);
  return (
    <Box maxWidth={520}>
      <SelectColaborador
        key={clave}
        etiqueta="Agregar destinatario"
        valor={null}
        excluir={excluir}
        onCambio={() => undefined}
        onSeleccion={(o) => {
          if (!o) return;
          onAgregar({ id: o.id, nombre: o.nombre_completo });
          setClave((k) => k + 1);
        }}
      />
    </Box>
  );
};

const Historial: React.FC = () => {
  const aviso = useAviso();
  const [pagina, setPagina] = useState(1);
  const [detalle, setDetalle] = useState<any | null>(null);
  const { datos, cargando, recargar } = useCarga<any>(
    () => fh.get("getCorreosMasivos", { page: pagina }),
    [pagina],
    {
      data: [],
      total: 0,
    }
  );
  // Mientras haya envíos en curso, se actualiza solo
  useEffect(() => {
    if (!datos.data.some((c: any) => c.estatus !== "TERMINADO")) return;
    const t = setInterval(recargar, 4000);
    return () => clearInterval(t);
  }, [datos, recargar]);

  const abrir = async (c: any) => {
    try {
      setDetalle(await fh.get("getCorreoMasivoPorId", { id: c.id }));
    } catch (e) {
      aviso.error(e);
    }
  };

  return (
    <>
      <TablaFH
        denso
        filas={datos.data}
        onFila={abrir}
        vacio={cargando ? "Cargando..." : "Aún no hay envíos."}
        columnas={[
          { campo: "created_at", titulo: "Fecha", render: (c: any) => formatoFecha(c.created_at) },
          { campo: "asunto", titulo: "Asunto" },
          { campo: "remitente", titulo: "Envió", render: (c: any) => nombrePersona(c.remitente) },
          { campo: "total", titulo: "Destinatarios", alinear: "right" },
          { campo: "enviados", titulo: "Enviados", alinear: "right" },
          { campo: "errores", titulo: "Sin entregar", alinear: "right" },
          {
            campo: "adjuntos",
            titulo: "Adjuntos",
            alinear: "center",
            render: (c: any) => (c.adjuntos?.length ? c.adjuntos.length : "—"),
          },
          {
            campo: "estatus",
            titulo: "Estatus",
            render: (c: any) => <Estatus valor={c.estatus} />,
          },
        ]}
        paginacion={{ pagina, total: datos.total, porPagina: 30, onPagina: setPagina }}
      />
      <Dialog open={!!detalle} onClose={() => setDetalle(null)} maxWidth="md" fullWidth>
        <DialogTitle>{detalle?.asunto}</DialogTitle>
        <DialogContent>
          <Typography variant="body2" color="text.secondary" mb={2}>
            {detalle?.enviados} enviados de {detalle?.total} · {detalle?.errores} sin entregar
          </Typography>
          <Box
            sx={{
              border: "1px solid #e0e0e0",
              borderRadius: 2,
              p: 2,
              mb: 2,
              maxHeight: 220,
              overflow: "auto",
              fontSize: 14,
            }}
            dangerouslySetInnerHTML={{ __html: detalle?.cuerpo_html || "" }}
          />
          <TablaFH
            denso
            filas={detalle?.destinatarios || []}
            columnas={[
              {
                campo: "colaborador",
                titulo: "Colaborador",
                render: (d: any) => nombrePersona(d.colaborador),
              },
              { campo: "correo", titulo: "Correo" },
              {
                campo: "estatus",
                titulo: "Estatus",
                render: (d: any) => <Estatus valor={d.estatus} />,
              },
              { campo: "error", titulo: "Detalle" },
            ]}
          />
        </DialogContent>
        <DialogActions>
          {detalle?.destinatarios?.some((d: any) => d.estatus === "ERROR") && (
            <Button
              onClick={async () => {
                try {
                  await fh.put("reintentarCorreoMasivo", { id: detalle.id });
                  aviso.exito("Reintentando los envíos con error.");
                  setDetalle(null);
                  recargar();
                } catch (e) {
                  aviso.error(e);
                }
              }}
            >
              Reintentar los que fallaron
            </Button>
          )}
          <Button onClick={() => setDetalle(null)}>Cerrar</Button>
        </DialogActions>
      </Dialog>
    </>
  );
};

const limpiar = (f: Record<string, any>) =>
  Object.fromEntries(
    Object.entries(f).filter(
      ([, v]) => v !== null && v !== "" && !(Array.isArray(v) && v.length === 0)
    )
  );

export default CorreosPage;
