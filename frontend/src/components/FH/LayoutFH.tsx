import React, { useEffect, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import {
  AppBar,
  Avatar,
  Badge,
  Box,
  Divider,
  Drawer,
  Icon,
  IconButton,
  List,
  ListItemButton,
  ListItemIcon,
  ListItemText,
  Menu,
  MenuItem,
  Toolbar,
  Tooltip,
  Typography,
  useMediaQuery,
} from "@mui/material";
import { alpha, useTheme } from "@mui/material/styles";
import logo from "assets/images/arjion_b.png";
import routes, { menuVisible, OpcionMenu } from "routes";
import { DialogoCambiarPassword } from "components/FH/Acceso";
import { useAviso } from "components/FH/Avisos";
import { Sesion } from "types/fh";
import { usePermisos } from "hooks/useSesion";
import { fh } from "actions/fhApi";
import { anchoLateral, marca } from "tema/temaFH";
import { FotoColaborador } from "./FotoColaborador";

/** Título de la sección actual, a partir del menú (la ruta más larga que coincide). */
const tituloDe = (pathname: string) => {
  const todas = routes.flatMap((o) =>
    o.collapse ? o.collapse.map((c) => ({ ...c, grupo: o.name })) : [{ ...o, grupo: "" }]
  );
  const hit = todas
    .filter((o) => o.route && (pathname === o.route || pathname.startsWith(`${o.route}/`)))
    .sort((a, b) => (b.route?.length || 0) - (a.route?.length || 0))[0];
  if (pathname.startsWith("/fh/colaboradores/") && pathname !== "/fh/colaboradores/nuevo") {
    return { grupo: "Colaboradores", nombre: "Expediente" };
  }
  if (pathname.startsWith("/fh/requisiciones/") && pathname !== "/fh/requisiciones/nueva") {
    return { grupo: "Reclutamiento", nombre: "Requisición" };
  }
  return { grupo: hit?.grupo || "", nombre: hit?.name || "" };
};

const ItemMenu: React.FC<{
  o: OpcionMenu;
  activo: boolean;
  onClick: () => void;
  insignia?: number;
}> = ({ o, activo, onClick, insignia }) => (
  <ListItemButton
    onClick={onClick}
    sx={{
      borderRadius: 2,
      mx: 1.5,
      mb: 0.25,
      py: 0.8,
      color: activo ? "#fff" : marca.lateralTexto,
      background: activo ? marca.lateralActivo : "transparent",
      position: "relative",
      "&:hover": { background: activo ? marca.lateralActivo : alpha("#fff", 0.05), color: "#fff" },
      "&::before": activo
        ? {
            content: '""',
            position: "absolute",
            left: -12,
            top: 8,
            bottom: 8,
            width: 3,
            borderRadius: 3,
            background: marca.indigo,
          }
        : undefined,
    }}
  >
    <ListItemIcon sx={{ minWidth: 34, color: activo ? "#A5B4FC" : "inherit" }}>
      <Icon fontSize="small">{o.icon}</Icon>
    </ListItemIcon>
    <ListItemText
      primary={o.name}
      primaryTypographyProps={{ fontSize: 14, fontWeight: activo ? 600 : 500 }}
    />
    {!!insignia && (
      <Box
        sx={{
          minWidth: 22,
          height: 20,
          px: 0.75,
          borderRadius: 10,
          background: marca.indigo,
          color: "#fff",
          fontSize: 11,
          fontWeight: 700,
          display: "grid",
          placeItems: "center",
        }}
      >
        {insignia}
      </Box>
    )}
  </ListItemButton>
);

/**
 * Estructura de la aplicación: barra lateral oscura con el menú filtrado por permisos,
 * encabezado con la sección actual, pendientes por autorizar y menú del usuario.
 */
const LayoutFH: React.FC<{
  onCerrarSesion: () => void;
  onSesion: (s: Sesion) => void;
  children: React.ReactNode;
}> = ({ onCerrarSesion, onSesion, children }) => {
  const aviso = useAviso();
  const [cambiandoPassword, setCambiandoPassword] = useState(false);
  const tema = useTheme();
  const escritorio = useMediaQuery(tema.breakpoints.up("lg"));
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const { usuario, puede } = usePermisos();
  const [abiertoMovil, setAbiertoMovil] = useState(false);
  const [menuUsuario, setMenuUsuario] = useState<HTMLElement | null>(null);
  const [pendientes, setPendientes] = useState(0);
  const opciones = menuVisible(puede);
  const seccion = tituloDe(pathname);

  // Pendientes por autorizar: se refresca al cambiar de pantalla
  useEffect(() => {
    let vigente = true;
    fh.get<any[]>("getMisAutorizacionesPendientes")
      .then((r) => vigente && setPendientes(r.length))
      .catch(() => undefined);
    return () => {
      vigente = false;
    };
  }, [pathname]);

  const ir = (ruta?: string) => {
    if (ruta) navigate(ruta);
    setAbiertoMovil(false);
  };
  const activo = (o: OpcionMenu) => {
    if (!o.route) return false;
    if (pathname === o.route) return true;
    // /colaboradores/5 marca Padrón, pero /colaboradores/nuevo tiene su propia opción
    const hermanos = routes.flatMap((g) => g.collapse || [g]).map((x) => x.route);
    return pathname.startsWith(`${o.route}/`) && !hermanos.includes(pathname);
  };

  const lateral = (
    <Box
      sx={{ height: "100%", display: "flex", flexDirection: "column", background: marca.lateral }}
    >
      <Box sx={{ px: 3, pt: 3, pb: 2.5, cursor: "pointer" }} onClick={() => ir("/fh/inicio")}>
        <Box component="img" src={logo} alt="Arjion" sx={{ width: 108, display: "block" }} />
        <Typography
          sx={{
            color: marca.lateralTexto,
            fontSize: 12,
            fontWeight: 600,
            mt: 0.75,
            letterSpacing: ".06em",
          }}
        >
          FACTOR HUMANO
        </Typography>
      </Box>
      <Box sx={{ flex: 1, overflowY: "auto", pb: 2 }}>
        <List dense disablePadding sx={{ mb: 0.5 }}>
          <ItemMenu
            o={{ key: "suite", name: "Módulos de Arjion", icon: "apps" }}
            activo={false}
            onClick={() => ir("/")}
          />
        </List>
        <Divider sx={{ borderColor: alpha("#fff", 0.08), mx: 3, mb: 0.5 }} />
        {opciones.map((o) =>
          o.collapse ? (
            <Box key={o.key} mt={1.5}>
              <Typography
                variant="overline"
                sx={{
                  px: 3,
                  color: alpha(marca.lateralTexto, 0.7),
                  display: "block",
                  lineHeight: 2.2,
                }}
              >
                {o.name}
              </Typography>
              <List dense disablePadding>
                {o.collapse.map((c) => (
                  <ItemMenu
                    key={c.key}
                    o={c}
                    activo={activo(c)}
                    onClick={() => ir(c.route)}
                    insignia={c.key === "autorizaciones" ? pendientes : undefined}
                  />
                ))}
              </List>
            </Box>
          ) : (
            <List dense disablePadding key={o.key} sx={{ mt: 0.5 }}>
              <ItemMenu o={o} activo={activo(o)} onClick={() => ir(o.route)} />
            </List>
          )
        )}
      </Box>
      <Divider sx={{ borderColor: alpha("#fff", 0.08) }} />
      <Box sx={{ display: "flex", alignItems: "center", gap: 1.5, px: 2.5, py: 2 }}>
        {usuario && (
          <FotoColaborador
            id={usuario.id}
            nombre={usuario.nombre_completo}
            tieneFoto={usuario.tiene_foto}
            tamano={36}
          />
        )}
        <Box
          sx={{ minWidth: 0, flex: 1, cursor: "pointer" }}
          onClick={() => usuario && ir(`/fh/colaboradores/${usuario.id}`)}
        >
          <Typography noWrap sx={{ color: "#fff", fontSize: 13, fontWeight: 600 }}>
            {usuario?.nombre_completo}
          </Typography>
          <Typography noWrap sx={{ color: marca.lateralTexto, fontSize: 12 }}>
            {usuario?.puesto || "Mi expediente"}
          </Typography>
        </Box>
        <Tooltip title="Cerrar sesión">
          <IconButton
            size="small"
            onClick={onCerrarSesion}
            sx={{ color: marca.lateralTexto, "&:hover": { color: "#fff" } }}
          >
            <Icon fontSize="small">logout</Icon>
          </IconButton>
        </Tooltip>
      </Box>
    </Box>
  );

  return (
    <Box sx={{ display: "flex", minHeight: "100vh" }}>
      <Drawer
        variant={escritorio ? "permanent" : "temporary"}
        open={escritorio || abiertoMovil}
        onClose={() => setAbiertoMovil(false)}
        ModalProps={{ keepMounted: true }}
        sx={{
          width: escritorio ? anchoLateral : 0,
          flexShrink: 0,
          "& .MuiDrawer-paper": { width: anchoLateral, border: "none", background: marca.lateral },
        }}
      >
        {lateral}
      </Drawer>

      <Box sx={{ flex: 1, minWidth: 0, display: "flex", flexDirection: "column" }}>
        <AppBar
          position="sticky"
          elevation={0}
          sx={{
            background: alpha("#fff", 0.85),
            backdropFilter: "blur(8px)",
            color: "text.primary",
            borderBottom: `1px solid ${marca.borde}`,
          }}
        >
          <Toolbar sx={{ gap: 1.5, minHeight: "60px !important", px: { xs: 2, md: 4 } }}>
            {!escritorio && (
              <IconButton onClick={() => setAbiertoMovil(true)} edge="start">
                <Icon>menu</Icon>
              </IconButton>
            )}
            <Box sx={{ flex: 1, minWidth: 0 }}>
              <Typography variant="caption" color="text.secondary" noWrap component="div">
                {seccion.grupo || "Factor Humano"}
              </Typography>
              <Typography variant="subtitle1" noWrap sx={{ lineHeight: 1.2 }}>
                {seccion.nombre || "Inicio"}
              </Typography>
            </Box>
            <Tooltip title="Módulos de Arjion">
              <IconButton aria-label="Módulos de Arjion" onClick={() => ir("/")}>
                <Icon>apps</Icon>
              </IconButton>
            </Tooltip>
            <Tooltip
              title={
                pendientes
                  ? `${pendientes} pendiente(s) por autorizar`
                  : "Sin pendientes por autorizar"
              }
            >
              <IconButton onClick={() => ir("/fh/autorizaciones")}>
                <Badge badgeContent={pendientes} color="error" max={99}>
                  <Icon>notifications_none</Icon>
                </Badge>
              </IconButton>
            </Tooltip>
            <IconButton
              aria-label="Menú de usuario"
              onClick={(e) => setMenuUsuario(e.currentTarget)}
              sx={{ p: 0.5 }}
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
                    fontSize: 13,
                    bgcolor: alpha(marca.indigo, 0.12),
                    color: marca.indigo,
                  }}
                >
                  {(usuario?.nombre_completo || "?")
                    .split(" ")
                    .slice(0, 2)
                    .map((p) => p[0])
                    .join("")}
                </Avatar>
              )}
            </IconButton>
            <Menu
              anchorEl={menuUsuario}
              open={!!menuUsuario}
              onClose={() => setMenuUsuario(null)}
              anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
              transformOrigin={{ vertical: "top", horizontal: "right" }}
            >
              <Box sx={{ px: 2, py: 1.25, maxWidth: 280 }}>
                <Typography variant="subtitle2">{usuario?.nombre_completo}</Typography>
                <Typography variant="caption" color="text.secondary" component="div">
                  {[usuario?.puesto, usuario?.area, usuario?.empresa].filter(Boolean).join(" · ")}
                </Typography>
              </Box>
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
                  setCambiandoPassword(true);
                }}
              >
                <ListItemIcon>
                  <Icon fontSize="small">key</Icon>
                </ListItemIcon>
                {usuario?.tiene_password ? "Cambiar contraseña" : "Crear contraseña"}
              </MenuItem>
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
            <DialogoCambiarPassword
              abierto={cambiandoPassword}
              sinActual={!usuario?.tiene_password}
              onCerrar={() => setCambiandoPassword(false)}
              onListo={(nueva) => {
                setCambiandoPassword(false);
                onSesion(nueva);
                aviso.exito(
                  `Contraseña guardada. Para entrar directo usa el usuario ${nueva.usuario?.usuario}.`
                );
              }}
            />
          </Toolbar>
        </AppBar>
        <Box
          component="main"
          sx={{
            flex: 1,
            px: { xs: 2, md: 4 },
            py: { xs: 2, md: 3 },
            maxWidth: 1600,
            width: "100%",
            mx: "auto",
          }}
        >
          {children}
        </Box>
      </Box>
    </Box>
  );
};

export default LayoutFH;
