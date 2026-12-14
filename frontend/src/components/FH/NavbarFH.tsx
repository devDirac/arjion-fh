import React, { useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import {
  AppBar,
  Avatar,
  Box,
  Button,
  Container,
  Divider,
  Icon,
  IconButton,
  ListItemIcon,
  Menu,
  MenuItem,
  Toolbar,
  Typography,
} from "@mui/material";
import logo from "assets/images/arjion_b.png";
import { menuVisible, OpcionMenu } from "routes";
import { usePermisos } from "hooks/useSesion";
import { FotoColaborador } from "./FotoColaborador";

/** Barra superior con el estilo de Compras (píldora azul), con opciones filtradas por permisos. */
const NavbarFH: React.FC<{ onCerrarSesion: () => void }> = ({ onCerrarSesion }) => {
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const { usuario, puede } = usePermisos();
  const [abierto, setAbierto] = useState<{ key: string; el: HTMLElement } | null>(null);
  const [menuMovil, setMenuMovil] = useState<HTMLElement | null>(null);
  const [menuUsuario, setMenuUsuario] = useState<HTMLElement | null>(null);
  const opciones = menuVisible(puede);

  const ir = (ruta?: string) => {
    if (ruta) navigate(ruta);
    setAbierto(null);
    setMenuMovil(null);
  };
  const activo = (o: OpcionMenu) =>
    o.route
      ? pathname === o.route
      : !!o.collapse?.some((c) => c.route && pathname.startsWith(c.route));

  const estiloBoton = (o: OpcionMenu) => ({
    color: "#fff !important",
    fontWeight: 600,
    borderRadius: "20px",
    px: 2,
    background: activo(o) ? "rgba(255,255,255,0.18)" : "transparent",
  });

  const iniciales = (usuario?.nombre_completo || "?")
    .split(" ")
    .slice(0, 2)
    .map((p) => p[0])
    .join("");

  return (
    <AppBar position="static" color="transparent" elevation={0}>
      <Container
        maxWidth="xl"
        sx={{
          background: "#004c93",
          borderRadius: "40px",
          boxShadow: "0 10px 40px rgba(159, 162, 177, 0.8)",
          mt: 2,
          p: 1,
        }}
      >
        <Toolbar disableGutters sx={{ gap: 1 }}>
          <Box
            component="img"
            src={logo}
            alt="Arjion"
            onClick={() => ir("/fh/inicio")}
            sx={{ width: 60, cursor: "pointer", ml: 1 }}
          />
          <Typography
            variant="button"
            sx={{ color: "#fff", fontWeight: 700, mr: 2, display: { xs: "none", lg: "block" } }}
          >
            Factor Humano
          </Typography>

          {/* Escritorio */}
          <Box sx={{ flexGrow: 1, display: { xs: "none", md: "flex" }, gap: 1 }}>
            {opciones.map((o) =>
              o.collapse ? (
                <Box key={o.key}>
                  <Button
                    sx={estiloBoton(o)}
                    startIcon={<Icon>{o.icon}</Icon>}
                    endIcon={<Icon>expand_more</Icon>}
                    onClick={(e) => setAbierto({ key: o.key, el: e.currentTarget })}
                  >
                    {o.name}
                  </Button>
                  <Menu
                    anchorEl={abierto?.el}
                    open={abierto?.key === o.key}
                    onClose={() => setAbierto(null)}
                  >
                    {o.collapse.map((c) => (
                      <MenuItem
                        key={c.key}
                        onClick={() => ir(c.route)}
                        selected={pathname === c.route}
                      >
                        <ListItemIcon>
                          <Icon fontSize="small">{c.icon}</Icon>
                        </ListItemIcon>
                        {c.name}
                      </MenuItem>
                    ))}
                  </Menu>
                </Box>
              ) : (
                <Button
                  key={o.key}
                  sx={estiloBoton(o)}
                  startIcon={<Icon>{o.icon}</Icon>}
                  onClick={() => ir(o.route)}
                >
                  {o.name}
                </Button>
              )
            )}
          </Box>

          {/* Móvil */}
          <Box sx={{ flexGrow: 1, display: { xs: "flex", md: "none" } }}>
            <IconButton onClick={(e) => setMenuMovil(e.currentTarget)} sx={{ color: "#fff" }}>
              <Icon>menu</Icon>
            </IconButton>
            <Menu anchorEl={menuMovil} open={!!menuMovil} onClose={() => setMenuMovil(null)}>
              {opciones
                .flatMap((o) => (o.collapse ? o.collapse : [o]))
                .map((c) => (
                  <MenuItem key={c.key} onClick={() => ir(c.route)}>
                    <ListItemIcon>
                      <Icon fontSize="small">{c.icon}</Icon>
                    </ListItemIcon>
                    {c.name}
                  </MenuItem>
                ))}
            </Menu>
          </Box>

          <Button
            onClick={(e) => setMenuUsuario(e.currentTarget)}
            sx={{ color: "#fff !important", textTransform: "none", gap: 1 }}
          >
            {usuario?.tiene_foto ? (
              <FotoColaborador
                id={usuario.id}
                nombre={usuario.nombre_completo}
                tieneFoto
                tamano={34}
              />
            ) : (
              <Avatar
                sx={{
                  width: 34,
                  height: 34,
                  bgcolor: "#fff",
                  color: "#004c93",
                  fontSize: 14,
                  fontWeight: 700,
                }}
              >
                {iniciales}
              </Avatar>
            )}
            <Box sx={{ display: { xs: "none", sm: "block" }, textAlign: "left", lineHeight: 1.1 }}>
              <Typography sx={{ color: "#fff", fontSize: 13, fontWeight: 600 }}>
                {usuario?.nombre_completo}
              </Typography>
              <Typography sx={{ color: "rgba(255,255,255,0.75)", fontSize: 11 }}>
                {usuario?.puesto || ""}
              </Typography>
            </Box>
          </Button>
          <Menu anchorEl={menuUsuario} open={!!menuUsuario} onClose={() => setMenuUsuario(null)}>
            <MenuItem disabled>
              <Box>
                <Typography variant="body2" fontWeight={600}>
                  {usuario?.nombre_completo}
                </Typography>
                <Typography variant="caption">
                  {[usuario?.area, usuario?.empresa].filter(Boolean).join(" · ")}
                </Typography>
              </Box>
            </MenuItem>
            <Divider />
            {usuario?.id && (
              <MenuItem
                onClick={() => {
                  setMenuUsuario(null);
                  ir(`/fh/colaboradores/${usuario.id}`);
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
                setMenuUsuario(null);
                onCerrarSesion();
              }}
            >
              <ListItemIcon>
                <Icon fontSize="small">logout</Icon>
              </ListItemIcon>
              Cerrar sesión
            </MenuItem>
          </Menu>
        </Toolbar>
      </Container>
    </AppBar>
  );
};

export default NavbarFH;
