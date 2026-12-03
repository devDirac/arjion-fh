import React, { useState } from "react";
import { Box, Button, Icon, IconButton, Tooltip, Typography } from "@mui/material";
import TablaFH, { ColumnaFH } from "components/FH/TablaFH";
import { CampoFH, Confirmar, ModalFormulario } from "components/FH/Formulario";
import { useAviso } from "components/FH/Avisos";
import { fh } from "actions/fhApi";
import { useCarga } from "hooks/useFh";

interface Props {
  seccion: "educacion" | "experiencia" | "certificaciones" | "idiomas" | "cursos" | "vacunas";
  idColaborador: number;
  titulo: string;
  columnas: ColumnaFH<any>[];
  campos: CampoFH[];
  editable: boolean;
  textoAgregar?: string;
  puedeDescargar?: boolean; // constancias de cursos y certificaciones
}

/** Lista + alta/edición/eliminación de una sección del expediente (misma mecánica para todas). */
const SeccionExpediente: React.FC<Props> = ({
  seccion,
  idColaborador,
  titulo,
  columnas,
  campos,
  editable,
  textoAgregar,
  puedeDescargar,
}) => {
  const aviso = useAviso();
  const [editando, setEditando] = useState<any | null>(null);
  const [eliminando, setEliminando] = useState<any | null>(null);
  const { datos, recargar, cargando } = useCarga<any[]>(
    () => fh.get(`getExpedienteSeccion/${seccion}`, { id_colaborador: idColaborador }),
    [seccion, idColaborador],
    []
  );
  const conArchivo = campos.some((c) => c.tipo === "archivo");

  const guardar = async (v: Record<string, any>) => {
    const datosEnvio: Record<string, any> = { ...v, id_colaborador: idColaborador };
    const ruta = editando?.id
      ? `editarExpedienteSeccion/${seccion}`
      : `createExpedienteSeccion/${seccion}`;
    if (editando?.id) datosEnvio.id = editando.id;
    if (conArchivo) await fh.upload(ruta, datosEnvio);
    else await fh.post(ruta, datosEnvio);
    aviso.exito("Guardado.");
    recargar();
  };

  return (
    <Box mb={4}>
      <Box display="flex" justifyContent="space-between" alignItems="center" mb={1}>
        <Typography variant="h6">{titulo}</Typography>
        {editable && (
          <Button size="small" startIcon={<Icon>add</Icon>} onClick={() => setEditando({})}>
            {textoAgregar || "Agregar"}
          </Button>
        )}
      </Box>
      <TablaFH
        denso
        filas={datos}
        columnas={columnas}
        vacio={cargando ? "Cargando..." : "Sin registros."}
        acciones={
          editable || (conArchivo && puedeDescargar)
            ? (f) => (
                <>
                  {conArchivo && puedeDescargar && f.archivo_path && (
                    <Tooltip title="Descargar constancia">
                      <IconButton
                        size="small"
                        onClick={() =>
                          fh
                            .descargar(`descargarArchivoExpediente/${seccion}`, { id: f.id })
                            .catch(aviso.error)
                        }
                      >
                        <Icon>download</Icon>
                      </IconButton>
                    </Tooltip>
                  )}
                  {editable && (
                    <>
                      <Tooltip title="Editar">
                        <IconButton size="small" onClick={() => setEditando(f)}>
                          <Icon>edit</Icon>
                        </IconButton>
                      </Tooltip>
                      <Tooltip title="Eliminar">
                        <IconButton size="small" onClick={() => setEliminando(f)}>
                          <Icon>delete</Icon>
                        </IconButton>
                      </Tooltip>
                    </>
                  )}
                </>
              )
            : undefined
        }
      />
      <ModalFormulario
        abierto={!!editando}
        titulo={`${editando?.id ? "Editar" : "Agregar"} · ${titulo}`}
        campos={campos}
        iniciales={editando || {}}
        onCerrar={() => setEditando(null)}
        onGuardar={guardar}
      />
      <Confirmar
        abierto={!!eliminando}
        titulo="Eliminar registro"
        mensaje="El registro se quitará del expediente (queda en la bitácora)."
        textoConfirmar="Eliminar"
        peligro
        onCerrar={() => setEliminando(null)}
        onConfirmar={async () => {
          await fh.del(`eliminarExpedienteSeccion/${seccion}`, { id: eliminando.id });
          aviso.exito("Eliminado.");
          recargar();
        }}
      />
    </Box>
  );
};

export default SeccionExpediente;
