import React, { useState } from "react";
import { useNavigate } from "react-router-dom";
import { Alert, Box, Button, CircularProgress, Divider, Icon, Typography } from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import { CampoFH, Formulario, useFormulario } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import { usePermisos } from "hooks/useSesion";
import { erroresCampos, fh, mensajeError } from "actions/fhApi";

/** Solo Factor Humano (alcance TODO) elige el área; el director solicita siempre para su propia área. */
const campoArea: CampoFH = {
  nombre: "id_area",
  etiqueta: "Área de la vacante",
  tipo: "area",
  requerido: true,
  ancho: 12,
};

const vacante: CampoFH[] = [
  {
    nombre: "id_puesto",
    etiqueta: "Puesto",
    tipo: "catalogo",
    catalogo: "puestos",
    requerido: true,
    ancho: 6,
  },
  { nombre: "plazas", etiqueta: "Número de plazas", tipo: "numero", requerido: true, ancho: 3 },
  {
    nombre: "tipo_vacante",
    etiqueta: "Tipo de vacante",
    tipo: "select",
    requerido: true,
    ancho: 3,
    opciones: [
      { valor: "NUEVA", etiqueta: "Nueva creación" },
      { valor: "SUSTITUCION", etiqueta: "Sustitución" },
    ],
  },
  {
    nombre: "id_colaborador_sustituye",
    etiqueta: "Sustituye a",
    tipo: "colaborador",
    requerido: true,
    ancho: 6,
    visible: (v) => v.tipo_vacante === "SUSTITUCION",
  },
  {
    nombre: "temporalidad",
    etiqueta: "Temporalidad",
    tipo: "select",
    requerido: true,
    ancho: 3,
    opciones: [
      { valor: "INDETERMINADO", etiqueta: "Tiempo indeterminado" },
      { valor: "DETERMINADO", etiqueta: "Tiempo determinado" },
      { valor: "PROYECTO", etiqueta: "Por proyecto" },
    ],
  },
  {
    nombre: "duracion_meses",
    etiqueta: "Duración (meses)",
    tipo: "numero",
    ancho: 3,
    visible: (v) => v.temporalidad && v.temporalidad !== "INDETERMINADO",
  },
  {
    nombre: "id_proyecto",
    etiqueta: "Proyecto",
    tipo: "catalogo",
    catalogo: "proyectos",
    ancho: 6,
  },
  {
    nombre: "lugar_trabajo",
    etiqueta: "Lugar de trabajo",
    ancho: 6,
    ayuda: "Dirección u oficina donde trabajará",
  },
  {
    nombre: "sueldo_pretendido",
    etiqueta: "Sueldo mensual hasta",
    tipo: "numero",
    requerido: true,
    ancho: 3,
  },
  { nombre: "fecha_requerida", etiqueta: "Fecha requerida", tipo: "fecha", ancho: 3 },
  {
    nombre: "justificacion",
    etiqueta: "Justificación",
    tipo: "area_texto",
    requerido: true,
    ancho: 12,
  },
];

const perfil: CampoFH[] = [
  {
    nombre: "id_escolaridad",
    etiqueta: "Educación",
    tipo: "catalogo",
    catalogo: "escolaridades",
    ancho: 6,
  },
  { nombre: "especialidad", etiqueta: "Especialidad solicitada", ancho: 6 },
  { nombre: "experiencia", etiqueta: "Experiencia", tipo: "area_texto", ancho: 6 },
  { nombre: "formacion", etiqueta: "Formación", tipo: "area_texto", ancho: 6 },
  { nombre: "habilidades", etiqueta: "Habilidades", tipo: "area_texto", ancho: 12 },
  {
    nombre: "funciones",
    etiqueta: "Funciones que desarrollará",
    tipo: "area_texto",
    requerido: true,
    ancho: 12,
  },
  {
    nombre: "actividades_ocasionales",
    etiqueta: "Actividades ocasionales",
    tipo: "area_texto",
    ancho: 6,
  },
  {
    nombre: "caracteristicas_especiales",
    etiqueta: "Características especiales del puesto",
    tipo: "area_texto",
    ancho: 6,
  },
  { nombre: "id_jefe", etiqueta: "Reportará a", tipo: "colaborador", ancho: 6 },
  { nombre: "id_entrevistador", etiqueta: "Entrevistará", tipo: "colaborador", ancho: 6 },
  {
    nombre: "requiere_computo",
    etiqueta: "Requiere equipo de cómputo",
    tipo: "booleano",
    ancho: 12,
  },
];

