import React from "react";
import { useNavigate } from "react-router-dom";
import { Box, Button, Card, Icon, Typography } from "@mui/material";
import { alpha } from "@mui/material/styles";
import SuiteShell from "components/Suite/SuiteShell";
import { Sesion } from "types/fh";
import { marca } from "tema/temaFH";

interface Props {
  onCerrarSesion: () => void;
  onSesion: (s: Sesion) => void;
  icono: string;
  color?: string;
  etiqueta?: string;
  titulo: string;
  texto: React.ReactNode;
}

/** Pantalla de aviso dentro de la suite: módulo próximamente, sin acceso o dirección inexistente. */
const AvisoSuitePage: React.FC<Props> = ({
  onCerrarSesion,
  onSesion,
  icono,
  color = marca.indigo,
  etiqueta,
  titulo,
  texto,
}) => {
  const navigate = useNavigate();
  return (
    <SuiteShell onCerrarSesion={onCerrarSesion} onSesion={onSesion}>
      <Card
        sx={{
          maxWidth: 640,
          mx: "auto",
          mt: 2,
          borderRadius: "20px",
          p: { xs: 4, md: 6 },
          textAlign: "center",
          boxShadow: "0 1px 2px rgba(15,23,42,.04), 0 24px 48px -24px rgba(15,23,42,.25)",
        }}
      >
        <Box
          sx={{
            width: 84,
            height: 84,
            mx: "auto",
            borderRadius: "20px",
            display: "grid",
            placeItems: "center",
            color,
            background: `linear-gradient(135deg, ${alpha(color, 0.18)}, ${alpha(color, 0.05)})`,
            boxShadow: `0 0 0 8px ${alpha(color, 0.05)}`,
          }}
        >
          <Icon sx={{ fontSize: 42 }}>{icono}</Icon>
        </Box>
        {etiqueta && (
          <Typography variant="overline" sx={{ display: "block", mt: 3, color }}>
            {etiqueta}
          </Typography>
        )}
        <Typography variant="h2" component="h1" sx={{ mt: etiqueta ? 0.5 : 3 }}>
          {titulo}
        </Typography>
        <Typography color="text.secondary" sx={{ mt: 1.5, mx: "auto", maxWidth: 460 }}>
          {texto}
        </Typography>
        <Button
          variant="contained"
          size="large"
          startIcon={<Icon>apps</Icon>}
          sx={{ mt: 4 }}
          onClick={() => navigate("/")}
        >
          Volver a los módulos
        </Button>
      </Card>
    </SuiteShell>
  );
};

export default AvisoSuitePage;
