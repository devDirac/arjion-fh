import React, { useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Alert, Box, Button, Grid, Icon, IconButton, Tooltip, Typography } from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import TablaFH from "components/FH/TablaFH";
import { CampoFH, Confirmar, Estatus, ModalFormulario } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import { fh } from "actions/fhApi";
import { formatoFecha, formatoMoneda, nombrePersona, useCarga } from "hooks/useFh";
import { usePermisos } from "hooks/useSesion";
import { ESTATUS_REQUISICION } from "./RequisicionesPage";

const Dato: React.FC<{ etiqueta: string; children?: React.ReactNode; ancho?: number }> = ({
  etiqueta,
  children,
  ancho = 4,
}) => (
  <Grid item xs={12} sm={6} md={ancho}>
    <Typography variant="caption" color="text.secondary">
      {etiqueta}
    </Typography>
    <Typography variant="body2" component="div" sx={{ whiteSpace: "pre-line" }}>
      {children || "—"}
    </Typography>
  </Grid>
);

/** Avance del trámite: solicitada → autorizaciones → reclutamiento. */
const LineaPasos: React.FC<{
  pasos: { label: string; fecha?: string; hecho?: boolean; error?: boolean; comentario?: string }[];
}> = ({ pasos }) => (
  <Box display="flex" gap={1} mb={3} flexWrap="wrap" alignItems="stretch">
    {pasos.map((p, i) => {
      const color = p.error ? "#c62828" : p.hecho ? "#2e7d32" : "#ef6c00";
      const nota =
        p.comentario && !String(p.comentario).startsWith("Autorizado al solicitar")
          ? p.comentario
          : "";
      return (
        <Box key={i} display="flex" alignItems="center" gap={1} flex="1 1 200px">
          <Box
            sx={{
              flex: 1,
              border: `1px solid ${color}55`,
              background: `${color}0d`,
              borderRadius: 2,
              px: 1.5,
              py: 1,
              display: "flex",
              gap: 1,
              alignItems: "flex-start",
            }}
          >
            <Icon sx={{ color, mt: "2px" }} fontSize="small">
              {p.error ? "cancel" : p.hecho ? "check_circle" : "schedule"}
            </Icon>
            <Box>
              <Typography variant="body2" fontWeight={600} color="text.primary">
                {p.label}
              </Typography>
              <Typography variant="caption" color="text.secondary" component="div">
                {p.fecha ? formatoFecha(p.fecha) : p.hecho ? "" : "Pendiente"}
                {nota ? ` · ${nota}` : ""}
              </Typography>
            </Box>
          </Box>
          {i < pasos.length - 1 && (
            <Icon sx={{ color: "#b0bec5" }} fontSize="small">
              chevron_right
            </Icon>
          )}
        </Box>
      );
    })}
  </Box>
);

const quienAutoriza = (a: any) =>
  a.respondio
    ? nombrePersona(a.respondio)
    : a.autorizador
    ? nombrePersona(a.autorizador)
    : `${a.rol?.nombre}${a.empresa ? ` · ${a.empresa.clave}` : ""}`;

