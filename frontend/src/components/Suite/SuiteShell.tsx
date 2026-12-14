import React, { useState } from "react";
import { useNavigate } from "react-router-dom";
import {
  Avatar,
  Box,
  ButtonBase,
  Divider,
  Icon,
  ListItemIcon,
  Menu,
  MenuItem,
  Typography,
} from "@mui/material";
import { alpha } from "@mui/material/styles";
import logo from "assets/images/arjion_b.png";
import { DialogoCambiarPassword } from "components/FH/Acceso";
import { useAviso } from "components/FH/Avisos";
import { FotoColaborador } from "components/FH/FotoColaborador";
import { usePermisos } from "hooks/useSesion";
import { Sesion } from "types/fh";
import { marca } from "tema/temaFH";

/** Fondo oscuro de la marca (mismo del login): degradados índigo y cielo sobre el azul de la barra lateral. */
export const fondoMarca = `radial-gradient(1100px 520px at 0% -20%, ${marca.indigo}66, transparent 60%), radial-gradient(900px 520px at 110% 10%, ${marca.cielo}40, transparent 60%), ${marca.lateral}`;

/** Avatar del usuario con su menú: Mi expediente (si entra a Factor Humano), contraseña y salir. */
export const MenuUsuarioSuite: React.FC<{
  onCerrarSesion: () => void;
  onSesion: (s: Sesion) => void;
}> = ({ onCerrarSesion, onSesion }) => {
  const navigate = useNavigate();
  const aviso = useAviso();
  const { usuario } = usePermisos();
  const [ancla, setAncla] = useState<HTMLElement | null>(null);
  const [cambiando, setCambiando] = useState(false);
  const conFh = !!usuario?.modulos?.includes("fh");
  const nombre = usuario?.nombre_completo || "";

  return (
    <>
      <ButtonBase
        aria-label="Menú de usuario"
        onClick={(e) => setAncla(e.currentTarget)}
        sx={{
          display: "flex",
          alignItems: "center",
          gap: 1.25,
          borderRadius: 99,
          py: 0.5,
          pl: 0.5,
          pr: { xs: 0.5, sm: 1.5 },
          color: "#fff",
          border: `1px solid ${alpha("#fff", 0.14)}`,
          background: alpha("#fff", 0.06),
          "&:hover": { background: alpha("#fff", 0.12) },
        }}
      >
        {usuario && conFh ? (
          <FotoColaborador
            id={usuario.id}
            nombre={nombre}
            tieneFoto={usuario.tiene_foto}
            tamano={32}
          />
        ) : (
          <Avatar sx={{ width: 32, height: 32, fontSize: 13, bgcolor: marca.indigo }}>
            {nombre
              .split(" ")
              .filter(Boolean)
              .slice(0, 2)
              .map((p) => p[0])
              .join("")}
          </Avatar>
        )}
        <Box sx={{ display: { xs: "none", sm: "block" }, textAlign: "left", maxWidth: 220 }}>
          <Typography noWrap sx={{ color: "#fff", fontSize: 13, fontWeight: 600, lineHeight: 1.2 }}>
            {nombre}
          </Typography>
          <Typography noWrap sx={{ color: marca.lateralTexto, fontSize: 12, lineHeight: 1.3 }}>
            {usuario?.puesto || usuario?.usuario || ""}
          </Typography>
        </Box>
        <Icon
          sx={{ fontSize: 18, color: marca.lateralTexto, display: { xs: "none", sm: "block" } }}
        >
          expand_more
        </Icon>
      </ButtonBase>
      <Menu
        anchorEl={ancla}
        open={!!ancla}
        onClose={() => setAncla(null)}
        anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
        transformOrigin={{ vertical: "top", horizontal: "right" }}
        PaperProps={{ sx: { mt: 1, minWidth: 240 } }}
      >
        <Box sx={{ px: 2, py: 1.25, maxWidth: 300 }}>
          <Typography variant="subtitle2">{nombre}</Typography>
          <Typography variant="caption" color="text.secondary" component="div">
            {[usuario?.puesto, usuario?.area, usuario?.empresa].filter(Boolean).join(" · ")}
          </Typography>
        </Box>
        <Divider />
        {conFh && usuario?.id && (
          <MenuItem
            onClick={() => {
              setAncla(null);
              navigate(`/fh/colaboradores/${usuario.id}`);
            }}
          >
            <ListItemIcon>
              <Icon fontSize="small">badge</Icon>
            </ListItemIcon>
            Mi expediente
          </MenuItem>
        )}
        <MenuItem
          onClick={() => {
            setAncla(null);
            setCambiando(true);
          }}
        >
          <ListItemIcon>
            <Icon fontSize="small">key</Icon>
          </ListItemIcon>
          {usuario?.tiene_password ? "Cambiar contraseña" : "Crear contraseña"}
        </MenuItem>
        <MenuItem
          onClick={() => {
            setAncla(null);
            onCerrarSesion();
          }}
        >
          <ListItemIcon>
            <Icon fontSize="small">logout</Icon>
          </ListItemIcon>
          Cerrar sesión
        </MenuItem>
      </Menu>
      <DialogoCambiarPassword
        abierto={cambiando}
        sinActual={!usuario?.tiene_password}
        onCerrar={() => setCambiando(false)}
        onListo={(nueva) => {
          setCambiando(false);
          onSesion(nueva);
          aviso.exito("Contraseña guardada.");
        }}
      />
    </>
  );
};

