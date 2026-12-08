import React, { useState } from "react";
import { useNavigate, useParams, useSearchParams } from "react-router-dom";
import { Alert, Box, Button, Icon, Tab, Tabs, Tooltip, Typography } from "@mui/material";
import PaginaFH, { BarraAvance, estiloBotonPrincipal } from "components/FH/PaginaFH";
import { Confirmar, Estatus, ModalFormulario } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import SolicitarTransferencia from "components/FH/SolicitarTransferencia";
import { EditarFoto } from "components/FH/FotoColaborador";
import {
  PestanaBitacora,
  PestanaCursosVacunas,
  PestanaCV,
  PestanaDocumentos,
  PestanaGeneral,
  PestanaHorario,
  PestanaIncidencias,
  PestanaJerarquia,
  PestanaProyectos,
  PestanaSueldo,
} from "components/FH/expediente/Pestanas";
import { AccesoNuevo, DialogoCredenciales } from "components/FH/Acceso";
import { fh } from "actions/fhApi";
import { useCarga } from "hooks/useFh";
import { usePermisos } from "hooks/useSesion";
import { Colaborador } from "types/fh";

/** Expediente del colaborador (sustituye las acciones por empleado de Arjion: editar, cursos, horario, vacunas, HO, vacaciones...). */
const ExpedientePage: React.FC = () => {
  const { id } = useParams();
  const navigate = useNavigate();
  const aviso = useAviso();
  const { puede, usuario } = usePermisos();
  const [params] = useSearchParams();
  const [pestana, setPestana] = useState(params.get("tab") || "general");
  const [baja, setBaja] = useState(false);
  const [activando, setActivando] = useState(false);
  const [transfiriendo, setTransfiriendo] = useState(false);
  const [accesoNuevo, setAccesoNuevo] = useState<AccesoNuevo | null>(null);
  // Abre la edición de datos generales (para completar un borrador)
  const [pedirEdicion, setPedirEdicion] = useState(0);

  const {
    datos: c,
    cargando,
    error,
    recargar,
  } = useCarga<Colaborador | null>(() => fh.get("getColaboradorPorId", { id }), [id], null);

  if (!c) {
    return (
      <PaginaFH titulo="Expediente" cargando={cargando} error={error}>
        {cargando ? "Cargando..." : null}
      </PaginaFH>
    );
  }

  const editable = puede("expediente.editar");
  const avance = c.avance_expediente;
  const esPropio = usuario?.id === c.id;
  // Autoservicio: cada colaborador captura su propio CV y cursos (permiso cv.editar)
  const editableCV = editable || (esPropio && puede("cv.editar"));

  const pestanas = [
    { key: "general", label: "Datos generales", icon: "person" },
    { key: "documentos", label: "Documentos", icon: "description" },
    { key: "proyectos", label: "Proyectos", icon: "work" },
    // Solo para quien ve los datos sensibles de la persona (la API los manda solo entonces)
    { key: "sueldo", label: "Sueldo", icon: "payments", ver: "sueldo_contrato" in c },
    { key: "incidencias", label: "Incidencias", icon: "event_busy", ver: puede("incidencias.ver") },
    { key: "cv", label: "CV", icon: "school" },
    { key: "cursos", label: "Cursos y vacunas", icon: "vaccines" },
    { key: "horario", label: "Horario", icon: "schedule" },
    { key: "jerarquia", label: "Jerarquía", icon: "account_tree" },
    { key: "bitacora", label: "Bitácora", icon: "history", ver: puede("bitacora.ver") },
  ].filter((p) => p.ver !== false);

  // Foto: Factor Humano o el propio colaborador (autoservicio)
  const editableFoto = editable || (esPropio && puede("cv.editar"));
  // Vacaciones: cualquiera con equipo a su cargo (la API valida que sea su equipo); el resto, el director del área
  const puedeRegistrarIncidencias = puede("incidencias.registrar", "incidencias.equipo");
  const solicitudEmpleo = async () => {
    try {
      await fh.descargar("pdfSolicitudEmpleo", { id_colaborador: c.id });
    } catch (e) {
      aviso.error(e);
    }
  };

  return (
    <PaginaFH
      titulo={c.nombre_completo}
      cargando={cargando}
      error={error}
      subtitulo={
        <Box display="flex" alignItems="center" gap={1} flexWrap="wrap" mt={0.5}>
          <Estatus valor={c.estatus} />
          <span>
            {[
              c.puesto?.nombre,
              c.area?.nombre,
              c.area?.empresa_direccion?.direccion?.nombre,
              c.empresa?.clave,
            ]
              .filter(Boolean)
              .join(" · ")}
          </span>
          {c.no_control && <span>· No. control {c.no_control}</span>}
        </Box>
      }
      acciones={
        <>
          {c.estatus === "BORRADOR" && puede("colaboradores.editar") && (
            <Button
              variant="contained"
              sx={estiloBotonPrincipal}
              startIcon={<Icon>check</Icon>}
              onClick={() => setActivando(true)}
            >
              Activar
            </Button>
          )}
          {c.estatus === "ACTIVO" && puede("transferencias.solicitar") && !esPropio && (
            <Button
              variant="outlined"
              startIcon={<Icon>move_up</Icon>}
              onClick={() => setTransfiriendo(true)}
            >
              Solicitar transferencia
            </Button>
          )}
          {c.estatus !== "BAJA" && puede("colaboradores.baja") && !esPropio && (
            <Button
              variant="outlined"
              startIcon={<Icon>person_off</Icon>}
              onClick={() => setBaja(true)}
              color="error"
            >
              Dar de baja
            </Button>
          )}
          {(puede("documentos.descargar") || esPropio) && (
            <Tooltip
              describeChild
              title="Formato con los datos del expediente (datos personales, escolaridad, experiencia, cursos)"
            >
              <Button
                variant="outlined"
                startIcon={<Icon>picture_as_pdf</Icon>}
                onClick={solicitudEmpleo}
              >
                Solicitud de empleo
              </Button>
            </Tooltip>
          )}
          <Button onClick={() => navigate(-1)} startIcon={<Icon>arrow_back</Icon>}>
            Regresar
          </Button>
        </>
      }
    >
      <Box display="flex" alignItems="center" gap={2} mb={2} flexWrap="wrap">
        <EditarFoto
          id={c.id}
          nombre={c.nombre_completo}
          tieneFoto={!!c.tiene_foto}
          editable={editableFoto && c.estatus !== "BAJA"}
          onCambio={recargar}
        />
        {avance && (
          <Box flexGrow={1} minWidth={240}>
            <Typography variant="body2">
              Expediente completo al <b>{avance.porcentaje}%</b>
            </Typography>
            <BarraAvance valor={avance.porcentaje} />
            {(avance.documentos_faltantes.length > 0 || avance.datos_faltantes.length > 0) && (
              <Tooltip
                title={[...avance.datos_faltantes, ...avance.documentos_faltantes].join(", ")}
              >
                <Typography variant="caption" color="text.secondary" sx={{ cursor: "help" }}>
                  Faltan {avance.datos_faltantes.length} datos y{" "}
                  {avance.documentos_faltantes.length} documentos obligatorios
                </Typography>
              </Tooltip>
            )}
          </Box>
        )}
      </Box>

      {c.estatus === "BORRADOR" && avance?.faltantes_para_activar?.length ? (
        <Alert
          severity="warning"
          sx={{ mb: 2, alignItems: "center" }}
          action={
            puede("colaboradores.editar") && (
              <Button
                color="inherit"
                size="small"
                variant="outlined"
                startIcon={<Icon>edit</Icon>}
                onClick={() => {
                  setPestana("general");
                  setPedirEdicion((n) => n + 1);
                }}
              >
                Completar datos
              </Button>
            )
          }
        >
          Borrador. Para activarlo falta: <b>{avance.faltantes_para_activar.join(", ")}</b>.
        </Alert>
      ) : null}

      <Tabs
        value={pestana}
        onChange={(_, v) => setPestana(v)}
        variant="scrollable"
        scrollButtons="auto"
        sx={{ mb: 2 }}
      >
        {pestanas.map((p) => (
          <Tab
            key={p.key}
            value={p.key}
            label={p.label}
            icon={<Icon fontSize="small">{p.icon}</Icon>}
            iconPosition="start"
          />
        ))}
      </Tabs>

      {pestana === "general" && (
        <PestanaGeneral
          c={c}
          editable={puede("colaboradores.editar")}
          onCambio={recargar}
          puedeRoles={puede("seguridad.administrar")}
          pedirEdicion={pedirEdicion}
        />
      )}
      {pestana === "documentos" && (
        <PestanaDocumentos
          c={c}
          editable={editable}
          puedeDescargar={puede("documentos.descargar") || esPropio}
          puedeValidar={puede("documentos.validar")}
          onCambio={recargar}
        />
      )}
      {pestana === "proyectos" && (
        <PestanaProyectos c={c} editable={puede("asignaciones.editar")} onCambio={recargar} />
      )}
      {pestana === "sueldo" && <PestanaSueldo c={c} editable={editable} onCambio={recargar} />}
      {pestana === "incidencias" && (
        <PestanaIncidencias
          c={c}
          editable={editable}
          puedeRegistrar={puedeRegistrarIncidencias}
          onCambio={recargar}
        />
      )}
      {pestana === "cv" && (
        <>
          {esPropio && !editable && editableCV && (
            <Alert severity="info" sx={{ mb: 2 }}>
              Mantén tu CV al día: lo que agregues queda en tu expediente de inmediato y Factor
              Humano lo ve en la bitácora.
            </Alert>
          )}
          <PestanaCV
            c={c}
            editable={editableCV}
            puedeDescargar={puede("documentos.descargar") || esPropio}
            onCambio={recargar}
          />
        </>
      )}
      {pestana === "cursos" && (
        <PestanaCursosVacunas
          c={c}
          editable={editableCV}
          puedeDescargar={puede("documentos.descargar") || esPropio}
          editableVacunas={editable}
          onCambio={recargar}
        />
      )}
      {pestana === "horario" && <PestanaHorario c={c} editable={editable} onCambio={recargar} />}
      {pestana === "jerarquia" && <PestanaJerarquia c={c} />}
      {pestana === "bitacora" && <PestanaBitacora c={c} />}

      <Confirmar
        abierto={activando}
        titulo="Activar colaborador"
        mensaje={`${c.nombre_completo} quedará activo en el padrón.${
          c.acceso && !c.acceso.tiene_password && !c.acceso.entra_por_arjion
            ? " Se le generará su usuario y una contraseña temporal para entrar al sistema."
            : ""
        }`}
        textoConfirmar="Activar"
        onCerrar={() => setActivando(false)}
        onConfirmar={async () => {
          const r = await fh.put<Colaborador>("activarColaborador", { id: c.id });
          aviso.exito("Colaborador activo.");
          if (r.acceso_nuevo) setAccesoNuevo(r.acceso_nuevo);
          recargar();
        }}
      />

      <DialogoCredenciales
        acceso={accesoNuevo}
        nombre={c.nombre_completo}
        onCerrar={() => setAccesoNuevo(null)}
      />

      <ModalFormulario
        abierto={baja}
        titulo={`Baja de ${c.nombre_completo}`}
        descripcion={
          <Alert severity="warning">
            No se borra información: se cierran sus asignaciones, se cancelan transferencias en
            curso y se cierran sus sesiones.
            {(c.subordinados_directos || 0) > 0 &&
              ` Tiene ${c.subordinados_directos} subordinado(s) directo(s): indica a quién reportarán.`}
          </Alert>
        }
        campos={[
          {
            nombre: "fecha_baja",
            etiqueta: "Fecha de baja",
            tipo: "fecha",
            requerido: true,
            ancho: 6,
          },
          {
            nombre: "id_motivo_baja",
            etiqueta: "Motivo",
            tipo: "catalogo",
            catalogo: "motivos-baja",
            requerido: true,
            ancho: 6,
          },
          {
            nombre: "fecha_fin_relacion",
            etiqueta: "Fin de relación laboral",
            tipo: "fecha",
            ancho: 6,
            ayuda: "Si es distinta a la fecha de baja",
          },
          ...((c.subordinados_directos || 0) > 0
            ? [
                {
                  nombre: "id_jefe_reemplazo",
                  etiqueta: "Su equipo reportará a",
                  tipo: "colaborador" as const,
                  requerido: true,
                  ancho: 6 as const,
                },
              ]
            : []),
          { nombre: "rotacion", etiqueta: "Cuenta como rotación", tipo: "booleano", ancho: 6 },
          { nombre: "recontratable", etiqueta: "Recontratable", tipo: "booleano", ancho: 6 },
          { nombre: "comentario_baja", etiqueta: "Comentario", tipo: "area_texto", ancho: 12 },
        ]}
        iniciales={{ fecha_baja: new Date().toISOString().slice(0, 10) }}
        textoGuardar="Dar de baja"
        onCerrar={() => setBaja(false)}
        onGuardar={async (v) => {
          await fh.put("bajaColaborador", { ...v, id: c.id });
          aviso.exito("Baja registrada.");
          recargar();
        }}
      />

      <SolicitarTransferencia
        abierto={transfiriendo}
        colaborador={c}
        onCerrar={() => setTransfiriendo(false)}
        onHecho={recargar}
      />
    </PaginaFH>
  );
};

export default ExpedientePage;