/** Formato de requisición (SC-FO-DAF-02): vacante y perfil del puesto. */
const RequisicionNuevaPage: React.FC = () => {
  const navigate = useNavigate();
  const aviso = useAviso();
  const { alcance, usuario } = usePermisos();
  const eligeArea = alcance("requisiciones.solicitar") === "TODO";
  const { valores, errores, setErrores, cambiar } = useFormulario({
    plazas: 1,
    tipo_vacante: "NUEVA",
    temporalidad: "INDETERMINADO",
    requiere_computo: false,
  });
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState("");

  const guardar = async () => {
    setGuardando(true);
    setError("");
    try {
      const r: any = await fh.post("createRequisicion", valores);
      aviso.exito(
        r.estatus === "AUTORIZADA"
          ? `Requisición ${r.folio} autorizada; pasa a Factor Humano.`
          : `Requisición ${r.folio} enviada a autorización.`
      );
      navigate(`/fh/requisiciones/${r.id}`, { replace: true });
    } catch (e) {
      const porCampo = erroresCampos(e);
      setErrores(porCampo);
      setError(Object.keys(porCampo).length ? "Revisa los campos marcados." : mensajeError(e));
    } finally {
      setGuardando(false);
    }
  };

  return (
    <PaginaFH
      titulo="Nueva requisición de personal"
      subtitulo="Al enviarla se pide la autorización del director del área y de la Dirección General."
      acciones={
        <Button onClick={() => navigate(-1)} startIcon={<Icon>arrow_back</Icon>}>
          Regresar
        </Button>
      }
    >
      {error && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {error}
        </Alert>
      )}
      <Typography variant="h6" mb={1.5}>
        Vacante
      </Typography>
      {eligeArea ? (
        <Box mb={2}>
          <Formulario campos={[campoArea]} valores={valores} errores={errores} onCambio={cambiar} />
        </Box>
      ) : (
        <Box
          sx={{
            display: "flex",
            alignItems: "center",
            gap: 1.5,
            p: 1.5,
            mb: 2.5,
            borderRadius: 2,
            border: "1px solid",
            borderColor: "divider",
            bgcolor: "#F8FAFC",
          }}
        >
          <Icon color="primary">apartment</Icon>
          <Box>
            <Typography variant="caption" color="text.secondary">
              Área de la vacante (tu área; no se puede cambiar)
            </Typography>
            <Typography variant="body2" fontWeight={600}>
              {[usuario?.area, usuario?.direccion, usuario?.empresa].filter(Boolean).join(" · ") ||
                "Sin área asignada"}
            </Typography>
          </Box>
        </Box>
      )}
      <Formulario campos={vacante} valores={valores} errores={errores} onCambio={cambiar} />
      <Divider sx={{ my: 3 }} />
      <Typography variant="h6" mb={1}>
        Perfil del puesto
      </Typography>
      <Formulario campos={perfil} valores={valores} errores={errores} onCambio={cambiar} />
      <Box display="flex" justifyContent="flex-end" mt={3}>
        <Button
          variant="contained"
          sx={estiloBotonPrincipal}
          onClick={guardar}
          disabled={guardando}
          startIcon={guardando ? <CircularProgress size={16} color="inherit" /> : <Icon>send</Icon>}
        >
          Enviar a autorización
        </Button>
      </Box>
    </PaginaFH>
  );
};

export default RequisicionNuevaPage;