/** Detalle de la requisición: perfil, firmas, candidatos, notificación de alta y alta. */
const RequisicionDetallePage: React.FC = () => {
  const { id } = useParams();
  const navigate = useNavigate();
  const aviso = useAviso();
  const { puede } = usePermisos();
  const [cancelando, setCancelando] = useState(false);
  const [nuevoCandidato, setNuevoCandidato] = useState(false);
  const [cambio, setCambio] = useState<{ c: any; estatus: string } | null>(null);
  const [notificacion, setNotificacion] = useState<any | null>(null);
  const [alta, setAlta] = useState<any | null>(null);

  const {
    datos: r,
    cargando,
    error,
    recargar,
  } = useCarga<any>(() => fh.get("getRequisicionPorId", { id }), [id], null);
  if (!r) {
    return (
      <PaginaFH titulo="Requisición" cargando={cargando} error={error}>
        {cargando ? "Cargando..." : null}
      </PaginaFH>
    );
  }

  const enReclutamiento = r.estatus === "AUTORIZADA";
  const camposNotificacion: CampoFH[] = [
    {
      nombre: "fecha_inicio_labores",
      etiqueta: "Inicia labores el",
      tipo: "fecha",
      requerido: true,
      ancho: 6,
    },
    { nombre: "fecha_notificacion", etiqueta: "Fecha de la notificación", tipo: "fecha", ancho: 6 },
    {
      nombre: "sueldo_base",
      etiqueta: "Sueldo base mensual",
      tipo: "numero",
      requerido: true,
      ancho: 6,
    },
    { nombre: "compensacion", etiqueta: "Compensación fija", tipo: "numero", ancho: 6 },
    {
      nombre: "lugar_labores",
      etiqueta: "Lugar donde iniciará labores",
      ancho: 12,
      ayuda: "Si se deja vacío se usa el lugar de trabajo de la requisición",
    },
  ];
  const inicialesNotificacion = (c: any) => ({
    fecha_inicio_labores: c?.fecha_inicio_labores,
    fecha_notificacion: c?.fecha_notificacion || new Date().toISOString().slice(0, 10),
    sueldo_base: c?.sueldo_base ?? Number(r.sueldo_autorizado ?? r.sueldo_pretendido),
    compensacion: c?.compensacion,
    lugar_labores: c?.lugar_labores || r.lugar_trabajo,
  });
  const porDarDeAlta = r.candidatos.filter(
    (c: any) => c.estatus === "SELECCIONADO" && !c.id_colaborador
  );
  const pdf = (ruta: string, params: Record<string, any>) =>
    fh.descargar(ruta, params).catch(aviso.error);
  const contratados = r.candidatos.filter((c: any) => c.estatus === "CONTRATADO").length;
  const pasos = [
    { label: "Solicitada", fecha: r.created_at, hecho: true },
    ...r.autorizaciones.map((a: any) => ({
      label: `${a.estatus === "RECHAZADA" ? "Rechazó" : "Autoriza"}: ${quienAutoriza(a)}`,
      fecha: a.respondida_at,
      hecho: a.estatus === "AUTORIZADA",
      error: a.estatus === "RECHAZADA",
      comentario: a.comentario,
    })),
    {
      label: `Reclutamiento (${contratados}/${r.plazas} contratados)`,
      hecho: r.estatus === "CUBIERTA",
    },
  ];

  return (
    <PaginaFH
      titulo={`Requisición ${r.folio}`}
      cargando={cargando}
      error={error}
      subtitulo={
        <Box display="flex" alignItems="center" gap={1} mt={0.5} flexWrap="wrap">
          <Estatus valor={r.estatus === "AUTORIZADA" ? "EN_RECLUTAMIENTO" : r.estatus} />
          <span>
            {r.plazas} plaza{r.plazas === 1 ? "" : "s"} de {r.puesto?.nombre} · {r.area?.nombre} ·{" "}
            {r.empresa?.clave}
          </span>
        </Box>
      }
      acciones={
        <>
          <Button
            variant="outlined"
            startIcon={<Icon>picture_as_pdf</Icon>}
            onClick={() => pdf("pdfRequisicion", { id: r.id })}
          >
            Formato de requisición
          </Button>
          {r.puedo?.cancelar && ["POR_AUTORIZAR", "AUTORIZADA"].includes(r.estatus) && (
            <Button
              variant="outlined"
              startIcon={<Icon>block</Icon>}
              onClick={() => setCancelando(true)}
              color="error"
            >
              Cancelar
            </Button>
          )}
          <Button onClick={() => navigate(-1)} startIcon={<Icon>arrow_back</Icon>}>
            Regresar
          </Button>
        </>
      }
    >
      <LineaPasos pasos={pasos} />

      {r.estatus === "CANCELADA" && (
        <Alert severity="warning" sx={{ mb: 2 }}>
          Cancelada: {r.motivo_cancelacion}
        </Alert>
      )}

      <Typography variant="h6" mb={1}>
        Vacante
      </Typography>
      <Grid container spacing={2} mb={3}>
        <Dato etiqueta="Dirección">{r.area?.empresa_direccion?.direccion?.nombre}</Dato>
        <Dato etiqueta="Proyecto">{r.proyecto?.nombre}</Dato>
        <Dato etiqueta="Lugar de trabajo">{r.lugar_trabajo || r.ubicacion?.nombre}</Dato>
        <Dato etiqueta="Tipo de vacante">
          {r.tipo_vacante === "NUEVA"
            ? "Nueva creación"
            : `Sustitución de ${nombrePersona(r.sustituye)}`}
        </Dato>
        <Dato etiqueta="Temporalidad">
          {r.temporalidad.charAt(0) + r.temporalidad.slice(1).toLowerCase()}
          {r.duracion_meses ? ` (${r.duracion_meses} meses)` : ""}
        </Dato>
        <Dato etiqueta="Sueldo">
          Hasta {formatoMoneda(r.sueldo_pretendido)}
          {r.sueldo_autorizado !== null && (
            <b> · autorizado {formatoMoneda(r.sueldo_autorizado)}</b>
          )}
        </Dato>
        <Dato etiqueta="Fecha requerida">{formatoFecha(r.fecha_requerida)}</Dato>
        <Dato etiqueta="Reportará a">{r.jefe ? nombrePersona(r.jefe) : null}</Dato>
        <Dato etiqueta="Entrevistará">
          {r.entrevistador ? nombrePersona(r.entrevistador) : null}
        </Dato>
        <Dato etiqueta="Justificación" ancho={12}>
          {r.justificacion}
        </Dato>
      </Grid>

      <Typography variant="h6" mb={1}>
        Perfil del puesto
      </Typography>
      <Grid container spacing={2} mb={3}>
        <Dato etiqueta="Educación">{r.escolaridad?.nombre}</Dato>
        <Dato etiqueta="Especialidad">{r.especialidad}</Dato>
        <Dato etiqueta="Equipo de cómputo">{r.requiere_computo ? "Sí" : "No"}</Dato>
        <Dato etiqueta="Experiencia" ancho={6}>
          {r.experiencia}
        </Dato>
        <Dato etiqueta="Formación" ancho={6}>
          {r.formacion}
        </Dato>
        <Dato etiqueta="Habilidades" ancho={6}>
          {r.habilidades}
        </Dato>
        <Dato etiqueta="Funciones" ancho={6}>
          {r.funciones}
        </Dato>
        <Dato etiqueta="Actividades ocasionales" ancho={6}>
          {r.actividades_ocasionales}
        </Dato>
        <Dato etiqueta="Características especiales" ancho={6}>
          {r.caracteristicas_especiales}
        </Dato>
      </Grid>

      {["AUTORIZADA", "CUBIERTA"].includes(r.estatus) && (
        <>
          <Box display="flex" justifyContent="space-between" alignItems="center" mb={1}>
            <Box>
              <Typography variant="h6">Candidatos</Typography>
              <Typography variant="body2" color="text.secondary">
                Factor Humano registra candidatos; quien solicitó entrevista y selecciona; Factor
                Humano captura la notificación de alta y da de alta.
              </Typography>
            </Box>
            {r.puedo?.atender && enReclutamiento && (
              <Button
                variant="contained"
                sx={estiloBotonPrincipal}
                startIcon={<Icon>person_add</Icon>}
                onClick={() => setNuevoCandidato(true)}
              >
                Agregar candidato
              </Button>
            )}
          </Box>
          {r.puedo?.atender && enReclutamiento && porDarDeAlta.length > 0 && (
            <Alert
              severity="success"
              sx={{ mb: 2 }}
              action={
                puede("colaboradores.crear") && (
                  <Button color="inherit" size="small" onClick={() => setAlta(porDarDeAlta[0])}>
                    Dar de alta
                  </Button>
                )
              }
            >
              <b>{porDarDeAlta.map((c: any) => c.nombre_completo).join(", ")}</b>{" "}
              {porDarDeAlta.length === 1 ? "fue seleccionado(a)" : "fueron seleccionados"} por quien
              solicitó la requisición. Falta darlo de alta.
            </Alert>
          )}
          <TablaFH
            denso
            filas={r.candidatos}
            vacio="Aún no hay candidatos."
            columnas={[
              { campo: "nombre_completo", titulo: "Candidato" },
              {
                campo: "contacto",
                titulo: "Contacto",
                render: (c: any) => [c.correo, c.telefono].filter(Boolean).join(" · ") || "—",
              },
              {
                campo: "fecha_entrevista",
                titulo: "Entrevista",
                render: (c: any) =>
                  c.fecha_entrevista ? c.fecha_entrevista.replace(/-/g, "/") : "—",
              },
              {
                campo: "estatus",
                titulo: "Estatus",
                render: (c: any) => <Estatus valor={c.estatus} />,
              },
              {
                campo: "alta",
                titulo: "Alta",
                render: (c: any) =>
                  c.fecha_inicio_labores
                    ? `Inicia ${formatoFecha(c.fecha_inicio_labores)} · ${formatoMoneda(
                        c.sueldo_base
                      )}`
                    : "—",
              },
              { campo: "comentario", titulo: "Comentario" },
            ]}
            acciones={(c: any) => (
              <>
                {c.tiene_cv && (
                  <Tooltip title="Descargar CV">
                    <IconButton
                      size="small"
                      onClick={() => pdf("descargarCvCandidato", { id: c.id })}
                    >
                      <Icon>description</Icon>
                    </IconButton>
                  </Tooltip>
                )}
                {enReclutamiento && !c.id_colaborador && (
                  <>
                    {r.puedo?.atender && c.estatus === "REGISTRADO" && (
                      <Tooltip title="Enviar a entrevista">
                        <IconButton
                          size="small"
                          onClick={() => setCambio({ c, estatus: "EN_ENTREVISTA" })}
                        >
                          <Icon>event</Icon>
                        </IconButton>
                      </Tooltip>
                    )}
                    {r.puedo?.seleccionar &&
                      ["REGISTRADO", "EN_ENTREVISTA"].includes(c.estatus) && (
                        <>
                          <Tooltip title="Seleccionar">
                            <IconButton
                              size="small"
                              sx={{ color: "#2e7d32" }}
                              onClick={() => setCambio({ c, estatus: "SELECCIONADO" })}
                            >
                              <Icon>how_to_reg</Icon>
                            </IconButton>
                          </Tooltip>
                          <Tooltip title="Descartar">
                            <IconButton
                              size="small"
                              onClick={() => setCambio({ c, estatus: "DESCARTADO" })}
                            >
                              <Icon>person_remove</Icon>
                            </IconButton>
                          </Tooltip>
                        </>
                      )}
                    {r.puedo?.atender && c.estatus === "SELECCIONADO" && (
                      <>
                        <Tooltip title="Notificación de alta">
                          <IconButton size="small" onClick={() => setNotificacion(c)}>
                            <Icon>edit_note</Icon>
                          </IconButton>
                        </Tooltip>
                        {puede("colaboradores.crear") && (
                          <Button
                            size="small"
                            variant="contained"
                            startIcon={<Icon>person_add_alt_1</Icon>}
                            onClick={() => setAlta(c)}
                            sx={{ ml: 0.5, whiteSpace: "nowrap" }}
                          >
                            Dar de alta
                          </Button>
                        )}
                      </>
                    )}
                  </>
                )}
                {c.fecha_inicio_labores && (
                  <Tooltip title="Notificación de alta (PDF)">
                    <IconButton
                      size="small"
                      onClick={() => pdf("pdfNotificacionAlta", { id: c.id })}
                    >
                      <Icon>picture_as_pdf</Icon>
                    </IconButton>
                  </Tooltip>
                )}
                {c.id_colaborador && (
                  <Tooltip title="Ver expediente">
                    <IconButton
                      size="small"
                      onClick={() => navigate(`/fh/colaboradores/${c.id_colaborador}`)}
                    >
                      <Icon>badge</Icon>
                    </IconButton>
                  </Tooltip>
                )}
              </>
            )}
          />
        </>
      )}

      <ModalFormulario
        abierto={nuevoCandidato}
        titulo="Agregar candidato"
        campos={[
          { nombre: "nombre", etiqueta: "Nombre", requerido: true, ancho: 4 },
          { nombre: "apellido_paterno", etiqueta: "Apellido paterno", requerido: true, ancho: 4 },
          { nombre: "apellido_materno", etiqueta: "Apellido materno", ancho: 4 },
          { nombre: "correo", etiqueta: "Correo", tipo: "correo", ancho: 6 },
          { nombre: "telefono", etiqueta: "Teléfono", ancho: 6 },
          { nombre: "curp", etiqueta: "CURP", mayusculas: true, ancho: 6 },
          { nombre: "fecha_entrevista", etiqueta: "Fecha de entrevista", tipo: "fecha", ancho: 6 },
          {
            nombre: "cv",
            etiqueta: "Adjuntar CV",
            tipo: "archivo",
            aceptar: ".pdf,.doc,.docx",
            ayuda: "PDF o Word",
            ancho: 6,
          },
          { nombre: "comentario", etiqueta: "Comentario", tipo: "area_texto", ancho: 12 },
        ]}
        onCerrar={() => setNuevoCandidato(false)}
        onGuardar={async (v) => {
          await fh.upload("createCandidato", { ...v, id_requisicion: r.id });
          aviso.exito("Candidato registrado.");
          recargar();
        }}
      />

      <Confirmar
        abierto={!!cambio}
        titulo={
          cambio?.estatus === "SELECCIONADO"
            ? "Seleccionar candidato"
            : cambio?.estatus === "DESCARTADO"
            ? "Descartar candidato"
            : "Enviar a entrevista"
        }
        mensaje={
          cambio?.estatus === "SELECCIONADO"
            ? `${cambio?.c.nombre_completo} quedará seleccionado y se avisará a Factor Humano para la notificación de alta.`
            : `${cambio?.c.nombre_completo}`
        }
        pedirMotivo="opcional"
        peligro={cambio?.estatus === "DESCARTADO"}
        textoConfirmar="Confirmar"
        onCerrar={() => setCambio(null)}
        onConfirmar={async (comentario) => {
          await fh.put("cambiarEstatusCandidato", {
            id: cambio!.c.id,
            estatus: cambio!.estatus,
            comentario: comentario || null,
          });
          aviso.exito("Candidato actualizado.");
          recargar();
        }}
      />

      <ModalFormulario
        abierto={!!notificacion}
        titulo={`Notificación de alta · ${notificacion?.nombre_completo || ""}`}
        descripcion={
          <Typography variant="body2" color="text.secondary">
            Formato SC-FO-DAF-03. El sueldo autorizado de la requisición es{" "}
            {formatoMoneda(r.sueldo_autorizado ?? r.sueldo_pretendido)}.
          </Typography>
        }
        campos={camposNotificacion}
        iniciales={inicialesNotificacion(notificacion)}
        onCerrar={() => setNotificacion(null)}
        onGuardar={async (v) => {
          await fh.put("guardarNotificacionAlta", { ...v, id: notificacion.id });
          aviso.exito("Notificación de alta guardada; ya puedes descargar el PDF.");
          recargar();
        }}
      />

      <ModalFormulario
        abierto={!!alta}
        titulo={`Dar de alta · ${alta?.nombre_completo || ""}`}
        descripcion={
          <Alert severity="info">
            Con estos datos se genera la notificación de alta (SC-FO-DAF-03) y se crea su expediente
            en borrador con el área, puesto, proyecto y jefe de la requisición. Después completa sus
            datos y actívalo: al activarlo, la plaza cuenta como cubierta.
          </Alert>
        }
        campos={camposNotificacion}
        iniciales={inicialesNotificacion(alta)}
        textoGuardar="Dar de alta"
        onCerrar={() => setAlta(null)}
        onGuardar={async (v) => {
          const c: any = await fh.post("altaDesdeCandidato", { ...v, id: alta.id });
          aviso.exito("Expediente creado en borrador. Complétalo y actívalo.");
          navigate(`/fh/colaboradores/${c.id}`);
        }}
      />

      <Confirmar
        abierto={cancelando}
        titulo={`Cancelar requisición ${r.folio}`}
        mensaje="Se cancelan las autorizaciones pendientes. Los candidatos quedan en el historial."
        pedirMotivo="obligatorio"
        peligro
        textoConfirmar="Cancelar requisición"
        onCerrar={() => setCancelando(false)}
        onConfirmar={async (motivo) => {
          await fh.put("cancelarRequisicion", { id: r.id, motivo });
          aviso.exito("Requisición cancelada.");
          recargar();
        }}
      />
    </PaginaFH>
  );
};

export default RequisicionDetallePage;
