import React from "react";
import { useNavigate } from "react-router-dom";
import { Button, Typography } from "@mui/material";
import PaginaFH, { estiloBotonPrincipal } from "components/FH/PaginaFH";

const NotFoundPage: React.FC = () => {
  const navigate = useNavigate();
  return (
    <PaginaFH titulo="Página no encontrada">
      <Typography variant="body2" mb={2}>
        La dirección no existe o no tienes acceso a ella.
      </Typography>
      <Button variant="contained" sx={estiloBotonPrincipal} onClick={() => navigate("/fh/inicio")}>
        Ir al inicio de Factor Humano
      </Button>
    </PaginaFH>
  );
};

export default NotFoundPage;