/**
 * Marco de las pantallas de la suite (portal, próximamente, sin acceso): franja oscura de la marca con
 * el logo y el usuario, y el contenido encima del fondo claro.
 */
const SuiteShell: React.FC<{
  onCerrarSesion: () => void;
  onSesion: (s: Sesion) => void;
  encabezado?: React.ReactNode;
  children: React.ReactNode;
}> = ({ onCerrarSesion, onSesion, encabezado, children }) => {
  const navigate = useNavigate();
  return (
    <Box minHeight="100vh" display="flex" flexDirection="column" sx={{ background: marca.fondo }}>
      <Box sx={{ background: fondoMarca, color: "#fff", pb: { xs: 12, md: 14 } }}>
        <Box
          sx={{
            maxWidth: 1240,
            mx: "auto",
            px: { xs: 2.5, md: 4 },
            pt: { xs: 2, md: 2.5 },
            display: "flex",
            alignItems: "center",
            gap: 2,
          }}
        >
          <Box
            component="img"
            src={logo}
            alt="Arjion"
            onClick={() => navigate("/")}
            sx={{ width: { xs: 96, md: 112 }, cursor: "pointer", display: "block" }}
          />
          <Box
            sx={{
              display: { xs: "none", sm: "block" },
              pl: 2,
              ml: 0.5,
              borderLeft: `1px solid ${alpha("#fff", 0.16)}`,
              color: marca.lateralTexto,
              fontSize: 12,
              fontWeight: 600,
              letterSpacing: ".14em",
            }}
          >
            SUITE
          </Box>
          <Box flex={1} />
          <MenuUsuarioSuite onCerrarSesion={onCerrarSesion} onSesion={onSesion} />
        </Box>
        {encabezado && (
          <Box sx={{ maxWidth: 1240, mx: "auto", px: { xs: 2.5, md: 4 }, pt: { xs: 5, md: 7 } }}>
            {encabezado}
          </Box>
        )}
      </Box>
      <Box
        component="main"
        sx={{
          flex: 1,
          width: "100%",
          maxWidth: 1240,
          mx: "auto",
          px: { xs: 2.5, md: 4 },
          mt: { xs: -9, md: -10 },
          pb: 6,
        }}
      >
        {children}
      </Box>
      <Box
        component="footer"
        sx={{ textAlign: "center", py: 3, color: "text.secondary", fontSize: 12 }}
      >
        Arjion V12.26 · Dirac
      </Box>
    </Box>
  );
};

export default SuiteShell;
