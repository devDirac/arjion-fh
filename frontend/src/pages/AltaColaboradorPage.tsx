import React, { useState } from "react";
import { useNavigate } from "react-router-dom";
import {
  Alert,
  Box,
  Button,
  Divider,
  Grid,
  Icon,
  Step,
  StepLabel,
  Stepper,
  Typography,
} from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import { Formulario, useFormulario } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import DomicilioForm from "components/FH/DomicilioForm";
import {
  camposContacto,
  camposEscolaridad,
  camposLaborales,
  camposPersonales,
  datosParaApi,
} from "components/FH/camposColaborador";
import { erroresCampos, fh, mensajeError } from "actions/fhApi";
import { CampoFH } from "components/FH/Formulario";

const campoProyecto: CampoFH = {
  nombre: "id_proyecto_principal",
  etiqueta: "Proyecto principal",
  tipo: "catalogo",
  catalogo: "proyectos",
  ancho: 6,
  ayuda:
    "Proyecto donde vive el colaborador (100%). Los adicionales se agregan desde el expediente.",
};

const pasos: { titulo: string; campos: CampoFH[]; domicilio?: boolean }[] = [
  { titulo: "Datos personales", campos: [...camposPersonales, ...camposContacto] },
  { titulo: "Adscripción y puesto", campos: [...camposLaborales, campoProyecto] },
  { titulo: "Escolaridad y domicilio", campos: camposEscolaridad, domicilio: true },
  { titulo: "Confirmar", campos: [] },
];

const REQUISITOS_ACTIVAR = [
  ["id_area", "Área"],
  ["id_puesto", "Puesto"],
  ["fecha_ingreso", "Fecha de ingreso"],
  ["id_proyecto_principal", "Proyecto principal"],
];

/** Alta por pasos. Se puede guardar como borrador con solo el nombre y completarlo después. */
const AltaColaboradorPage: React.FC = () => {
  const navigate = useNavigate();
  const aviso = useAviso();
  const [paso, setPaso] = useState(0);
  const { valores, errores, setErrores, cambiar } = useFormulario({});
  const [domicilio, setDomicilio] = useState<Record<string, any>>({});
  const [guardando, setGuardando] = useState(false);
  const [errorGeneral, setErrorGeneral] = useState("");

  const faltanParaActivar = REQUISITOS_ACTIVAR.filter(([c]) => !valores[c]).map(([, e]) => e);
  const puedeAvanzar = !!valores.nombre && !!valores.apellido_paterno;

  const guardar = async (activar: boolean) => {
    setGuardando(true);
    setErrorGeneral("");
    try {
      const c: any = await fh.post("createColaborador", {
        ...datosParaApi(valores),
        id_proyecto_principal: valores.id_proyecto_principal,
        domicilio: Object.keys(domicilio).length ? domicilio : undefined,
        activar,
      });
      aviso.exito(
        activar
          ? "Colaborador registrado y activo."
          : "Borrador guardado. Puedes completarlo desde su expediente."
      );
      navigate(`/fh/colaboradores/${c.id}`);
    } catch (e) {
      const porCampo = erroresCampos(e);
      setErrores(porCampo);
      if (Object.keys(porCampo).length) {
        const primero = Object.keys(porCampo)[0];
        const enPaso = pasos.findIndex(
          (p) =>
            p.campos.some((c) => c.nombre === primero) ||
            (p.domicilio && primero.startsWith("domicilio"))
        );
        if (enPaso >= 0) setPaso(enPaso);
        setErrorGeneral("Hay datos por corregir.");
      } else {
        setErrorGeneral(mensajeError(e));
      }
    } finally {
      setGuardando(false);
    }
  };

  const actual = pasos[paso];

  return (
    <PaginaFH
      titulo="Registrar colaborador"
      subtitulo="Solo nombre y apellido son obligatorios para guardar un borrador."
    >
      <Stepper
        activeStep={paso}
        alternativeLabel
        sx={{
          mb: 3,
          background: "transparent",
          boxShadow: "none",
          "& .MuiStepLabel-label": { color: "text.secondary", fontWeight: 500, fontSize: 13 },
          "& .MuiStepLabel-label.Mui-active": { color: "primary.main", fontWeight: 700 },
          "& .MuiStepLabel-label.Mui-completed": { color: "text.primary" },
        }}
      >
        {pasos.map((p, i) => (
          <Step key={p.titulo} completed={i < paso}>
            <StepLabel
              onClick={() => puedeAvanzar && setPaso(i)}
              sx={{ cursor: puedeAvanzar ? "pointer" : "default" }}
            >
              {p.titulo}
            </StepLabel>
          </Step>
        ))}
      </Stepper>

      {errorGeneral && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {errorGeneral}
        </Alert>
      )}

      {actual.campos.length > 0 && (
        <Formulario campos={actual.campos} valores={valores} errores={errores} onCambio={cambiar} />
      )}

      {actual.domicilio && (
        <Box mt={3}>
          <Typography variant="h6" mb={1}>
            Domicilio y contacto de emergencia
          </Typography>
          <DomicilioForm valores={domicilio} errores={errores} onCambio={setDomicilio} />
        </Box>
      )}

      {paso === pasos.length - 1 && (
        <Box>
          <Typography variant="h6">
            {[valores.nombre, valores.apellido_paterno, valores.apellido_materno]
              .filter(Boolean)
              .join(" ")}
          </Typography>
          <Typography variant="body2" color="text.secondary" mb={2}>
            {valores.correo || "Sin correo institucional"}
          </Typography>
          {faltanParaActivar.length ? (
            <Alert severity="info">
              Para activarlo falta: <b>{faltanParaActivar.join(", ")}</b>. Puedes guardarlo como
              borrador y completarlo después.
            </Alert>
          ) : (
            <Alert severity="success">
              Tiene lo necesario para quedar activo. El resto del expediente (documentos, CV,
              horario) se completa desde su expediente.
            </Alert>
          )}
        </Box>
      )}

      <Divider sx={{ my: 3 }} />
      <Grid container justifyContent="space-between" spacing={1}>
        <Grid item>
          <Button
            disabled={paso === 0 || guardando}
            onClick={() => setPaso(paso - 1)}
            startIcon={<Icon>arrow_back</Icon>}
          >
            Anterior
          </Button>
        </Grid>
        <Grid item display="flex" gap={1}>
          <Button
            variant="outlined"
            disabled={!puedeAvanzar || guardando}
            onClick={() => guardar(false)}
          >
            Guardar borrador
          </Button>
          {paso < pasos.length - 1 ? (
            <Button
              variant="contained"
              sx={estiloBotonPrincipal}
              disabled={!puedeAvanzar}
              onClick={() => setPaso(paso + 1)}
              endIcon={<Icon>arrow_forward</Icon>}
            >
              Siguiente
            </Button>
          ) : (
            <Button
              variant="contained"
              sx={estiloBotonPrincipal}
              disabled={guardando || faltanParaActivar.length > 0}
              onClick={() => guardar(true)}
            >
              Guardar y activar
            </Button>
          )}
        </Grid>
      </Grid>
    </PaginaFH>
  );
};

export default AltaColaboradorPage;
