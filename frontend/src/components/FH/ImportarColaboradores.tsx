import React, { useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Checkbox,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControlLabel,
  Icon,
  Typography,
} from "@mui/material";
import TablaFH from "./TablaFH";
import { Estatus } from "./Formulario";
import { estiloBotonPrincipal } from "./PaginaFH";
import { useAviso } from "./Avisos";
import { fh, mensajeError } from "actions/fhApi";

/**
 * Alta masiva desde Excel en tres pasos: plantilla -> revisión renglón por renglón -> importación.
 * Nada se guarda hasta confirmar; solo se importan los renglones sin errores.
 */
const ImportarColaboradores: React.FC<{
  abierto: boolean;
  onCerrar: () => void;
  onHecho: () => void;
}> = ({ abierto, onCerrar, onHecho }) => {
  const aviso = useAviso();
  const [archivo, setArchivo] = useState<File | null>(null);
  const [revision, setRevision] = useState<any | null>(null);
  const [resultado, setResultado] = useState<any | null>(null);
  const [activar, setActivar] = useState(true);
  const [trabajando, setTrabajando] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (abierto) {
      setArchivo(null);
      setRevision(null);
      setResultado(null);
      setError("");
    }
  }, [abierto]);

  const enviar = async (confirmar: boolean) => {
    if (!archivo) return;
    setTrabajando(true);
    setError("");
    try {
      const r = await fh.upload("importarColaboradores", { archivo, confirmar, activar });
      if (confirmar) {
        setResultado(r);
        aviso.exito(`${r.creados} colaboradores importados.`);
        onHecho();
      } else {
        setRevision(r);
      }
    } catch (e) {
      setError(mensajeError(e));
    } finally {
      setTrabajando(false);
    }
  };

  const paso = resultado ? 2 : revision ? 1 : 0;
  const datos = resultado || revision;

  return (
    <Dialog open={abierto} onClose={trabajando ? undefined : onCerrar} maxWidth="lg" fullWidth>
      <DialogTitle>Importar colaboradores desde Excel</DialogTitle>
      <DialogContent sx={{ pt: "20px !important" }}>
        <Box display="flex" gap={1} mb={3} flexWrap="wrap">
          {["1. Plantilla y archivo", "2. Revisión", "3. Resultado"].map((t, i) => (
            <Chip
              key={t}
              label={t}
              color={i === paso ? "primary" : "default"}
              variant={i === paso ? "filled" : "outlined"}
              icon={i < paso ? <Icon>check</Icon> : undefined}
            />
          ))}
        </Box>

        {paso === 0 && (
          <Box>
            <Typography variant="body2" mb={2}>
              Descarga la plantilla: trae las listas de áreas, puestos, proyectos y escolaridades
              vigentes, e instrucciones. Captura una persona por renglón y súbela aquí. Primero
              verás la revisión; nada se guarda hasta que confirmes.
            </Typography>
            <Box display="flex" gap={2} flexWrap="wrap" alignItems="center">
              <Button
                variant="outlined"
                startIcon={<Icon>download</Icon>}
                onClick={() => fh.descargar("getPlantillaImportacion", {}).catch(aviso.error)}
              >
                Descargar plantilla
              </Button>
              <Button variant="outlined" component="label" startIcon={<Icon>upload_file</Icon>}>
                Elegir archivo .xlsx
                <input
                  hidden
                  type="file"
                  accept=".xlsx,.xls"
                  onChange={(e) => setArchivo(e.target.files?.[0] || null)}
                />
              </Button>
              {archivo && <Typography variant="body2">{archivo.name}</Typography>}
            </Box>
          </Box>
        )}

        {error && (
          <Alert severity="error" sx={{ my: 2 }}>
            {error}
          </Alert>
        )}

        {datos && (
          <Box>
            <Alert severity={datos.con_errores ? "warning" : "success"} sx={{ mb: 2 }}>
              {resultado ? (
                <>
                  Se crearon <b>{resultado.creados}</b> colaboradores ({resultado.activados}{" "}
                  activos, {resultado.creados - resultado.activados} en borrador).
                  {resultado.con_errores > 0 &&
                    ` ${resultado.con_errores} renglones no se importaron.`}
                </>
              ) : (
                <>
                  {datos.total} renglones: <b>{datos.validas}</b> listos para importar
                  {datos.con_errores > 0 && (
                    <>
                      {" "}
                      y <b>{datos.con_errores}</b> con errores (no se importarán; corrígelos y
                      vuelve a subir el archivo)
                    </>
                  )}
                  .
                </>
              )}
            </Alert>
            {!resultado && (
              <FormControlLabel
                control={
                  <Checkbox checked={activar} onChange={(e) => setActivar(e.target.checked)} />
                }
                label="Activar a quienes tengan área, puesto, proyecto, jefe y fecha de ingreso (el resto queda en borrador)"
              />
            )}
            <TablaFH
              denso
              filas={datos.filas.map((f: any) => ({ ...f, id: f.fila }))}
              columnas={[
                { campo: "fila", titulo: "Renglón", alinear: "center" },
                { campo: "nombre", titulo: "Nombre" },
                {
                  campo: "estado",
                  titulo: "Estado",
                  render: (f: any) =>
                    f.errores.length ? (
                      <Estatus valor="ERROR" />
                    ) : f.estatus ? (
                      <Estatus valor={f.estatus} />
                    ) : (
                      <Estatus valor="VALIDADO" />
                    ),
                },
                {
                  campo: "errores",
                  titulo: "Detalle",
                  render: (f: any) =>
                    [...f.errores, ...f.advertencias].length ? (
                      <Box component="ul" sx={{ m: 0, pl: 2, fontSize: 13 }}>
                        {[...f.errores, ...f.advertencias].map((m: string, i: number) => (
                          <li key={i}>{m}</li>
                        ))}
                      </Box>
                    ) : (
                      "—"
                    ),
                },
              ]}
            />
          </Box>
        )}
      </DialogContent>
      <DialogActions sx={{ px: 3, pb: 2 }}>
        {revision && !resultado && (
          <Button onClick={() => setRevision(null)} disabled={trabajando}>
            Subir otro archivo
          </Button>
        )}
        <Button onClick={onCerrar} disabled={trabajando} color="inherit">
          {resultado ? "Cerrar" : "Cancelar"}
        </Button>
        {paso === 0 && (
          <Button
            variant="contained"
            sx={estiloBotonPrincipal}
            disabled={!archivo || trabajando}
            onClick={() => enviar(false)}
            startIcon={
              trabajando ? <CircularProgress size={16} color="inherit" /> : <Icon>fact_check</Icon>
            }
          >
            Revisar archivo
          </Button>
        )}
        {paso === 1 && (
          <Button
            variant="contained"
            sx={estiloBotonPrincipal}
            disabled={!revision.validas || trabajando}
            onClick={() => enviar(true)}
            startIcon={
              trabajando ? <CircularProgress size={16} color="inherit" /> : <Icon>group_add</Icon>
            }
          >
            Importar {revision.validas} renglones
          </Button>
        )}
      </DialogActions>
    </Dialog>
  );
};

export default ImportarColaboradores;
