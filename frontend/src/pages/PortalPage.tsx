import React, { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Alert, Box, ButtonBase, Chip, Icon, Skeleton, Typography } from "@mui/material";
import { alpha } from "@mui/material/styles";
import SuiteShell from "components/Suite/SuiteShell";
import { fh } from "actions/fhApi";
import { useCarga } from "hooks/useFh";
import { usePermisos } from "hooks/useSesion";
import { ModuloTarjeta, Sesion } from "types/fh";
import { marca } from "tema/temaFH";

const saludo = () => {
  const h = new Date().getHours();
  if (h < 12) return "Buenos días";
  if (h < 19) return "Buenas tardes";
  return "Buenas noches";
};

const fechaHoy = () => {
  const t = new Date().toLocaleDateString("es-MX", {
    weekday: "long",
    day: "numeric",
    month: "long",
  });
  return t.charAt(0).toUpperCase() + t.slice(1);
};

/** Etiqueta del pie de la tarjeta según el estado y el tipo de módulo. */
const Estado: React.FC<{ m: ModuloTarjeta }> = ({ m }) => {
  if (m.estado === "PROXIMAMENTE") {
    return (
      <Chip
        size="small"
        icon={<Icon sx={{ fontSize: "16px !important" }}>schedule</Icon>}
        label="Próximamente"
        sx={{ bgcolor: alpha(marca.textoSuave, 0.1), color: marca.textoSuave, fontWeight: 600 }}
      />
    );
  }
  if (!m.disponible) {
    return (
      <Chip
        size="small"
        label={m.motivo || "No disponible"}
        sx={{ bgcolor: "warning.light", color: "warning.dark", fontWeight: 600 }}
      />
    );
  }
  return (
    <Chip
      size="small"
      label={m.tipo === "EXTERNO" ? "Sitio externo" : "Disponible"}
      sx={{ bgcolor: alpha(m.color, 0.1), color: m.color, fontWeight: 600 }}
    />
  );
};

const TarjetaModulo: React.FC<{
  m: ModuloTarjeta;
  pendientes?: number;
  onAbrir: (m: ModuloTarjeta) => void;
}> = ({ m, pendientes, onAbrir }) => {
  const proximamente = m.estado === "PROXIMAMENTE";
  // El SGI tiene su página de "próximamente" en /sgi; los demás próximos no llevan a ningún lado
  const clic = m.disponible || (proximamente && !!m.ruta);
  return (
    <ButtonBase
      onClick={() => clic && onAbrir(m)}
      disabled={!clic}
      focusRipple
      aria-label={`${m.nombre}${proximamente ? " (próximamente)" : ""}`}
      sx={{
        width: "100%",
        height: "100%",
        textAlign: "left",
        display: "flex",
        flexDirection: "column",
        alignItems: "stretch",
        borderRadius: "16px",
        background: "#fff",
        border: `1px solid ${marca.borde}`,
        boxShadow: "0 1px 2px rgba(15,23,42,.04), 0 8px 24px -12px rgba(15,23,42,.12)",
        overflow: "hidden",
        position: "relative",
        transition: "transform .18s ease, box-shadow .18s ease, border-color .18s ease",
        "&.Mui-disabled": { opacity: 1 },
        ...(clic && {
          "&:hover, &.Mui-focusVisible": {
            transform: "translateY(-3px)",
            borderColor: alpha(m.color, 0.45),
            boxShadow: `0 1px 2px rgba(15,23,42,.04), 0 18px 40px -16px ${alpha(m.color, 0.45)}`,
          },
          "&:hover .flecha, &.Mui-focusVisible .flecha": {
            transform: "translateX(3px)",
            color: m.color,
          },
        }),
      }}
    >
      <Box
        sx={{
          height: 4,
          background: proximamente
            ? alpha(marca.textoSuave, 0.18)
            : `linear-gradient(90deg, ${m.color}, ${alpha(m.color, 0.35)})`,
        }}
      />
      <Box sx={{ p: 3, flex: 1, display: "flex", flexDirection: "column", gap: 2 }}>
        <Box display="flex" alignItems="flex-start" justifyContent="space-between" gap={1}>
          <Box
            sx={{
              width: 52,
              height: 52,
              borderRadius: "12px",
              display: "grid",
              placeItems: "center",
              color: proximamente ? marca.textoSuave : m.color,
              background: proximamente
                ? alpha(marca.textoSuave, 0.08)
                : `linear-gradient(135deg, ${alpha(m.color, 0.16)}, ${alpha(m.color, 0.06)})`,
            }}
          >
            <Icon sx={{ fontSize: 28 }}>{m.icono}</Icon>
          </Box>
          {!!pendientes && (
            <Chip
              size="small"
              color="error"
              label={`${pendientes} por autorizar`}
              sx={{ fontWeight: 700 }}
            />
          )}
        </Box>
        <Box flex={1}>
          <Typography
            variant="h5"
            sx={{ color: proximamente ? marca.textoSuave : "text.primary", mb: 0.5 }}
          >
            {m.nombre}
          </Typography>
          <Typography variant="body2" color="text.secondary">
            {m.descripcion}
          </Typography>
        </Box>
        <Box display="flex" alignItems="center" justifyContent="space-between">
          <Estado m={m} />
          {clic && (
            <Icon
              className="flecha"
              sx={{ color: marca.textoSuave, transition: "transform .18s ease, color .18s ease" }}
            >
              {m.externo ? "open_in_new" : "arrow_forward"}
            </Icon>
          )}
        </Box>
      </Box>
    </ButtonBase>
  );
};

