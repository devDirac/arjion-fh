import React, { useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Icon,
  IconButton,
  Tooltip,
  Typography,
} from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";
import TablaFH from "components/FH/TablaFH";
import { Formulario, useFormulario } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import { diasParaApi, EditorDias, resumenHorario } from "components/FH/expediente/Pestanas";
import { erroresCampos, fh, mensajeError } from "actions/fhApi";
import { useCarga } from "hooks/useFh";

const DIAS_DEFAULT = [1, 2, 3, 4, 5, 6, 7].map((d) => ({
  dia_semana: d,
  laborable: d <= 5,
  hora_entrada: d <= 5 ? "09:00" : null,
  hora_salida: d <= 5 ? "18:00" : null,
  minutos_comida: d <= 5 ? 60 : 0,
}));

/** Horarios generales por empresa o proyecto. Los personalizados se editan desde el expediente. */
const HorariosPage: React.FC = () => {
  const aviso = useAviso();
  const [editando, setEditando] = useState<any | null>(null);
  const [dias, setDias] = useState<any[]>([]);
  const [error, setError] = useState("");
  const [guardando, setGuardando] = useState(false);
  const { valores, setValores, errores, setErrores, cambiar } = useFormulario({});
  const {
    datos,
    cargando,
    error: errorCarga,
    recargar,
  } = useCarga<any[]>(() => fh.get("getHorarios"), [], []);

  useEffect(() => {
    if (editando) {
      setValores(editando);
      setDias(editando.dias?.length ? editando.dias : DIAS_DEFAULT);
      setErrores({});
      setError("");
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [editando]);

  const guardar = async () => {
    setGuardando(true);
    setError("");
    try {
      const datosEnvio = {
        nombre: valores.nombre,
        descripcion: valores.descripcion,
        id_empresa: valores.id_empresa,
        id_proyecto: valores.id_proyecto,
        es_default: !!valores.es_default,
        dias: diasParaApi(dias),
      };
      if (editando?.id) await fh.put("editarHorario", { ...datosEnvio, id: editando.id });
      else await fh.post("createHorario", datosEnvio);
      aviso.exito("Horario guardado.");
      setEditando(null);
      recargar();
    } catch (e) {
      const porCampo = erroresCampos(e);
      setErrores(porCampo);
      setError(
        Object.keys(porCampo).some((k) => k.startsWith("dias"))
          ? "Revisa las horas: la salida debe ser posterior a la entrada en los días laborables."
          : Object.keys(porCampo).length
          ? "Revisa los campos marcados."
          : mensajeError(e)
      );
    } finally {
      setGuardando(false);
    }
  };

  return (
    <PaginaFH
      titulo="Horarios"
      subtitulo="Plantillas que se asignan a los colaboradores. El horario define qué días cuentan como hábiles en vacaciones e incapacidades."
      cargando={cargando}
      error={errorCarga}
      acciones={
        <Button
          variant="contained"
          sx={estiloBotonPrincipal}
          startIcon={<Icon>add</Icon>}
          onClick={() => setEditando({})}
        >
          Nuevo horario
        </Button>
      }
    >
      <TablaFH
        filas={datos}
        vacio={cargando ? "Cargando..." : "Sin horarios. Crea el primero."}
        columnas={[
          { campo: "nombre", titulo: "Nombre", render: (h: any) => <b>{h.nombre}</b> },
          { campo: "dias", titulo: "Días y horas", render: (h: any) => resumenHorario(h.dias) },
          {
            campo: "aplica",
            titulo: "Aplica a",
            render: (h: any) =>
              [h.empresa?.nombre, h.proyecto?.nombre].filter(Boolean).join(" · ") || "General",
          },
          {
            campo: "es_default",
            titulo: "Por defecto",
            render: (h: any) => (h.es_default ? "Sí" : "No"),
          },
        ]}
        acciones={(h: any) => (
          <Tooltip title="Editar">
            <IconButton size="small" onClick={() => setEditando(h)}>
              <Icon>edit</Icon>
            </IconButton>
          </Tooltip>
        )}
      />
      <Dialog
        open={!!editando}
        onClose={guardando ? undefined : () => setEditando(null)}
        maxWidth="md"
        fullWidth
      >
        <DialogTitle>{editando?.id ? "Editar horario" : "Nuevo horario"}</DialogTitle>
        <DialogContent sx={{ pt: "20px !important" }}>
          {error && (
            <Alert severity="error" sx={{ mb: 2 }}>
              {error}
            </Alert>
          )}
          <Formulario
            valores={valores}
            errores={errores}
            onCambio={cambiar}
            campos={[
              { nombre: "nombre", etiqueta: "Nombre", requerido: true, ancho: 8 },
              { nombre: "es_default", etiqueta: "Horario por defecto", tipo: "booleano", ancho: 4 },
              {
                nombre: "id_empresa",
                etiqueta: "Empresa",
                tipo: "catalogo",
                catalogo: "empresas",
                ancho: 6,
              },
              {
                nombre: "id_proyecto",
                etiqueta: "Proyecto",
                tipo: "catalogo",
                catalogo: "proyectos",
                ancho: 6,
              },
              { nombre: "descripcion", etiqueta: "Descripción", ancho: 12 },
            ]}
          />
          <Box mt={3}>
            <Typography variant="h6" mb={1}>
              Días
            </Typography>
            <EditorDias dias={dias} onCambio={setDias} />
          </Box>
        </DialogContent>
        <DialogActions sx={{ px: 3, pb: 2 }}>
          <Button onClick={() => setEditando(null)} disabled={guardando}>
            Cancelar
          </Button>
          <Button
            variant="contained"
            sx={estiloBotonPrincipal}
            onClick={guardar}
            disabled={guardando}
          >
            Guardar
          </Button>
        </DialogActions>
      </Dialog>
    </PaginaFH>
  );
};

export default HorariosPage;
