import React, { useEffect, useState } from "react";
import { Grid, MenuItem, TextField } from "@mui/material";
import { fh } from "actions/fhApi";
import { Formulario } from "./Formulario";
import { camposDomicilio } from "./camposColaborador";

/**
 * Domicilio con autocompletado por código postal (catálogo SEPOMEX de Arjion).
 * Si la API no tiene conexión a Arjion, el formulario se captura a mano sin problema.
 */
const DomicilioForm: React.FC<{
  valores: Record<string, any>;
  errores?: Record<string, string>;
  onCambio: (domicilio: Record<string, any>) => void;
}> = ({ valores, errores = {}, onCambio }) => {
  const [colonias, setColonias] = useState<
    { colonia: string; municipio: string; estado: string }[]
  >([]);
  const cp = valores.codigo_postal || "";

  useEffect(() => {
    if (!/^\d{5}$/.test(cp)) {
      setColonias([]);
      return;
    }
    let vigente = true;
    fh.get("buscarCodigoPostal", { cp })
      .then((r: any[]) => {
        if (!vigente) return;
        setColonias(r);
        if (r.length)
          onCambio({
            ...valores,
            municipio: r[0].municipio,
            estado: r[0].estado,
            colonia: r.length === 1 ? r[0].colonia : valores.colonia,
          });
      })
      .catch(() => vigente && setColonias([]));
    return () => {
      vigente = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cp]);

  const campos = camposDomicilio.filter((c) => !(colonias.length > 1 && c.nombre === "colonia"));
  const errs = Object.fromEntries(
    Object.entries(errores).map(([k, v]) => [k.replace("domicilio.", ""), v])
  );

  return (
    <>
      {colonias.length > 1 && (
        <Grid container spacing={2} mb={2}>
          <Grid item xs={12} md={6}>
            <TextField
              select
              fullWidth
              label="Colonia"
              value={valores.colonia || ""}
              onChange={(e) => onCambio({ ...valores, colonia: e.target.value })}
            >
              {colonias.map((c) => (
                <MenuItem key={c.colonia} value={c.colonia}>
                  {c.colonia}
                </MenuItem>
              ))}
            </TextField>
          </Grid>
        </Grid>
      )}
      <Formulario
        campos={campos}
        valores={valores}
        errores={errs}
        onCambio={(n, v) => onCambio({ ...valores, [n]: v })}
      />
    </>
  );
};

export default DomicilioForm;
