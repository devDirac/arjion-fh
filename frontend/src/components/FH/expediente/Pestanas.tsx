import React, { useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControlLabel,
  Grid,
  Icon,
  IconButton,
  MenuItem,
  Switch,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import { useNavigate } from "react-router-dom";
import TablaFH from "components/FH/TablaFH";
import {
  Campo,
  Confirmar,
  Estatus,
  Formulario,
  ModalFormulario,
  useFormulario,
  CampoFH,
} from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import { estiloBotonPrincipal } from "components/FH/PaginaFH";
import DomicilioForm from "components/FH/DomicilioForm";
import SeccionExpediente from "./SeccionExpediente";
import { PanelAcceso } from "components/FH/Acceso";
import { SelectColaborador } from "components/FH/Selectores";
import {
  camposContacto,
  camposEscolaridad,
  camposLaborales,
  camposPersonales,
  datosParaApi,
} from "components/FH/camposColaborador";
import { erroresCampos, fh, mensajeError } from "actions/fhApi";
import { formatoFecha, formatoMoneda, nombrePersona, useCarga } from "hooks/useFh";
import { Asignacion, Catalogo, Colaborador } from "types/fh";

/** "05/01/2026 – 10/02/2026", "Desde 05/01/2026" o "—". */
const periodo = (r: { fecha_inicio?: string | null; fecha_fin?: string | null }) =>
  r.fecha_inicio && r.fecha_fin
    ? `${formatoFecha(r.fecha_inicio)} – ${formatoFecha(r.fecha_fin)}`
    : r.fecha_inicio
    ? `Desde ${formatoFecha(r.fecha_inicio)}`
    : r.fecha_fin
    ? `Hasta ${formatoFecha(r.fecha_fin)}`
    : "—";

interface PropsPestana {
  c: Colaborador;
  editable: boolean;
  onCambio: () => void;
}

const Dato: React.FC<{ etiqueta: string; valor?: React.ReactNode; ancho?: number }> = ({
  etiqueta,
  valor,
  ancho = 4,
}) => (
  <Grid item xs={12} sm={6} md={ancho}>
    <Typography variant="caption" color="text.secondary">
      {etiqueta}
    </Typography>
    <Typography variant="body2">
      {valor === null || valor === undefined || valor === "" ? "—" : valor}
    </Typography>
  </Grid>
);

/* ------------------------------------------------------------------ Datos generales */

/** Lo que pide la API para activar un borrador; en la edición de un borrador se muestra primero. */
const campoProyectoPrincipal: CampoFH = {
  nombre: "id_proyecto_principal",
  etiqueta: "Proyecto principal",
  tipo: "catalogo",
  catalogo: "proyectos",
  ancho: 6,
  ayuda: "Proyecto donde vive el colaborador (100%).",
};
const PARA_ACTIVAR = ["fecha_ingreso", "id_area", "id_puesto", "id_jefe_inmediato"];

export const PestanaGeneral: React.FC<
  PropsPestana & { puedeRoles: boolean; pedirEdicion?: number }
> = ({ c, editable, onCambio, puedeRoles, pedirEdicion }) => {
  const aviso = useAviso();
  const [editando, setEditando] = useState(false);
  const { valores, setValores, errores, setErrores, cambiar } = useFormulario({});
  const [domicilio, setDomicilio] = useState<Record<string, any>>({});
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState("");
  const [editandoRoles, setEditandoRoles] = useState(false);

  const esBorrador = c.estatus === "BORRADOR";
  const iniciarEdicion = () => {
    const principal = (c.asignaciones_vigentes || []).find((a) => a.es_principal);
    setValores({ ...c, id_proyecto_principal: esBorrador ? principal?.id_proyecto : undefined });
    setDomicilio({ ...(c.domicilio || {}) });
    setErrores({});
    setError("");
    setEditando(true);
  };

  const guardar = async () => {
    setGuardando(true);
    setError("");
    try {
      const datos = datosParaApi(valores);
      // Campos sensibles ocultos por permiso no se envían (evita borrarlos)
      Object.keys(datos).forEach((k) => !(k in c) && delete datos[k]);
      if (esBorrador && valores.id_proyecto_principal) {
        datos.id_proyecto_principal = valores.id_proyecto_principal;
      }
      await fh.put("editarColaborador", { ...datos, id: c.id, domicilio });
      aviso.exito("Datos actualizados.");
      setEditando(false);
      onCambio();
    } catch (e) {
      const porCampo = erroresCampos(e);
      setErrores(porCampo);
      setError(Object.keys(porCampo).length ? "Revisa los campos marcados." : mensajeError(e));
    } finally {
      setGuardando(false);
    }
  };

  useEffect(() => {
    if (pedirEdicion && editable) iniciarEdicion();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pedirEdicion]);

  if (editando) {
    const faltan = c.avance_expediente?.faltantes_para_activar || [];
    const laboralesTodos = camposLaborales
      .map((f) =>
        f.nombre === "id_area" && c.estatus === "ACTIVO"
          ? {
              ...f,
              deshabilitado: true,
              ayuda: "Para cambiar de área usa “Solicitar transferencia”.",
            }
          : f.nombre === "id_jefe_inmediato"
          ? { ...f, etiquetaInicial: nombrePersona(c.jefe_inmediato) }
          : f
      )
      // El sueldo de un activo se cambia en la pestaña Sueldo (lo autoriza Dirección General)
      .filter(
        (f) => f.nombre !== "sueldo_contrato" || ("sueldo_contrato" in c && c.estatus !== "ACTIVO")
      );
    // En un borrador, los datos para activar van juntos al inicio (incluido el proyecto principal)
    const paraActivar = esBorrador
      ? [
          ...PARA_ACTIVAR.map((n) => laboralesTodos.find((f) => f.nombre === n)!).filter(Boolean),
          campoProyectoPrincipal,
        ]
      : [];
    const laborales = laboralesTodos.filter((f) => !paraActivar.includes(f));
    const personales = camposPersonales.filter(
      (f) => !["curp", "rfc", "nss", "tipo_sangre", "alergias"].includes(f.nombre) || f.nombre in c
    );
    return (
      <Box>
        {error && (
          <Alert severity="error" sx={{ mb: 2 }}>
            {error}
          </Alert>
        )}
        {esBorrador && (
          <Box
            p={2}
            mb={3}
            sx={{
              border: "1px solid",
              borderColor: "warning.light",
              borderRadius: 3,
              bgcolor: "#FFFBEB",
            }}
          >
            <Typography variant="h6" mb={0.5}>
              Para activar
            </Typography>
            <Typography variant="body2" color="text.secondary" mb={2}>
              {faltan.length
                ? `Faltan: ${faltan.join(
                    ", "
                  )}. Puedes guardar sin completarlos; el borrador se queda en Colaboradores › Borradores.`
                : "Ya tiene todo lo necesario: guarda y usa el botón Activar."}
            </Typography>
            <Formulario
              campos={paraActivar}
              valores={valores}
              errores={errores}
              onCambio={cambiar}
            />
          </Box>
        )}
        <Typography variant="h6" mb={1}>
          Datos personales
        </Typography>
        <Formulario
          campos={[...personales, ...camposContacto]}
          valores={valores}
          errores={errores}
          onCambio={cambiar}
        />
        <Typography variant="h6" mt={3} mb={1}>
          Datos laborales
        </Typography>
        <Formulario campos={laborales} valores={valores} errores={errores} onCambio={cambiar} />
        <Typography variant="h6" mt={3} mb={1}>
          Escolaridad
        </Typography>
        <Formulario
          campos={camposEscolaridad}
          valores={valores}
          errores={errores}
          onCambio={cambiar}
        />
        <Typography variant="h6" mt={3} mb={1}>
          Domicilio y contacto de emergencia
        </Typography>
        <DomicilioForm valores={domicilio} errores={errores} onCambio={setDomicilio} />
        <Box display="flex" justifyContent="flex-end" gap={1} mt={3}>
          <Button onClick={() => setEditando(false)} disabled={guardando}>
            Cancelar
          </Button>
          <Button
            variant="contained"
            sx={estiloBotonPrincipal}
            onClick={guardar}
            disabled={guardando}
          >
            Guardar cambios
          </Button>
        </Box>
      </Box>
    );
  }

  const d = c.domicilio || {};
  return (
    <Box>
      {c.acceso && c.estatus !== "BAJA" && (
        <PanelAcceso
          idColaborador={c.id}
          nombre={c.nombre_completo}
          activo={c.estatus === "ACTIVO"}
          correo={c.correo || c.correo_personal}
          acceso={c.acceso}
          onCambio={onCambio}
        />
      )}
      {editable && (
        <Box display="flex" justifyContent="flex-end" mb={1}>
          <Button size="small" startIcon={<Icon>edit</Icon>} onClick={iniciarEdicion}>
            {esBorrador ? "Completar / editar datos" : "Editar datos"}
          </Button>
        </Box>
      )}
      <Typography variant="h6" mb={1}>
        Datos personales
      </Typography>
      <Grid container spacing={2} mb={3}>
        <Dato
          etiqueta="Género"
          valor={{ M: "Masculino", F: "Femenino", X: "Otro" }[c.genero || ""]}
        />
        <Dato etiqueta="Fecha de nacimiento" valor={formatoFecha(c.fecha_nacimiento)} />
        <Dato etiqueta="Dependientes" valor={c.no_dependientes} />
        {"curp" in c && <Dato etiqueta="CURP" valor={c.curp} />}
        {"rfc" in c && <Dato etiqueta="RFC" valor={c.rfc} />}
        {"nss" in c && <Dato etiqueta="NSS" valor={c.nss} />}
        {"tipo_sangre" in c && <Dato etiqueta="Tipo de sangre" valor={c.tipo_sangre} />}
        {"alergias" in c && <Dato etiqueta="Alergias" valor={c.alergias} ancho={8} />}
        <Dato etiqueta="Correo institucional" valor={c.correo} />
        <Dato etiqueta="Correo personal" valor={c.correo_personal} />
        <Dato etiqueta="Celular" valor={c.celular} />
        <Dato
          etiqueta="Teléfono / oficina"
          valor={[c.telefono, c.telefono_empresa, c.extension && `ext. ${c.extension}`]
            .filter(Boolean)
            .join(" · ")}
        />
      </Grid>
      <Typography variant="h6" mb={1}>
        Datos laborales
      </Typography>
      <Grid container spacing={2} mb={3}>
        <Dato etiqueta="No. de control" valor={c.no_control} />
        <Dato etiqueta="Usuario" valor={c.usuario} />
        <Dato etiqueta="Fecha de ingreso" valor={formatoFecha(c.fecha_ingreso)} />
        <Dato etiqueta="Empresa" valor={c.empresa?.nombre} />
        <Dato etiqueta="Dirección" valor={c.area?.empresa_direccion?.direccion?.nombre} />
        <Dato etiqueta="Área" valor={c.area?.nombre} />
        <Dato etiqueta="Puesto" valor={c.puesto?.nombre} />
        <Dato etiqueta="Jefe inmediato" valor={nombrePersona(c.jefe_inmediato)} />
        <Dato
          etiqueta="Director de la dirección"
          valor={nombrePersona(c.area?.empresa_direccion?.director)}
        />
        <Dato etiqueta="Ubicación física" valor={c.ubicacion?.nombre} />
        <Dato etiqueta="Transporte" valor={c.transporte?.nombre} />
        <Dato etiqueta="RFID" valor={c.rfid} />
        {"sueldo_contrato" in c && (
          <Dato etiqueta="Sueldo de contrato" valor={formatoMoneda(c.sueldo_contrato)} />
        )}
        {c.estatus === "BAJA" && (
          <Dato
            etiqueta="Baja"
            valor={`${formatoFecha(c.fecha_baja)} · ${c.motivo_baja?.nombre || ""}`}
          />
        )}
      </Grid>
      <Typography variant="h6" mb={1}>
        Escolaridad
      </Typography>
      <Grid container spacing={2} mb={3}>
        <Dato etiqueta="Último grado" valor={c.escolaridad?.nombre} />
        <Dato etiqueta="Estatus" valor={c.estatus_titulo} />
        <Dato
          etiqueta="Título"
          valor={[c.titulo_abrev, c.titulo_profesional].filter(Boolean).join(" ")}
        />
      </Grid>
      <Typography variant="h6" mb={1}>
        Domicilio
      </Typography>
      <Grid container spacing={2} mb={3}>
        <Dato
          etiqueta="Dirección"
          ancho={8}
          valor={[
            d.calle,
            d.numero_ext && `#${d.numero_ext}`,
            d.numero_int && `int. ${d.numero_int}`,
            d.colonia,
            d.municipio,
            d.estado,
            d.codigo_postal && `C.P. ${d.codigo_postal}`,
          ]
            .filter(Boolean)
            .join(", ")}
        />
        <Dato
          etiqueta="Contacto de emergencia"
          valor={[
            d.contacto_emergencia_nombre,
            d.contacto_emergencia_parentesco,
            d.contacto_emergencia_telefono,
          ]
            .filter(Boolean)
            .join(" · ")}
        />
      </Grid>
      <Box display="flex" alignItems="center" gap={1} flexWrap="wrap">
        <Typography variant="h6">Roles en el módulo</Typography>
        {(c.roles || []).map((r) => (
          <Chip key={r.id} label={r.nombre} size="small" />
        ))}
        {!c.roles?.length && (
          <Typography variant="body2" color="text.secondary">
            Sin rol (no puede usar el módulo)
          </Typography>
        )}
        {puedeRoles && (
          <Button size="small" onClick={() => setEditandoRoles(true)}>
            Cambiar roles
          </Button>
        )}
      </Box>
      {puedeRoles && (
        <EditarRoles
          abierto={editandoRoles}
          c={c}
          onCerrar={() => setEditandoRoles(false)}
          onHecho={onCambio}
        />
      )}
    </Box>
  );
};

const EditarRoles: React.FC<{
  abierto: boolean;
  c: Colaborador;
  onCerrar: () => void;
  onHecho: () => void;
}> = ({ abierto, c, onCerrar, onHecho }) => {
  const aviso = useAviso();
  const { datos: roles } = useCarga<Catalogo[]>(
    () => (abierto ? fh.get("getRoles") : Promise.resolve([])),
    [abierto],
    []
  );
  return (
    <ModalFormulario
      abierto={abierto}
      titulo={`Roles de ${c.nombre_completo}`}
      ancho="sm"
      campos={roles.map((r) => ({
        nombre: `rol_${r.id}`,
        etiqueta: `${r.nombre}${r.descripcion ? ` — ${r.descripcion}` : ""}`,
        tipo: "booleano" as const,
        ancho: 12 as const,
      }))}
      iniciales={Object.fromEntries((c.roles || []).map((r) => [`rol_${r.id}`, true]))}
      onCerrar={onCerrar}
      onGuardar={async (v) => {
        const ids = Object.entries(v)
          .filter(([k, sel]) => k.startsWith("rol_") && sel)
          .map(([k]) => Number(k.slice(4)));
        await fh.put("asignarRolesColaborador", { id_colaborador: c.id, roles: ids });
        aviso.exito("Roles actualizados.");
        onHecho();
      }}
    />
  );
};

/* ------------------------------------------------------------------ Documentos */

export const PestanaDocumentos: React.FC<
  PropsPestana & { puedeValidar: boolean; puedeDescargar: boolean }
> = ({ c, editable, puedeValidar, puedeDescargar, onCambio }) => {
  const aviso = useAviso();
  const { datos, recargar } = useCarga<any[]>(
    () => fh.get("getDocumentosColaborador", { id_colaborador: c.id }),
    [c.id],
    []
  );
  const [subiendo, setSubiendo] = useState<any | null>(null);
  const [marcando, setMarcando] = useState<{ fila: any; estatus: string } | null>(null);
  const [rechazando, setRechazando] = useState<any | null>(null);
  const listo = () => {
    recargar();
    onCambio();
  };

  return (
    <Box>
      <TablaFH
        denso
        filas={datos.map((f) => ({ ...f, id: f.tipo.id }))}
        columnas={[
          {
            campo: "tipo.nombre",
            titulo: "Documento",
            ancho: 320,
            render: (f) => (
              <Box display="flex" alignItems="center" gap={0.5}>
                {f.falta && (
                  <Tooltip title="Obligatorio y pendiente">
                    <Icon color="error" fontSize="small">
                      warning
                    </Icon>
                  </Tooltip>
                )}
                {f.tipo.nombre}
                {f.tipo.obligatorio ? " *" : ""}
              </Box>
            ),
          },
          {
            campo: "documento.estatus",
            titulo: "Estatus",
            render: (f) =>
              f.documento ? (
                <Estatus valor={f.documento.estatus} />
              ) : (
                <Typography variant="caption" color="text.secondary">
                  Sin registro
                </Typography>
              ),
          },
          {
            campo: "documento.nombre_original",
            titulo: "Archivo",
            render: (f) => f.documento?.nombre_original || "—",
          },
          {
            campo: "documento.fecha_vencimiento",
            titulo: "Vence",
            render: (f) => formatoFecha(f.documento?.fecha_vencimiento),
          },
          {
            campo: "documento.validacion",
            titulo: "Validación",
            render: (f) =>
              f.documento?.estatus === "CARGADO" ? (
                <Tooltip title={f.documento.comentario || ""}>
                  <span>
                    <Estatus valor={f.documento.validacion} />
                  </span>
                </Tooltip>
              ) : (
                "—"
              ),
          },
        ]}
        acciones={(f) => (
          <>
            {f.documento?.estatus === "CARGADO" && puedeDescargar && (
              <Tooltip title="Descargar">
                <IconButton
                  size="small"
                  onClick={() =>
                    fh
                      .descargar(
                        "descargarDocumento",
                        { id: f.documento.id },
                        f.documento.nombre_original
                      )
                      .catch(aviso.error)
                  }
                >
                  <Icon>download</Icon>
                </IconButton>
              </Tooltip>
            )}
            {editable && (
              <>
                <Tooltip title="Subir archivo">
                  <IconButton size="small" onClick={() => setSubiendo(f)}>
                    <Icon>upload</Icon>
                  </IconButton>
                </Tooltip>
                <Tooltip title="No aplica">
                  <IconButton
                    size="small"
                    onClick={() => setMarcando({ fila: f, estatus: "NO_APLICA" })}
                  >
                    <Icon>block</Icon>
                  </IconButton>
                </Tooltip>
                <Tooltip title="No cuenta con el documento">
                  <IconButton
                    size="small"
                    onClick={() => setMarcando({ fila: f, estatus: "NO_CUENTA" })}
                  >
                    <Icon>help_outline</Icon>
                  </IconButton>
                </Tooltip>
              </>
            )}
            {puedeValidar &&
              f.documento?.estatus === "CARGADO" &&
              f.documento.validacion === "PENDIENTE" && (
                <>
                  <Tooltip title="Validar">
                    <IconButton
                      size="small"
                      color="success"
                      onClick={async () => {
                        try {
                          await fh.put("validarDocumento", {
                            id: f.documento.id,
                            validacion: "VALIDADO",
                          });
                          aviso.exito("Documento validado.");
                          listo();
                        } catch (e) {
                          aviso.error(e);
                        }
                      }}
                    >
                      <Icon>check_circle</Icon>
                    </IconButton>
                  </Tooltip>
                  <Tooltip title="Rechazar">
                    <IconButton size="small" color="error" onClick={() => setRechazando(f)}>
                      <Icon>cancel</Icon>
                    </IconButton>
                  </Tooltip>
                </>
              )}
          </>
        )}
      />
      <ModalFormulario
        abierto={!!subiendo}
        titulo={`Subir · ${subiendo?.tipo?.nombre || ""}`}
        ancho="sm"
        descripcion={
          subiendo?.documento
            ? "El archivo actual queda en el historial y se reemplaza por el nuevo."
            : undefined
        }
        campos={[
          {
            nombre: "archivo",
            etiqueta: "Seleccionar archivo",
            tipo: "archivo",
            requerido: true,
            ancho: 12,
          },
          ...(subiendo?.tipo?.maneja_vencimiento
            ? [
                {
                  nombre: "fecha_vencimiento",
                  etiqueta: "Fecha de vencimiento",
                  tipo: "fecha" as const,
                  requerido: true,
                  ancho: 6 as const,
                },
              ]
            : []),
          { nombre: "comentario", etiqueta: "Comentario", ancho: 12 },
        ]}
        onCerrar={() => setSubiendo(null)}
        onGuardar={async (v) => {
          await fh.upload("subirDocumento", {
            ...v,
            id_colaborador: c.id,
            id_tipo_documento: subiendo.tipo.id,
          });
          aviso.exito("Documento cargado.");
          listo();
        }}
      />
      <Confirmar
        abierto={!!marcando}
        titulo={
          marcando?.estatus === "NO_APLICA"
            ? "Marcar como “No aplica”"
            : "Marcar como “No cuenta con el documento”"
        }
        mensaje={marcando?.fila?.tipo?.nombre}
        pedirMotivo="opcional"
        onCerrar={() => setMarcando(null)}
        onConfirmar={async (comentario) => {
          await fh.put("marcarDocumento", {
            id_colaborador: c.id,
            id_tipo_documento: marcando!.fila.tipo.id,
            estatus: marcando!.estatus,
            comentario,
          });
          aviso.exito("Actualizado.");
          listo();
        }}
      />
      <Confirmar
        abierto={!!rechazando}
        titulo="Rechazar documento"
        mensaje={rechazando?.tipo?.nombre}
        pedirMotivo="obligatorio"
        peligro
        textoConfirmar="Rechazar"
        onCerrar={() => setRechazando(null)}
        onConfirmar={async (comentario) => {
          await fh.put("validarDocumento", {
            id: rechazando.documento.id,
            validacion: "RECHAZADO",
            comentario,
          });
          aviso.exito("Documento rechazado.");
          listo();
        }}
      />
    </Box>
  );
};

/* ------------------------------------------------------------------ Proyectos */

export const PestanaProyectos: React.FC<PropsPestana> = ({ c, editable, onCambio }) => {
  const aviso = useAviso();
  const [historico, setHistorico] = useState(false);
  const [agregando, setAgregando] = useState(false);
  const [finalizando, setFinalizando] = useState<Asignacion | null>(null);
  const { datos, recargar } = useCarga<Asignacion[]>(
    () => fh.get("getAsignaciones", { id_colaborador: c.id, historico: historico ? 1 : 0 }),
    [c.id, historico],
    []
  );
  const disponible =
    100 -
    datos
      .filter((a) => !a.es_principal && !a.fecha_fin)
      .reduce((s, a) => s + Number(a.porcentaje), 0);
  const listo = () => {
    recargar();
    onCambio();
  };

  return (
    <Box>
      <Alert severity="info" sx={{ mb: 2 }}>
        El proyecto principal conserva el porcentaje restante; el total siempre suma 100%. El
        principal se cambia con una transferencia.
      </Alert>
      <Box display="flex" justifyContent="space-between" mb={1}>
        <FormControlLabel
          control={<Switch checked={historico} onChange={(e) => setHistorico(e.target.checked)} />}
          label="Ver historial"
        />
        {editable && c.estatus === "ACTIVO" && (
          <Button size="small" startIcon={<Icon>add</Icon>} onClick={() => setAgregando(true)}>
            Asignar proyecto adicional
          </Button>
        )}
      </Box>
      <TablaFH<Asignacion>
        denso
        filas={datos}
        columnas={[
          {
            campo: "proyecto.nombre",
            titulo: "Proyecto",
            render: (a) => `${a.proyecto?.clave} · ${a.proyecto?.nombre}`,
          },
          {
            campo: "es_principal",
            titulo: "Tipo",
            render: (a) =>
              a.es_principal ? (
                <Chip size="small" color="primary" label="Principal" />
              ) : (
                "Adicional"
              ),
          },
          {
            campo: "porcentaje",
            titulo: "%",
            alinear: "right",
            render: (a) => `${Number(a.porcentaje)}%`,
          },
          { campo: "fecha_inicio", titulo: "Desde", render: (a) => formatoFecha(a.fecha_inicio) },
          {
            campo: "fecha_fin",
            titulo: "Hasta",
            render: (a) =>
              a.fecha_fin ? (
                formatoFecha(a.fecha_fin)
              ) : (
                <Chip size="small" label="Vigente" color="success" />
              ),
          },
        ]}
        acciones={
          editable
            ? (a) =>
                !a.es_principal && !a.fecha_fin ? (
                  <Tooltip title="Finalizar asignación">
                    <IconButton size="small" onClick={() => setFinalizando(a)}>
                      <Icon>event_busy</Icon>
                    </IconButton>
                  </Tooltip>
                ) : null
            : undefined
        }
      />
      <ModalFormulario
        abierto={agregando}
        titulo="Asignar proyecto adicional"
        ancho="sm"
        descripcion={`Disponible para asignar: menos de ${disponible}% (el principal debe conservar algo).`}
        campos={[
          {
            nombre: "id_proyecto",
            etiqueta: "Proyecto",
            tipo: "catalogo",
            catalogo: "proyectos",
            requerido: true,
            ancho: 12,
          },
          {
            nombre: "porcentaje",
            etiqueta: "Porcentaje",
            tipo: "numero",
            requerido: true,
            ancho: 6,
          },
          {
            nombre: "fecha_inicio",
            etiqueta: "Desde",
            tipo: "fecha",
            ancho: 6,
            ayuda: "Hoy si se deja vacío",
          },
        ]}
        onCerrar={() => setAgregando(false)}
        onGuardar={async (v) => {
          await fh.post("asignarProyectoAdicional", { ...v, id_colaborador: c.id });
          aviso.exito("Proyecto asignado.");
          listo();
        }}
      />
      <Confirmar
        abierto={!!finalizando}
        titulo="Finalizar asignación"
        mensaje={`${finalizando?.proyecto?.nombre} (${finalizando?.porcentaje}%). El porcentaje regresa al proyecto principal.`}
        onCerrar={() => setFinalizando(null)}
        onConfirmar={async () => {
          await fh.put("finalizarAsignacion", { id: finalizando!.id });
          aviso.exito("Asignación finalizada.");
          listo();
        }}
      />
    </Box>
  );
};

/* ------------------------------------------------------------------ Sueldo */

interface RegistroSueldo {
  id: number;
  sueldo: string;
  compensaciones: string;
  viaticos: string;
  compensacion_especial: string;
  prima_vacacional: string;
  otros: string;
  fecha_inicio: string;
  fecha_fin: string | null;
  motivo: string | null;
  id_transferencia: number | null;
  registrado_por?: { nombre: string; apellido_paterno: string } | null;
}

const CONCEPTOS_SUELDO: { campo: keyof RegistroSueldo; titulo: string }[] = [
  { campo: "sueldo", titulo: "Sueldo" },
  { campo: "compensaciones", titulo: "Compensaciones" },
  { campo: "viaticos", titulo: "Viáticos" },
  { campo: "compensacion_especial", titulo: "Comp. especial" },
  { campo: "prima_vacacional", titulo: "Prima vacacional" },
  { campo: "otros", titulo: "Otros" },
];

const ESTATUS_SOLICITUD: Record<
  string,
  [string, "warning" | "info" | "success" | "error" | "default"]
> = {
  PENDIENTE: ["Por autorizar", "warning"],
  AUTORIZADA: ["Autorizado, se aplica en su fecha", "info"],
  APLICADA: ["Aplicado", "success"],
  RECHAZADA: ["Rechazado", "error"],
  CANCELADA: ["Cancelado", "default"],
};

/**
 * Sueldo vigente e historial. Un cambio se solicita aquí y lo autoriza Dirección General; ya autorizado,
 * se aplica en su fecha de inicio (cierra el registro vigente y abre uno nuevo).
 */
export const PestanaSueldo: React.FC<PropsPestana> = ({ c, onCambio }) => {
  const aviso = useAviso();
  const [cambiando, setCambiando] = useState(false);
  const [cancelando, setCancelando] = useState<any | null>(null);
  const { datos, recargar } = useCarga<{
    vigente: string | null;
    puede_cambiar: boolean;
    historial: RegistroSueldo[];
    solicitudes: any[];
  }>(() => fh.get("getSueldosColaborador", { id: c.id }), [c.id], {
    vigente: null,
    puede_cambiar: false,
    historial: [],
    solicitudes: [],
  });
  const actual = datos.historial.find((h) => !h.fecha_fin);
  const enTramite = datos.solicitudes.find((s) => ["PENDIENTE", "AUTORIZADA"].includes(s.estatus));
  // Solo se muestran las columnas que tienen algún monto
  const columnas = CONCEPTOS_SUELDO.filter(
    (k) => k.campo === "sueldo" || datos.historial.some((h) => Number(h[k.campo]) > 0)
  );

  return (
    <Box>
      <Box
        display="flex"
        alignItems={{ xs: "flex-start", sm: "center" }}
        flexDirection={{ xs: "column", sm: "row" }}
        justifyContent="space-between"
        gap={2}
        mb={2}
      >
        <Box>
          <Typography variant="caption" color="text.secondary">
            Sueldo mensual vigente
          </Typography>
          <Typography variant="h4">{formatoMoneda(datos.vigente)}</Typography>
          {actual && (
            <Typography variant="body2" color="text.secondary">
              Desde {formatoFecha(actual.fecha_inicio)}
              {Number(actual.compensaciones) > 0 &&
                ` · Compensaciones ${formatoMoneda(actual.compensaciones)}`}
            </Typography>
          )}
        </Box>
        {datos.puede_cambiar && c.estatus === "ACTIVO" && (
          <Button
            variant="contained"
            startIcon={<Icon>payments</Icon>}
            disabled={!!enTramite}
            onClick={() => setCambiando(true)}
          >
            Solicitar cambio de sueldo
          </Button>
        )}
      </Box>

      {enTramite && (
        <Alert
          severity={enTramite.estatus === "PENDIENTE" ? "warning" : "info"}
          sx={{ mb: 2, alignItems: "center" }}
          action={
            datos.puede_cambiar && (
              <Button color="inherit" size="small" onClick={() => setCancelando(enTramite)}>
                Cancelar
              </Button>
            )
          }
        >
          <b>{formatoMoneda(enTramite.sueldo)}</b> a partir del{" "}
          {formatoFecha(enTramite.fecha_inicio)} ({enTramite.motivo}).{" "}
          {enTramite.estatus === "PENDIENTE"
            ? "Espera la autorización de Dirección General; mientras, el sueldo no cambia."
            : "Ya está autorizado; se aplica en su fecha de inicio."}
        </Alert>
      )}

      <Typography variant="subtitle2" mb={1}>
        Historial
      </Typography>
      <TablaFH<RegistroSueldo>
        denso
        filas={datos.historial}
        vacio="Sin registros de sueldo."
        columnas={[
          { campo: "fecha_inicio", titulo: "Desde", render: (h) => formatoFecha(h.fecha_inicio) },
          {
            campo: "fecha_fin",
            titulo: "Hasta",
            render: (h) =>
              h.fecha_fin ? (
                formatoFecha(h.fecha_fin)
              ) : (
                <Chip size="small" label="Vigente" color="success" />
              ),
          },
          ...columnas.map((k) => ({
            campo: k.campo as string,
            titulo: k.titulo,
            alinear: "right" as const,
            render: (h: RegistroSueldo) => formatoMoneda(h[k.campo] as string),
          })),
          {
            campo: "motivo",
            titulo: "Motivo",
            render: (h) =>
              h.id_transferencia ? `Transferencia #${h.id_transferencia}` : h.motivo || "—",
          },
          {
            campo: "registrado_por",
            titulo: "Registró",
            render: (h) =>
              h.registrado_por
                ? `${h.registrado_por.nombre} ${h.registrado_por.apellido_paterno}`
                : "—",
          },
        ]}
      />

      {datos.solicitudes.length > 0 && (
        <>
          <Typography variant="subtitle2" mt={3} mb={1}>
            Solicitudes de cambio
          </Typography>
          <TablaFH<any>
            denso
            filas={datos.solicitudes}
            columnas={[
              {
                campo: "created_at",
                titulo: "Solicitado",
                render: (s) => formatoFecha(s.created_at),
              },
              {
                campo: "sueldo",
                titulo: "Sueldo",
                alinear: "right",
                render: (s) => formatoMoneda(s.sueldo),
              },
              {
                campo: "fecha_inicio",
                titulo: "A partir de",
                render: (s) => formatoFecha(s.fecha_inicio),
              },
              { campo: "motivo", titulo: "Motivo" },
              {
                campo: "estatus",
                titulo: "Estatus",
                render: (s) => {
                  const [texto, color] = ESTATUS_SOLICITUD[s.estatus] || [s.estatus, "default"];
                  return <Chip size="small" label={texto} color={color} />;
                },
              },
              {
                campo: "autorizaciones",
                titulo: "Respondió",
                render: (s) => {
                  const r = (s.autorizaciones || []).find((a: any) => a.respondio);
                  return r
                    ? `${r.respondio.nombre} ${r.respondio.apellido_paterno}${
                        r.comentario ? ` · ${r.comentario}` : ""
                      }`
                    : "—";
                },
              },
            ]}
          />
        </>
      )}

      <ModalFormulario
        abierto={cambiando}
        titulo="Solicitar cambio de sueldo"
        ancho="sm"
        descripcion="Lo autoriza Dirección General. Ya autorizado, el sueldo vigente termina en la fecha en que empieza el nuevo y ambos quedan en el historial. Los montos son mensuales."
        iniciales={{
          sueldo: actual ? Number(actual.sueldo) : undefined,
          compensaciones: actual ? Number(actual.compensaciones) || undefined : undefined,
          viaticos: actual ? Number(actual.viaticos) || undefined : undefined,
          fecha_inicio: new Date().toISOString().slice(0, 10),
        }}
        textoGuardar="Enviar a autorización"
        campos={[
          { nombre: "sueldo", etiqueta: "Sueldo", tipo: "numero", requerido: true, ancho: 6 },
          {
            nombre: "fecha_inicio",
            etiqueta: "A partir de",
            tipo: "fecha",
            requerido: true,
            ancho: 6,
          },
          { nombre: "compensaciones", etiqueta: "Compensaciones", tipo: "numero", ancho: 4 },
          { nombre: "viaticos", etiqueta: "Viáticos", tipo: "numero", ancho: 4 },
          { nombre: "compensacion_especial", etiqueta: "Comp. especial", tipo: "numero", ancho: 4 },
          { nombre: "prima_vacacional", etiqueta: "Prima vacacional", tipo: "numero", ancho: 6 },
          { nombre: "otros", etiqueta: "Otros", tipo: "numero", ancho: 6 },
          {
            nombre: "motivo",
            etiqueta: "Motivo",
            requerido: true,
            ancho: 12,
            ayuda: "Por ejemplo: aumento anual, promoción, ajuste",
          },
        ]}
        onCerrar={() => setCambiando(false)}
        onGuardar={async (v) => {
          const r: any = await fh.post("solicitarCambioSueldo", { ...v, id: c.id });
          aviso.exito(
            r.estatus === "APLICADA"
              ? "Sueldo actualizado."
              : r.estatus === "AUTORIZADA"
              ? "Autorizado; se aplica en su fecha de inicio."
              : "Solicitud enviada a Dirección General."
          );
          recargar();
          onCambio();
        }}
      />
      <Confirmar
        abierto={!!cancelando}
        titulo="Cancelar cambio de sueldo"
        mensaje={`Se cancela la solicitud de ${formatoMoneda(
          cancelando?.sueldo
        )} a partir del ${formatoFecha(cancelando?.fecha_inicio)}. El sueldo no cambia.`}
        peligro
        onCerrar={() => setCancelando(null)}
        onConfirmar={async () => {
          await fh.put("cancelarCambioSueldo", { id: cancelando.id });
          aviso.exito("Solicitud cancelada.");
          recargar();
        }}
      />
    </Box>
  );
};

/* ------------------------------------------------------------------ Incidencias */

export const PestanaIncidencias: React.FC<PropsPestana & { puedeRegistrar: boolean }> = ({
  c,
  puedeRegistrar,
}) => {
  const [verCanceladas, setVerCanceladas] = useState(false);
  const [registrando, setRegistrando] = useState(false);
  const { datos, recargar } = useCarga<any>(
    () =>
      fh.get("getIncidencias", { id_colaborador: c.id, incluir_canceladas: verCanceladas ? 1 : 0 }),
    [c.id, verCanceladas],
    { data: [] }
  );

  return (
    <Box>
      <Box display="flex" justifyContent="space-between" mb={1}>
        <FormControlLabel
          control={
            <Switch checked={verCanceladas} onChange={(e) => setVerCanceladas(e.target.checked)} />
          }
          label="Incluir canceladas y rechazadas"
        />
        {puedeRegistrar && c.estatus === "ACTIVO" && (
          <Button size="small" startIcon={<Icon>add</Icon>} onClick={() => setRegistrando(true)}>
            Registrar incidencia
          </Button>
        )}
      </Box>
      <TablaIncidencias filas={datos.data} conColaborador={false} onCambio={recargar} />
      <RegistrarIncidencia
        abierto={registrando}
        idColaborador={c.id}
        onCerrar={() => setRegistrando(false)}
        onHecho={recargar}
      />
    </Box>
  );
};

/** Quién autoriza (o autorizó) una incidencia: persona, o el rol si el paso es por rol. */
export const autorizadorDe = (pasos: any[] = []) => {
  const paso =
    pasos.find((a) => ["PENDIENTE", "RECHAZADA"].includes(a.estatus)) || pasos[pasos.length - 1];
  if (!paso) return "—";
  if (paso.respondio) return nombrePersona(paso.respondio);
  if (paso.autorizador) return nombrePersona(paso.autorizador);
  return paso.rol?.nombre || "—";
};

/** Tabla de incidencias con estatus de autorización, comprobante y cancelación. */
export const TablaIncidencias: React.FC<{
  filas: any[];
  conColaborador: boolean;
  onCambio: () => void;
  vacio?: string;
  onFila?: (i: any) => void;
}> = ({ filas, conColaborador, onCambio, vacio, onFila }) => {
  const aviso = useAviso();
  const [cancelando, setCancelando] = useState<any | null>(null);
  return (
    <>
      <TablaFH
        denso
        filas={filas}
        vacio={vacio}
        onFila={onFila}
        columnas={[
          ...(conColaborador
            ? [
                {
                  campo: "colaborador",
                  titulo: "Colaborador",
                  render: (i: any) => nombrePersona(i.colaborador),
                },
              ]
            : []),
          { campo: "tipo.nombre", titulo: "Tipo" },
          {
            campo: "fecha_inicio",
            titulo: "Del",
            render: (i: any) => formatoFecha(i.fecha_inicio),
          },
          { campo: "fecha_fin", titulo: "Al", render: (i: any) => formatoFecha(i.fecha_fin) },
          { campo: "dias", titulo: "Días hábiles", alinear: "right" },
          {
            campo: "estatus",
            titulo: "Estatus",
            render: (i: any) => <Estatus valor={i.estatus} />,
          },
          {
            campo: "autoriza",
            titulo: "Autoriza",
            render: (i: any) => autorizadorDe(i.autorizaciones),
          },
          {
            campo: "comentario",
            titulo: "Comentario",
            render: (i: any) => {
              if (i.estatus === "CANCELADA") return `Cancelada: ${i.motivo_cancelacion}`;
              const rechazo = (i.autorizaciones || []).find((a: any) => a.estatus === "RECHAZADA");
              if (rechazo) return `Rechazada: ${rechazo.comentario}`;
              return (
                [i.folio && `Folio ${i.folio}`, i.comentario].filter(Boolean).join(" · ") || "—"
              );
            },
          },
        ]}
        acciones={(i: any) => (
          <>
            {i.tiene_archivo && (
              <Tooltip title="Comprobante">
                <IconButton
                  size="small"
                  onClick={() =>
                    fh.descargar("descargarArchivoIncidencia", { id: i.id }).catch(aviso.error)
                  }
                >
                  <Icon>attach_file</Icon>
                </IconButton>
              </Tooltip>
            )}
            {["POR_AUTORIZAR", "AUTORIZADA"].includes(i.estatus) && (
              <Tooltip title="Cancelar">
                <IconButton size="small" onClick={() => setCancelando(i)}>
                  <Icon>cancel</Icon>
                </IconButton>
              </Tooltip>
            )}
          </>
        )}
      />
      <Confirmar
        abierto={!!cancelando}
        titulo="Cancelar incidencia"
        mensaje={`${cancelando?.tipo?.nombre} de ${nombrePersona(
          cancelando?.colaborador
        )}, del ${formatoFecha(cancelando?.fecha_inicio)} al ${formatoFecha(
          cancelando?.fecha_fin
        )}. La cancela quien la registró o el director del área.`}
        pedirMotivo="obligatorio"
        peligro
        textoConfirmar="Cancelar incidencia"
        onCerrar={() => setCancelando(null)}
        onConfirmar={async (motivo) => {
          await fh.put("cancelarIncidencia", { id: cancelando.id, motivo_cancelacion: motivo });
          aviso.exito("Incidencia cancelada.");
          onCambio();
        }}
      />
    </>
  );
};

/**
 * Registro de incidencias. Los tipos que se ofrecen dependen de quién registra y a quién:
 * el director del área registra cualquiera; quien tiene equipo, solo vacaciones (suyas y de su equipo).
 */
export const RegistrarIncidencia: React.FC<{
  abierto: boolean;
  idColaborador?: number;
  onCerrar: () => void;
  onHecho: () => void;
}> = ({ abierto, idColaborador, onCerrar, onHecho }) => {
  const aviso = useAviso();
  const [persona, setPersona] = useState<number | null>(idColaborador ?? null);
  const [tipos, setTipos] = useState<any[] | null>(null);
  const [valores, setValores] = useState<Record<string, any>>({});
  const [errores, setErrores] = useState<Record<string, string>>({});
  const [guardando, setGuardando] = useState(false);
  const [errorGeneral, setErrorGeneral] = useState("");

  React.useEffect(() => {
    if (abierto) {
      setPersona(idColaborador ?? null);
      setValores({});
      setErrores({});
      setErrorGeneral("");
    }
  }, [abierto, idColaborador]);

  React.useEffect(() => {
    setTipos(null);
    if (abierto && persona) {
      fh.get("getTiposIncidenciaPermitidos", { id_colaborador: persona })
        .then(setTipos)
        .catch(() => setTipos([]));
    }
  }, [abierto, persona]);

  const tipoElegido = (tipos || []).find((t) => t.id === valores.id_tipo_incidencia);
  const guardar = async () => {
    setGuardando(true);
    setErrorGeneral("");
    try {
      const r: any = await fh.upload("registrarIncidencia", {
        ...valores,
        id_colaborador: persona,
      });
      aviso.exito(
        `${r.tipo?.nombre || "Incidencia"} registrada: ${r.dias} días hábiles${
          r.estatus === "POR_AUTORIZAR" ? ". Queda por autorizar." : "."
        }`
      );
      onHecho();
      onCerrar();
    } catch (e) {
      const porCampo = erroresCampos(e);
      setErrores(porCampo);
      setErrorGeneral(
        Object.keys(porCampo).length ? "Revisa los campos marcados." : mensajeError(e)
      );
    } finally {
      setGuardando(false);
    }
  };

  return (
    <Dialog open={abierto} onClose={guardando ? undefined : onCerrar} maxWidth="sm" fullWidth>
      <DialogTitle>Registrar Home Office, vacaciones o incapacidad</DialogTitle>
      <DialogContent sx={{ pt: "20px !important" }}>
        <Alert severity="info" sx={{ mb: 2 }}>
          Queda <b>por autorizar</b> y se avisa al director del área (si la registra él, queda
          autorizada). Vacaciones y Home Office los registra el jefe para sí y su equipo; las
          incapacidades, el director del área.
        </Alert>
        {errorGeneral && (
          <Alert severity="error" sx={{ mb: 2 }}>
            {errorGeneral}
          </Alert>
        )}
        <Grid container spacing={2}>
          {!idColaborador && (
            <Grid item xs={12}>
              <SelectColaborador
                etiqueta="Colaborador"
                valor={persona}
                permisos="incidencias.registrar,incidencias.equipo"
                ayuda="Solo aparece tu personal"
                requerido
                error={errores.id_colaborador}
                onCambio={(v) => {
                  setPersona(v);
                  setValores((x) => ({ ...x, id_tipo_incidencia: null }));
                }}
              />
            </Grid>
          )}
          <Grid item xs={12}>
            <TextField
              select
              fullWidth
              label="Tipo"
              required
              value={valores.id_tipo_incidencia ?? ""}
              disabled={!persona || tipos === null || tipos.length === 0}
              error={!!errores.id_tipo_incidencia || (tipos !== null && tipos.length === 0)}
              helperText={
                errores.id_tipo_incidencia ||
                (!persona
                  ? "Elige primero al colaborador."
                  : tipos !== null && tipos.length === 0
                  ? "No puedes registrar incidencias a esta persona (solo a ti o a tu equipo; las incapacidades, el director del área)."
                  : undefined)
              }
              onChange={(e) =>
                setValores((x) => ({ ...x, id_tipo_incidencia: Number(e.target.value) }))
              }
            >
              {(tipos || []).map((t) => (
                <MenuItem key={t.id} value={t.id}>
                  {t.nombre}
                </MenuItem>
              ))}
            </TextField>
          </Grid>
          {[
            { nombre: "fecha_inicio", etiqueta: "Del", tipo: "fecha" as const, requerido: true },
            { nombre: "fecha_fin", etiqueta: "Al", tipo: "fecha" as const, requerido: true },
          ].map((campo) => (
            <Grid item xs={6} key={campo.nombre}>
              <Campo
                campo={campo}
                valor={valores[campo.nombre]}
                error={errores[campo.nombre]}
                onCambio={(v) => setValores((x) => ({ ...x, [campo.nombre]: v }))}
              />
            </Grid>
          ))}
          {tipoElegido?.requiere_folio && (
            <Grid item xs={6}>
              <Campo
                campo={{ nombre: "folio", etiqueta: "Folio (incapacidad IMSS)", requerido: true }}
                valor={valores.folio}
                error={errores.folio}
                onCambio={(v) => setValores((x) => ({ ...x, folio: v }))}
              />
            </Grid>
          )}
          <Grid item xs={6}>
            <Campo
              campo={{ nombre: "archivo", etiqueta: "Adjuntar comprobante", tipo: "archivo" }}
              valor={valores.archivo}
              error={errores.archivo}
              onCambio={(v) => setValores((x) => ({ ...x, archivo: v }))}
            />
          </Grid>
          <Grid item xs={12}>
            <Campo
              campo={{ nombre: "comentario", etiqueta: "Comentario" }}
              valor={valores.comentario}
              error={errores.comentario}
              onCambio={(v) => setValores((x) => ({ ...x, comentario: v }))}
            />
          </Grid>
        </Grid>
      </DialogContent>
      <DialogActions sx={{ px: 3, pb: 2 }}>
        <Button onClick={onCerrar} disabled={guardando} color="inherit">
          Cancelar
        </Button>
        <Button
          variant="contained"
          onClick={guardar}
          disabled={guardando || !persona || !valores.id_tipo_incidencia}
          sx={estiloBotonPrincipal}
          startIcon={guardando ? <CircularProgress size={16} color="inherit" /> : undefined}
        >
          Registrar
        </Button>
      </DialogActions>
    </Dialog>
  );
};

/* ------------------------------------------------------------------ CV, cursos y vacunas */

export const PestanaCV: React.FC<PropsPestana & { puedeDescargar?: boolean }> = ({
  c,
  editable,
  puedeDescargar,
}) => (
  <Box>
    <SeccionExpediente
      seccion="educacion"
      idColaborador={c.id}
      titulo="Educación"
      editable={editable}
      columnas={[
        { campo: "escolaridad.nombre", titulo: "Nivel" },
        { campo: "institucion", titulo: "Institución" },
        { campo: "carrera", titulo: "Carrera" },
        {
          campo: "periodo",
          titulo: "Periodo",
          render: (r: any) => periodo(r),
        },
        { campo: "estatus_titulo", titulo: "Estatus" },
        { campo: "cedula_profesional", titulo: "Cédula" },
      ]}
      campos={[
        {
          nombre: "id_escolaridad",
          etiqueta: "Nivel",
          tipo: "catalogo",
          catalogo: "escolaridades",
          ancho: 6,
        },
        {
          nombre: "estatus_titulo",
          etiqueta: "Estatus",
          tipo: "select",
          ancho: 6,
          opciones: ["TITULADO", "PASANTE", "TRUNCO", "EN_CURSO"].map((v) => ({
            valor: v,
            etiqueta: v.replace("_", " ").toLowerCase(),
          })),
        },
        { nombre: "institucion", etiqueta: "Institución", requerido: true, ancho: 6 },
        { nombre: "carrera", etiqueta: "Carrera", ancho: 6 },
        { nombre: "fecha_inicio", etiqueta: "Inicio", tipo: "fecha", ancho: 4 },
        { nombre: "fecha_fin", etiqueta: "Fin", tipo: "fecha", ancho: 4 },
        { nombre: "cedula_profesional", etiqueta: "Cédula profesional", ancho: 4 },
      ]}
    />
    <SeccionExpediente
      seccion="experiencia"
      idColaborador={c.id}
      titulo="Experiencia laboral"
      editable={editable}
      columnas={[
        { campo: "empresa", titulo: "Empresa" },
        { campo: "puesto", titulo: "Puesto" },
        {
          campo: "periodo",
          titulo: "Periodo",
          render: (r: any) => periodo(r),
        },
        { campo: "funciones", titulo: "Funciones" },
      ]}
      campos={[
        { nombre: "empresa", etiqueta: "Empresa", requerido: true, ancho: 6 },
        { nombre: "puesto", etiqueta: "Puesto", requerido: true, ancho: 6 },
        { nombre: "fecha_inicio", etiqueta: "Inicio", tipo: "fecha", ancho: 6 },
        { nombre: "fecha_fin", etiqueta: "Fin", tipo: "fecha", ancho: 6 },
        { nombre: "funciones", etiqueta: "Funciones", tipo: "area_texto", ancho: 12 },
      ]}
    />
    <SeccionExpediente
      seccion="certificaciones"
      idColaborador={c.id}
      titulo="Certificaciones"
      editable={editable}
      puedeDescargar={puedeDescargar}
      columnas={[
        { campo: "certificacion.nombre", titulo: "Certificación" },
        { campo: "folio", titulo: "Folio" },
        {
          campo: "fecha_obtencion",
          titulo: "Obtenida",
          render: (r: any) => formatoFecha(r.fecha_obtencion),
        },
        {
          campo: "fecha_vencimiento",
          titulo: "Vence",
          render: (r: any) => formatoFecha(r.fecha_vencimiento),
        },
      ]}
      campos={[
        {
          nombre: "id_certificacion",
          etiqueta: "Certificación",
          tipo: "catalogo",
          catalogo: "certificaciones",
          requerido: true,
          ancho: 6,
        },
        { nombre: "folio", etiqueta: "Folio", ancho: 6 },
        { nombre: "fecha_obtencion", etiqueta: "Obtenida", tipo: "fecha", ancho: 6 },
        { nombre: "fecha_vencimiento", etiqueta: "Vence", tipo: "fecha", ancho: 6 },
        { nombre: "archivo", etiqueta: "Adjuntar constancia", tipo: "archivo", ancho: 12 },
      ]}
    />
    <SeccionExpediente
      seccion="idiomas"
      idColaborador={c.id}
      titulo="Idiomas"
      editable={editable}
      columnas={[
        { campo: "idioma", titulo: "Idioma" },
        {
          campo: "nivel",
          titulo: "Nivel",
          render: (r: any) => r.nivel.charAt(0) + r.nivel.slice(1).toLowerCase(),
        },
      ]}
      campos={[
        { nombre: "idioma", etiqueta: "Idioma", requerido: true, ancho: 6 },
        {
          nombre: "nivel",
          etiqueta: "Nivel",
          tipo: "select",
          requerido: true,
          ancho: 6,
          opciones: ["BASICO", "INTERMEDIO", "AVANZADO", "NATIVO"].map((v) => ({
            valor: v,
            etiqueta: v.charAt(0) + v.slice(1).toLowerCase(),
          })),
        },
      ]}
    />
  </Box>
);

export const PestanaCursosVacunas: React.FC<
  PropsPestana & { editableVacunas: boolean; puedeDescargar?: boolean }
> = ({ c, editable, editableVacunas, puedeDescargar }) => (
  <Box>
    <SeccionExpediente
      seccion="cursos"
      idColaborador={c.id}
      titulo="Cursos y capacitaciones"
      editable={editable}
      puedeDescargar={puedeDescargar}
      textoAgregar="Agregar curso"
      columnas={[
        { campo: "nombre", titulo: "Curso" },
        { campo: "institucion", titulo: "Institución" },
        {
          campo: "periodo",
          titulo: "Periodo",
          render: (r: any) => periodo(r),
        },
        { campo: "total_horas", titulo: "Horas", alinear: "right" },
        {
          campo: "estatus",
          titulo: "Estatus",
          render: (r: any) => (r.estatus === "EN_CURSO" ? "En curso" : "Concluido"),
        },
      ]}
      campos={[
        { nombre: "nombre", etiqueta: "Curso", requerido: true, ancho: 8 },
        {
          nombre: "estatus",
          etiqueta: "Estatus",
          tipo: "select",
          ancho: 4,
          opciones: [
            { valor: "EN_CURSO", etiqueta: "En curso" },
            { valor: "CONCLUIDO", etiqueta: "Concluido" },
          ],
        },
        { nombre: "institucion", etiqueta: "Institución", ancho: 6 },
        { nombre: "total_horas", etiqueta: "Total de horas", tipo: "numero", ancho: 6 },
        { nombre: "fecha_inicio", etiqueta: "Inicio", tipo: "fecha", ancho: 6 },
        { nombre: "fecha_fin", etiqueta: "Fin", tipo: "fecha", ancho: 6 },
        { nombre: "archivo", etiqueta: "Adjuntar constancia", tipo: "archivo", ancho: 12 },
      ]}
    />
    <SeccionExpediente
      seccion="vacunas"
      idColaborador={c.id}
      titulo="Esquema de vacunación"
      editable={editableVacunas}
      textoAgregar="Agregar dosis"
      columnas={[
        { campo: "vacuna.nombre", titulo: "Vacuna" },
        {
          campo: "no_dosis",
          titulo: "Dosis",
          render: (r: any) => `${r.no_dosis} de ${r.vacuna?.dosis ?? "?"}`,
        },
        {
          campo: "fecha_aplicacion",
          titulo: "Aplicada",
          render: (r: any) => formatoFecha(r.fecha_aplicacion),
        },
      ]}
      campos={[
        {
          nombre: "id_vacuna",
          etiqueta: "Vacuna",
          tipo: "catalogo",
          catalogo: "vacunas",
          requerido: true,
          ancho: 6,
        },
        { nombre: "no_dosis", etiqueta: "No. de dosis", tipo: "numero", requerido: true, ancho: 3 },
        { nombre: "fecha_aplicacion", etiqueta: "Fecha", tipo: "fecha", ancho: 3 },
      ]}
    />
  </Box>
);

/* ------------------------------------------------------------------ Horario */

const DIAS = ["Lunes", "Martes", "Miércoles", "Jueves", "Viernes", "Sábado", "Domingo"];

export const EditorDias: React.FC<{ dias: any[]; onCambio: (d: any[]) => void }> = ({
  dias,
  onCambio,
}) => {
  const dia = (n: number) =>
    dias.find((d) => d.dia_semana === n) || { dia_semana: n, laborable: false };
  const cambiar = (n: number, campo: string, valor: any) =>
    onCambio(DIAS.map((_, i) => (i + 1 === n ? { ...dia(n), [campo]: valor } : dia(i + 1))));
  return (
    <Grid container spacing={1}>
      {DIAS.map((nombre, i) => {
        const d = dia(i + 1);
        return (
          <React.Fragment key={nombre}>
            <Grid item xs={4} md={3} display="flex" alignItems="center">
              <FormControlLabel
                control={
                  <Switch
                    checked={!!d.laborable}
                    onChange={(e) => cambiar(i + 1, "laborable", e.target.checked)}
                  />
                }
                label={nombre}
              />
            </Grid>
            <Grid item xs={4} md={3}>
              <TextField
                type="time"
                fullWidth
                label="Entrada"
                InputLabelProps={{ shrink: true }}
                disabled={!d.laborable}
                value={(d.hora_entrada || "").slice(0, 5)}
                onChange={(e) => cambiar(i + 1, "hora_entrada", e.target.value)}
              />
            </Grid>
            <Grid item xs={4} md={3}>
              <TextField
                type="time"
                fullWidth
                label="Salida"
                InputLabelProps={{ shrink: true }}
                disabled={!d.laborable}
                value={(d.hora_salida || "").slice(0, 5)}
                onChange={(e) => cambiar(i + 1, "hora_salida", e.target.value)}
              />
            </Grid>
            <Grid item xs={12} md={3}>
              <TextField
                type="number"
                fullWidth
                label="Min. comida"
                disabled={!d.laborable}
                value={d.minutos_comida ?? 0}
                onChange={(e) => cambiar(i + 1, "minutos_comida", Number(e.target.value))}
              />
            </Grid>
          </React.Fragment>
        );
      })}
    </Grid>
  );
};

/** Normaliza los días al formato que espera la API (HH:MM, sin horas en días no laborables). */
export const diasParaApi = (dias: any[]) =>
  DIAS.map((_, i) => {
    const d = dias.find((x) => x.dia_semana === i + 1) || { dia_semana: i + 1, laborable: false };
    return {
      dia_semana: i + 1,
      laborable: !!d.laborable,
      hora_entrada: d.laborable ? (d.hora_entrada || "").slice(0, 5) || null : null,
      hora_salida: d.laborable ? (d.hora_salida || "").slice(0, 5) || null : null,
      minutos_comida: d.laborable ? d.minutos_comida || 0 : 0,
    };
  });

export const resumenHorario = (dias: any[] = []) =>
  dias
    .filter((d) => d.laborable)
    .map(
      (d) =>
        `${DIAS[d.dia_semana - 1].slice(0, 3)} ${(d.hora_entrada || "").slice(0, 5)}–${(
          d.hora_salida || ""
        ).slice(0, 5)}`
    )
    .join(" · ") || "Sin días laborables";

export const PestanaHorario: React.FC<PropsPestana> = ({ c, editable, onCambio }) => {
  const aviso = useAviso();
  const { datos: generales } = useCarga<any[]>(() => fh.get("getHorarios"), [], []);
  const [modo, setModo] = useState<"ver" | "general" | "personal">("ver");
  const [idHorario, setIdHorario] = useState<number | "">("");
  const [dias, setDias] = useState<any[]>([]);
  const horario = c.horario;

  const guardar = async () => {
    try {
      if (modo === "general")
        await fh.put("asignarHorarioColaborador", { id_colaborador: c.id, id_horario: idHorario });
      else
        await fh.put("asignarHorarioColaborador", {
          id_colaborador: c.id,
          dias: diasParaApi(dias),
        });
      aviso.exito("Horario asignado.");
      setModo("ver");
      onCambio();
    } catch (e) {
      aviso.error(e);
    }
  };

  return (
    <Box>
      {modo === "ver" && (
        <>
          {horario ? (
            <>
              <Typography variant="h6">
                {horario.nombre}
                {horario.id_colaborador ? " (personalizado)" : ""}
              </Typography>
              <Typography variant="body2" mb={2}>
                {resumenHorario(horario.dias)}
              </Typography>
            </>
          ) : (
            <Alert severity="info" sx={{ mb: 2 }}>
              Sin horario asignado. Para contar días hábiles se usa lunes a viernes.
            </Alert>
          )}
          {editable && (
            <Box display="flex" gap={1}>
              <Button size="small" variant="outlined" onClick={() => setModo("general")}>
                Asignar horario general
              </Button>
              <Button
                size="small"
                variant="outlined"
                onClick={() => {
                  setDias(horario?.dias || []);
                  setModo("personal");
                }}
              >
                Personalizar
              </Button>
            </Box>
          )}
        </>
      )}
      {modo === "general" && (
        <TextField
          select
          fullWidth
          label="Horario"
          value={idHorario}
          onChange={(e) => setIdHorario(Number(e.target.value))}
        >
          {generales.map((h) => (
            <MenuItem key={h.id} value={h.id}>
              {h.nombre} · {resumenHorario(h.dias)}
            </MenuItem>
          ))}
        </TextField>
      )}
      {modo === "personal" && <EditorDias dias={dias} onCambio={setDias} />}
      {modo !== "ver" && (
        <Box display="flex" justifyContent="flex-end" gap={1} mt={2}>
          <Button onClick={() => setModo("ver")}>Cancelar</Button>
          <Button
            variant="contained"
            sx={estiloBotonPrincipal}
            onClick={guardar}
            disabled={modo === "general" && !idHorario}
          >
            Guardar
          </Button>
        </Box>
      )}
    </Box>
  );
};

/* ------------------------------------------------------------------ Jerarquía */

export const PestanaJerarquia: React.FC<{ c: Colaborador }> = ({ c }) => {
  const navigate = useNavigate();
  const { datos: cadena } = useCarga<any[]>(
    () => fh.get("getCadenaMando", { id: c.id }),
    [c.id],
    []
  );
  const { datos: subordinados } = useCarga<any[]>(
    () => fh.get("getSubordinados", { id: c.id }),
    [c.id],
    []
  );
  return (
    <Grid container spacing={4}>
      <Grid item xs={12} md={6}>
        <Typography variant="h6" mb={1}>
          Cadena de mando
        </Typography>
        {cadena.length === 0 && (
          <Typography variant="body2" color="text.secondary">
            No reporta a nadie (es raíz del organigrama).
          </Typography>
        )}
        {[...cadena].reverse().map((p, i) => (
          <Box
            key={p.id}
            sx={{
              ml: i * 2,
              borderLeft: "2px solid",
              borderColor: "primary.main",
              pl: 1.5,
              py: 0.5,
              cursor: "pointer",
            }}
            onClick={() => navigate(`/colaboradores/${p.id}`)}
          >
            <Typography variant="body2" fontWeight={600}>
              {nombrePersona(p)}
            </Typography>
            <Typography variant="caption" color="text.secondary">
              {p.puesto?.nombre}
            </Typography>
          </Box>
        ))}
        <Box sx={{ ml: cadena.length * 2, borderLeft: "2px solid #e65100", pl: 1.5, py: 0.5 }}>
          <Typography variant="body2" fontWeight={700}>
            {c.nombre_completo}
          </Typography>
          <Typography variant="caption" color="text.secondary">
            {c.puesto?.nombre}
          </Typography>
        </Box>
      </Grid>
      <Grid item xs={12} md={6}>
        <Typography variant="h6" mb={1}>
          Le reportan directamente ({subordinados.length})
        </Typography>
        {subordinados.length === 0 && (
          <Typography variant="body2" color="text.secondary">
            Nadie.
          </Typography>
        )}
        {subordinados.map((s) => (
          <Box
            key={s.id}
            py={0.5}
            borderBottom="1px solid #eee"
            sx={{ cursor: "pointer" }}
            onClick={() => navigate(`/colaboradores/${s.id}`)}
          >
            <Typography variant="body2" fontWeight={600}>
              {nombrePersona(s)}
            </Typography>
            <Typography variant="caption" color="text.secondary">
              {s.puesto?.nombre} · {s.area?.nombre}
            </Typography>
          </Box>
        ))}
      </Grid>
    </Grid>
  );
};

/* ------------------------------------------------------------------ Bitácora */

export const PestanaBitacora: React.FC<{ c: Colaborador }> = ({ c }) => {
  const [pagina, setPagina] = useState(1);
  const { datos } = useCarga<any>(
    () => fh.get("getBitacoraColaborador", { id: c.id, page: pagina }),
    [c.id, pagina],
    { data: [], total: 0 }
  );
  return (
    <TablaFH
      denso
      filas={datos.data}
      columnas={[
        {
          campo: "created_at",
          titulo: "Fecha",
          render: (b: any) => new Date(b.created_at).toLocaleString("es-MX"),
        },
        { campo: "accion", titulo: "Acción" },
        { campo: "descripcion", titulo: "Descripción" },
        { campo: "usuario", titulo: "Usuario", render: (b: any) => nombrePersona(b.usuario) },
        {
          campo: "cambios",
          titulo: "Cambios",
          render: (b: any) =>
            b.datos_nuevos && b.accion === "EDITAR" ? (
              <Typography variant="caption">{Object.keys(b.datos_nuevos).join(", ")}</Typography>
            ) : (
              "—"
            ),
        },
      ]}
      paginacion={{ pagina, total: datos.total, porPagina: 50, onPagina: setPagina }}
    />
  );
};
