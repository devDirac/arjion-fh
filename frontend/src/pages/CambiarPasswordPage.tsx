import React from "react";
import { Box, Button, Icon, Paper, Typography } from "@mui/material";
import { FormCambiarPassword } from "components/FH/Acceso";
import { Sesion } from "types/fh";
import { marca } from "tema/temaFH";

/** Primer ingreso con contraseña temporal: hay que cambiarla antes de usar el sistema. */
const CambiarPasswordPage: React.FC<{
  nombre?: string;
  usuario?: string | null;
  onListo: (s: Sesion) => void;
  onCerrarSesion: () => void;
}> = ({ nombre, usuario, onListo, onCerrarSesion }) => (
  <Box
    minHeight="100vh"
    display="flex"
    alignItems="center"
    justifyContent="center"
    p={2}
    sx={{ background: marca.fondo }}
  >
    <Paper sx={{ p: { xs: 3, sm: 4 }, width: "100%", maxWidth: 440, borderRadius: 4 }}>
      <Box
        sx={{
          width: 48,
          height: 48,
          borderRadius: 3,
          display: "grid",
          placeItems: "center",
          bgcolor: `${marca.indigo}14`,
          color: marca.indigo,
          mb: 2,
        }}
      >
        <Icon>lock_reset</Icon>
      </Box>
      <Typography variant="h4">Crea tu contraseña</Typography>
      <Typography variant="body2" color="text.secondary" mt={0.5} mb={3}>
        Hola{nombre ? `, ${nombre.split(" ")[0]}` : ""}. Entraste con una contraseña temporal
        {usuario ? ` (usuario ${usuario})` : ""}; elige una propia para continuar.
      </Typography>
      <FormCambiarPassword temporal onListo={onListo} />
      <Button fullWidth sx={{ mt: 2 }} onClick={onCerrarSesion} startIcon={<Icon>logout</Icon>}>
        Salir
      </Button>
    </Paper>
  </Box>
);

export default CambiarPasswordPage;
