import React from "react";
import { Box, Grid, Typography } from "@mui/material";
import { Estatus } from "./Formulario";
import { formatoFecha, formatoMoneda, nombrePersona } from "hooks/useFh";
import { Transferencia } from "types/fh";

/** Origen → destino de una transferencia y el estado de cada paso de autorización. */
const DetalleTransferencia: React.FC<{ t: Transferencia }> = ({ t }) => {
  const fila = (etiqueta: string, antes?: string | null, despues?: string | null) =>
    despues ? (
      <Grid container key={etiqueta} py={0.5} borderBottom="1px solid #eee">
        <Grid item xs={4}>
          <Typography variant="caption" color="text.secondary">
            {etiqueta}
          </Typography>
        </Grid>
        <Grid item xs={4}>
          <Typography variant="body2">{antes || "—"}</Typography>
        </Grid>
        <Grid item xs={4}>
          <Typography variant="body2" fontWeight={600}>
            {despues}
          </Typography>
        </Grid>
      </Grid>
    ) : null;

  return (
    <Box>
      <Box display="flex" gap={1} alignItems="center" mb={1}>
        <Estatus valor={t.estatus} />
        <Typography variant="body2">
          {t.tipo === "PROYECTO"
            ? "Cambio de proyecto"
            : t.tipo === "DIRECCION"
            ? "Cambio de área / dirección"
            : "Cambio de dirección y proyecto"}
          {" · efectiva el "}
          {formatoFecha(t.fecha_efectiva)}
        </Typography>
      </Box>
      <Grid container py={0.5}>
        <Grid item xs={4} />
        <Grid item xs={4}>
          <Typography variant="caption" fontWeight={700}>
            Hoy
          </Typography>
        </Grid>
        <Grid item xs={4}>
          <Typography variant="caption" fontWeight={700}>
            Solicitado
          </Typography>
        </Grid>
      </Grid>
      {fila("Área", t.area_origen?.nombre, t.area_destino?.nombre)}
      {fila(
        (t as any).porcentaje < 100 ? "Proyecto" : "Proyecto principal",
        t.proyecto_origen?.nombre,
        t.proyecto_destino
          ? (t as any).porcentaje < 100
            ? `${t.proyecto_destino.nombre} con el ${Number(
                (t as any).porcentaje
              )}% de su tiempo (el resto sigue en ${t.proyecto_origen?.nombre || "su proyecto"})`
            : t.proyecto_destino.nombre
          : null
      )}
      {fila("Puesto", undefined, t.puesto_destino?.nombre)}
      {fila("Jefe inmediato", undefined, t.jefe_destino ? nombrePersona(t.jefe_destino) : null)}
      {fila("Sueldo", undefined, t.sueldo_destino ? formatoMoneda(t.sueldo_destino) : null)}
      <Typography variant="body2" mt={2}>
        <b>Motivo:</b> {t.motivo}
      </Typography>
      <Typography variant="caption" color="text.secondary">
        Solicitó {nombrePersona(t.solicitante)} el {formatoFecha(t.created_at)}
      </Typography>
      {t.autorizaciones && t.autorizaciones.length > 0 && (
        <Box mt={2}>
          <Typography variant="subtitle2" mb={0.5}>
            Autorizaciones
          </Typography>
          {t.autorizaciones.map((a) => (
            <Box key={a.id} display="flex" gap={1} alignItems="center" py={0.5}>
              <Estatus valor={a.estatus} />
              <Typography variant="body2">
                {a.orden}.{" "}
                {a.autorizador
                  ? nombrePersona(a.autorizador)
                  : `${a.rol?.nombre || "Rol"}${a.empresa ? ` · ${a.empresa.clave}` : ""}`}
                {a.respondio && a.id_autorizador && a.id_respondio !== a.id_autorizador
                  ? ` (respondió ${nombrePersona(a.respondio)} como suplente)`
                  : a.respondio && !a.id_autorizador
                  ? ` (respondió ${nombrePersona(a.respondio)})`
                  : ""}
                {a.comentario ? ` — “${a.comentario}”` : ""}
              </Typography>
            </Box>
          ))}
        </Box>
      )}
    </Box>
  );
};

export default DetalleTransferencia;
