import React from "react";
import { Navigate, Outlet, Route, Routes, useLocation } from "react-router-dom";
import { ThemeProvider } from "@mui/material/styles";
import CssBaseline from "@mui/material/CssBaseline";
import { Backdrop, CircularProgress } from "@mui/material";
import { IntlProvider, ReactIntlErrorCode } from "react-intl";
import { useSelector } from "react-redux";

import temaFH from "tema/temaFH";
import textosMx from "./idiomas/mx";
import textoEn from "./idiomas/en";

import { useSesion, usePermisos } from "hooks/useSesion";
import { AvisoProvider } from "components/FH/Avisos";
import LayoutFH from "components/FH/LayoutFH";
import SinSesionPage from "pages/SinSesionPage";
import CambiarPasswordPage from "pages/CambiarPasswordPage";
import NotFoundPage from "pages/NotFoundPage";
import InicioPage from "pages/InicioPage";
import ColaboradoresPage from "pages/ColaboradoresPage";
import AltaColaboradorPage from "pages/AltaColaboradorPage";
import ExpedientePage from "pages/ExpedientePage";
import OrganigramaPage from "pages/OrganigramaPage";
import TransferenciasPage from "pages/TransferenciasPage";
import AutorizacionesPage from "pages/AutorizacionesPage";
import IncidenciasPage from "pages/IncidenciasPage";
import CatalogosPage from "pages/CatalogosPage";
import HorariosPage from "pages/HorariosPage";
import SeguridadPage from "pages/SeguridadPage";
import RequisicionesPage from "pages/RequisicionesPage";
import RequisicionNuevaPage from "pages/RequisicionNuevaPage";
import RequisicionDetallePage from "pages/RequisicionDetallePage";
import CorreosPage from "pages/CorreosPage";
import AccesosModulosPage from "pages/AccesosModulosPage";
import PortalPage from "pages/PortalPage";
import AvisoSuitePage from "pages/AvisoSuitePage";
import { Sesion } from "types/fh";

/** Secciones de Factor Humano que antes estaban en la raíz del sitio (ahora en /fh). */
const SECCIONES_FH = [
  "inicio",
  "colaboradores",
  "organigrama",
  "correos",
  "autorizaciones",
  "transferencias",
  "incidencias",
  "requisiciones",
  "catalogos",
  "horarios",
  "seguridad",
];

/** Dirección anterior a la suite: se manda a /fh; cualquier otra no existe. */
const RutaAnterior: React.FC<{ onCerrarSesion: () => void; onSesion: (s: Sesion) => void }> = (
  props
) => {
  const { pathname, search } = useLocation();
  if (SECCIONES_FH.includes(pathname.split("/")[1])) {
    return <Navigate to={`/fh${pathname}${search}`} replace />;
  }
  return (
    <AvisoSuitePage
      {...props}
      icono="explore_off"
      titulo="Página no encontrada"
      texto="La dirección no existe. Vuelve a los módulos para seguir trabajando."
    />
  );
};

/** Ruta visible solo con alguno de los permisos indicados. */
const ConPermiso: React.FC<{ permisos: string[] }> = ({ permisos }) => {
  const { puede } = usePermisos();
  return puede(...permisos) ? <Outlet /> : <Navigate to="/fh/inicio" replace />;
};

