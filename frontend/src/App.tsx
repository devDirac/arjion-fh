import React from "react";
import { Navigate, Outlet, Route, Routes } from "react-router-dom";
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

/** Ruta visible solo con alguno de los permisos indicados. */
const ConPermiso: React.FC<{ permisos: string[] }> = ({ permisos }) => {
  const { puede } = usePermisos();
  return puede(...permisos) ? <Outlet /> : <Navigate to="/inicio" replace />;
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
            <LayoutFH onCerrarSesion={cerrarSesion} onSesion={actualizarSesion}>
              <Routes>
                <Route path="/" element={<Navigate to="/inicio" replace />} />
                <Route path="/inicio" element={<InicioPage />} />
                <Route path="/autorizaciones" element={<AutorizacionesPage />} />
                {/* El expediente valida el alcance en la API (cada quien puede ver el suyo) */}
                <Route path="/colaboradores/:id" element={<ExpedientePage />} />
                <Route element={<ConPermiso permisos={["colaboradores.ver"]} />}>
                  <Route path="/colaboradores" element={<ColaboradoresPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["colaboradores.crear"]} />}>
                  <Route path="/colaboradores/nuevo" element={<AltaColaboradorPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["organigrama.ver"]} />}>
                  <Route path="/organigrama" element={<OrganigramaPage />} />
                </Route>
                <Route
                  element={
                    <ConPermiso permisos={["transferencias.ver", "transferencias.solicitar"]} />
                  }
                >
                  <Route path="/transferencias" element={<TransferenciasPage />} />
                </Route>
                <Route
                  element={
                    <ConPermiso
                      permisos={["incidencias.ver", "incidencias.registrar", "incidencias.equipo"]}
                    />
                  }
                >
                  <Route path="/incidencias" element={<IncidenciasPage />} />
                </Route>
                {/* Detalle de requisición: la API decide (quien solicitó, quien autoriza, FH, alcance) */}
                <Route path="/requisiciones/:id" element={<RequisicionDetallePage />} />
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
                  <Route path="/requisiciones" element={<RequisicionesPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["requisiciones.solicitar"]} />}>
                  <Route path="/requisiciones/nueva" element={<RequisicionNuevaPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["correos.enviar"]} />}>
                  <Route path="/correos" element={<CorreosPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["catalogos.editar"]} />}>
                  <Route path="/catalogos" element={<CatalogosPage />} />
                  <Route path="/horarios" element={<HorariosPage />} />
                </Route>
                <Route element={<ConPermiso permisos={["seguridad.administrar"]} />}>
                  <Route path="/seguridad" element={<SeguridadPage />} />
                </Route>
                <Route path="*" element={<NotFoundPage />} />
              </Routes>
            </LayoutFH>
          )}
        </AvisoProvider>
      </IntlProvider>
    </ThemeProvider>
  );
}