/** Portal de la suite: después del login, las tarjetas de los módulos a los que el usuario tiene acceso. */
const PortalPage: React.FC<{ onCerrarSesion: () => void; onSesion: (s: Sesion) => void }> = ({
  onCerrarSesion,
  onSesion,
}) => {
  const navigate = useNavigate();
  const { usuario } = usePermisos();
  const conFh = !!usuario?.modulos?.includes("fh");
  const {
    datos: modulos,
    cargando,
    error,
  } = useCarga<ModuloTarjeta[]>(() => fh.get("getMisModulos"), [], []);
  const [pendientes, setPendientes] = useState(0);

  useEffect(() => {
    if (!conFh) return;
    let vigente = true;
    fh.get<any[]>("getMisAutorizacionesPendientes")
      .then((r) => vigente && setPendientes(r.length))
      .catch(() => undefined);
    return () => {
      vigente = false;
    };
  }, [conFh]);

  const abrir = (m: ModuloTarjeta) => {
    if (m.ruta && (m.tipo === "INTERNO" || m.estado === "PROXIMAMENTE")) {
      navigate(m.ruta);
    } else if (m.url) {
      window.open(m.url, "_blank", "noopener");
    }
  };

  // Nombre(s) de pila completos: "Froebel Iván"
  const nombre = usuario?.nombre || (usuario?.nombre_completo || "").split(" ")[0];
  const disponibles = modulos.filter((m) => m.disponible).length;

  return (
    <SuiteShell
      onCerrarSesion={onCerrarSesion}
      onSesion={onSesion}
      encabezado={
        <Box>
          <Typography sx={{ color: marca.lateralTexto, fontSize: 14, fontWeight: 500 }}>
            {fechaHoy()}
          </Typography>
          <Typography
            component="h1"
            sx={{
              color: "#fff",
              fontWeight: 700,
              letterSpacing: "-0.02em",
              fontSize: { xs: "1.9rem", md: "2.5rem" },
              lineHeight: 1.15,
              mt: 0.5,
            }}
          >
            {saludo()}
            {nombre ? `, ${nombre}` : ""}
          </Typography>
          <Typography sx={{ color: marca.lateralTexto, fontSize: 16, mt: 1, maxWidth: 560 }}>
            Elige el módulo con el que quieres trabajar.
          </Typography>
        </Box>
      }
    >
      {error && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {error}
        </Alert>
      )}
      <Box
        sx={{
          display: "grid",
          gap: { xs: 2, md: 2.5 },
          gridTemplateColumns: { xs: "1fr", sm: "repeat(2, 1fr)", lg: "repeat(3, 1fr)" },
        }}
      >
        {cargando && !modulos.length
          ? [1, 2, 3, 4, 5, 6].map((i) => (
              <Skeleton
                key={i}
                variant="rounded"
                height={214}
                sx={{ borderRadius: "16px", bgcolor: alpha("#fff", 0.85) }}
              />
            ))
          : modulos.map((m) => (
              <TarjetaModulo
                key={m.clave}
                m={m}
                pendientes={m.clave === "fh" ? pendientes : undefined}
                onAbrir={abrir}
              />
            ))}
      </Box>
      {!cargando && !error && disponibles === 0 && (
        <Alert severity="info" sx={{ mt: 3 }}>
          Todavía no tienes módulos asignados. Pide a Factor Humano que te dé acceso.
        </Alert>
      )}
    </SuiteShell>
  );
};

export default PortalPage;
