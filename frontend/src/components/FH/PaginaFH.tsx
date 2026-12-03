import React from "react";
import { Alert, Box, Card, CardContent, LinearProgress, Typography } from "@mui/material";
import { marca } from "tema/temaFH";

interface Props {
  titulo: string;
  subtitulo?: React.ReactNode;
  acciones?: React.ReactNode;
  cargando?: boolean;
  error?: string;
  children: React.ReactNode;
  /** Sin tarjeta: para pantallas que arman sus propias tarjetas (p. ej. Inicio). */
  sinTarjeta?: boolean;
}

/** Marco común de las pantallas: encabezado (título, descripción y acciones) y contenido en tarjeta. */
const PaginaFH: React.FC<Props> = ({
  titulo,
  subtitulo,
  acciones,
  cargando,
  error,
  children,
  sinTarjeta,
}) => (
  <Box>
    <Box
      display="flex"
      flexWrap="wrap"
      alignItems="flex-end"
      justifyContent="space-between"
      gap={2}
      mb={2.5}
    >
      <Box sx={{ minWidth: 0, flex: "1 1 320px" }}>
        <Typography variant="h4" component="h1">
          {titulo}
        </Typography>
        {subtitulo && (
          <Typography
            variant="body2"
            color="text.secondary"
            component="div"
            mt={0.5}
            maxWidth={880}
          >
            {subtitulo}
          </Typography>
        )}
      </Box>
      {acciones && (
        <Box display="flex" gap={1} flexWrap="wrap" alignItems="center">
          {acciones}
        </Box>
      )}
    </Box>
    {error && (
      <Alert severity="error" sx={{ mb: 2 }}>
        {error}
      </Alert>
    )}
    {sinTarjeta ? (
      <>
        {cargando && <LinearProgress sx={{ mb: 2 }} />}
        {children}
      </>
    ) : (
      <Card sx={{ overflow: "hidden" }}>
        <Box sx={{ height: 3 }}>
          {cargando && <LinearProgress sx={{ height: 3, borderRadius: 0 }} />}
        </Box>
        <CardContent sx={{ p: { xs: 2, md: 3 }, "&:last-child": { pb: { xs: 2, md: 3 } } }}>
          {children}
        </CardContent>
      </Card>
    )}
  </Box>
);

export default PaginaFH;

/** Compatibilidad: el botón principal ya toma el color del tema (variant="contained"). */
export const estiloBotonPrincipal = {};

/** Barra de avance con el color de marca. */
export const BarraAvance: React.FC<{ valor: number; mt?: number }> = ({ valor, mt = 0.5 }) => (
  <Box sx={{ mt, mb: 0.5, height: 8, borderRadius: 4, background: "#E9ECF5", overflow: "hidden" }}>
    <Box
      sx={{
        height: "100%",
        width: `${Math.max(0, Math.min(100, valor))}%`,
        background: `linear-gradient(90deg, ${marca.indigo}, ${marca.cielo})`,
        borderRadius: 4,
        transition: "width .4s",
      }}
    />
  </Box>
);