export default function App() {
  const local = useSelector((state: any) => state?.app?.idioma || "mx");
  const {
    estado,
    error,
    entrarConId,
    entrarConToken,
    entrarConUsuario,
    actualizarSesion,
    cerrarSesion,
  } = useSesion();
  const usuario = useSelector((state: any) => state?.app?.sesion?.usuario);
  const sesionProps = { onCerrarSesion: cerrarSesion, onSesion: actualizarSesion };

  const onError = (e: any) => {
    if (e.code === ReactIntlErrorCode.MISSING_DATA) return;
  };

  return (
    <ThemeProvider theme={temaFH}>
      <CssBaseline />
      <IntlProvider onError={onError} locale={local} messages={local === "en" ? textoEn : textosMx}>
        <AvisoProvider>
          {estado === "cargando" && (
            <Backdrop open sx={{ color: "#fff", zIndex: 2000 }}>
              <CircularProgress color="inherit" />
            </Backdrop>
          )}
          {estado === "sin-sesion" && (
            <SinSesionPage
              error={error}
              onId={entrarConId}
              onToken={entrarConToken}
              onUsuario={entrarConUsuario}
            />
          )}
          {estado === "lista" && usuario?.debe_cambiar_password && (
            <CambiarPasswordPage
              nombre={usuario?.nombre_completo}
              usuario={usuario?.usuario}
              onListo={actualizarSesion}
              onCerrarSesion={cerrarSesion}
            />
          )}
          {estado === "lista" && !usuario?.debe_cambiar_password && (
            <Routes>
              {/* Suite: portal con los módulos a los que el usuario tiene acceso */}
              <Route path="/" element={<PortalPage {...sesionProps} />} />
              <Route
                path="/sgi/*"
                element={
                  <AvisoSuitePage
                    {...sesionProps}
                    icono="verified"
                    color="#0EA5E9"
                    etiqueta="SGI · Sistema de Gestión Integral"
                    titulo="Próximamente"
                    texto="Estamos construyendo el nuevo SGI. En cuanto esté listo vas a poder entrar desde aquí."
                  />
                }
              />
              {/* Factor Humano en /fh */}
              <Route
                path="/fh"
                element={
                  usuario?.modulos?.includes("fh") ? (
                    <LayoutFH onCerrarSesion={cerrarSesion} onSesion={actualizarSesion}>
                      <Outlet />
                    </LayoutFH>
                  ) : (
                    <AvisoSuitePage
                      {...sesionProps}
                      icono="lock"
                      titulo="Sin acceso a Factor Humano"
                      texto="Tu usuario no tiene acceso a este módulo. Si lo necesitas, pídeselo a Factor Humano."
                    />
                  )
                }
              >
                <Route index element={<Navigate to="/fh/inicio" replace />} />
                <Route path="/fh/inicio" element={<InicioPage />} />
                <Route path="/fh/autorizaciones" element={<AutorizacionesPage />} />
                {/* El expediente valida el alcance en la API (cada quien puede ver el suyo) */}
                <Route path="/fh/colaboradores/:id" element={<ExpedientePage />} />
                <Route element={<ConPermiso permisos={["colaboradores.ver"]} />}>
                  <Route path="/fh/colaboradores" element={<ColaboradoresPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["colaboradores.crear"]} />}>
                  <Route path="/fh/colaboradores/nuevo" element={<AltaColaboradorPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["organigrama.ver"]} />}>
                  <Route path="/fh/organigrama" element={<OrganigramaPage />} />
                </Route>
                <Route
                  element={
                    <ConPermiso permisos={["transferencias.ver", "transferencias.solicitar"]} />
                  }
                >
                  <Route path="/fh/transferencias" element={<TransferenciasPage />} />
                </Route>
                <Route
                  element={
                    <ConPermiso
                      permisos={["incidencias.ver", "incidencias.registrar", "incidencias.equipo"]}
                    />
                  }
                >
                  <Route path="/fh/incidencias" element={<IncidenciasPage />} />
                </Route>
                {/* Detalle de requisición: la API decide (quien solicitó, quien autoriza, FH, alcance) */}
                <Route path="/fh/requisiciones/:id" element={<RequisicionDetallePage />} />
                <Route
                  element={
                    <ConPermiso
                      permisos={[
                        "requisiciones.ver",
                        "requisiciones.solicitar",
                        "requisiciones.atender",
                      ]}
                    />
                  }
                >
                  <Route path="/fh/requisiciones" element={<RequisicionesPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["requisiciones.solicitar"]} />}>
                  <Route path="/fh/requisiciones/nueva" element={<RequisicionNuevaPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["correos.enviar"]} />}>
                  <Route path="/fh/correos" element={<CorreosPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["catalogos.editar"]} />}>
                  <Route path="/fh/catalogos" element={<CatalogosPage />} />
                  <Route path="/fh/horarios" element={<HorariosPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["seguridad.administrar"]} />}>
                  <Route path="/fh/seguridad" element={<SeguridadPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["modulos.asignar"]} />}>
                  <Route path="/fh/accesos-modulos" element={<AccesosModulosPage />} />
                </Route>
                <Route path="/fh/*" element={<NotFoundPage />} />
              </Route>
              {/* Direcciones de antes de la suite (correos ya enviados, favoritos): /colaboradores/5 -> /fh/colaboradores/5 */}
              <Route path="*" element={<RutaAnterior {...sesionProps} />} />
            </Routes>
          )}
        </AvisoProvider>
      </IntlProvider>
    </ThemeProvider>
  );
}
