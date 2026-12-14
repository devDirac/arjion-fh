import React from "react";
import { useNavigate } from "react-router-dom";
import {
  Avatar,
  Box,
  Button,
  Card,
  CardActionArea,
  CardContent,
  Chip,
  Grid,
  Icon,
  Typography,
} from "@mui/material";
import { alpha } from "@mui/material/styles";
import PaginaFH, { BarraAvance } from "components/FH/PaginaFH";
import { usePermisos } from "hooks/useSesion";
import { formatoFecha, nombrePersona, useCarga } from "hooks/useFh";
import { fh } from "actions/fhApi";
import { menuVisible } from "routes";
import { AvanceExpediente, Autorizacion } from "types/fh";
import { marca } from "tema/temaFH";

const COLORES = {
  indigo: marca.indigo,
  verde: "#16A34A",
  naranja: "#D97706",
  rojo: "#DC2626",
  cielo: marca.cielo,
};

/** Indicador con ícono en recuadro de color. */
const Indicador: React.FC<{
  icono: string;
  titulo: string;
  valor: React.ReactNode;
  detalle?: React.ReactNode;
  onClick?: () => void;
  color?: string;
}> = ({ icono, titulo, valor, detalle, onClick, color = COLORES.indigo }) => (
  <Card sx={{ height: "100%" }}>
    <CardActionArea onClick={onClick} disabled={!onClick} sx={{ height: "100%" }}>
      <CardContent sx={{ p: 2.5 }}>
        <Box display="flex" alignItems="flex-start" justifyContent="space-between" gap={1}>
          <Box>
            <Typography variant="body2" color="text.secondary" fontWeight={500}>
              {titulo}
            </Typography>
            <Typography variant="h3" mt={0.5}>
              {valor}
            </Typography>
          </Box>
          <Avatar
            variant="rounded"
            sx={{ bgcolor: alpha(color, 0.1), color, width: 44, height: 44, borderRadius: 3 }}
          >
            <Icon>{icono}</Icon>
          </Avatar>
        </Box>
        {detalle && (
          <Typography variant="caption" color="text.secondary" component="div" mt={1}>
            {detalle}
          </Typography>
        )}
      </CardContent>
    </CardActionArea>
  </Card>
);

/** Panel con título, acción y lista. */
const Panel: React.FC<{ titulo: string; accion?: React.ReactNode; children: React.ReactNode }> = ({
  titulo,
  accion,
  children,
}) => (
  <Card sx={{ height: "100%" }}>
    <Box display="flex" justifyContent="space-between" alignItems="center" px={2.5} pt={2} pb={1}>
      <Typography variant="h6">{titulo}</Typography>
      {accion}
    </Box>
    <Box px={2.5} pb={2}>
      {children}
    </Box>
  </Card>
);

const Renglon: React.FC<{
  icono: string;
  color: string;
  children: React.ReactNode;
  derecha?: React.ReactNode;
  onClick?: () => void;
}> = ({ icono, color, children, derecha, onClick }) => (
  <Box
    display="flex"
    alignItems="center"
    gap={1.5}
    py={1.1}
    onClick={onClick}
    sx={{
      borderBottom: "1px solid",
      borderColor: "divider",
      "&:last-child": { borderBottom: "none" },
      cursor: onClick ? "pointer" : "default",
      "&:hover": onClick ? { "& .texto": { color: "primary.main" } } : undefined,
    }}
  >
    <Avatar
      variant="rounded"
      sx={{ bgcolor: alpha(color, 0.1), color, width: 32, height: 32, borderRadius: 2 }}
    >
      <Icon sx={{ fontSize: 18 }}>{icono}</Icon>
    </Avatar>
    <Typography className="texto" variant="body2" sx={{ flex: 1, minWidth: 0 }}>
      {children}
    </Typography>
    {derecha}
  </Box>
);

const Vacio: React.FC<{ texto: string }> = ({ texto }) => (
  <Box py={3} textAlign="center" color="text.secondary">
    <Icon sx={{ fontSize: 32, opacity: 0.4 }}>inbox</Icon>
    <Typography variant="body2">{texto}</Typography>
  </Box>
);

const ICONO_TRAMITE: Record<string, [string, string]> = {
  TRANSFERENCIA: ["swap_horiz", COLORES.indigo],
  INCIDENCIA: ["event_available", COLORES.cielo],
  REQUISICION: ["person_search", COLORES.naranja],
  SUELDO: ["payments", COLORES.verde],
};

const InicioPage: React.FC = () => {
  const navigate = useNavigate();
  const { usuario, puede, alcance } = usePermisos();
  const veOtros = (alcance("expediente.ver") || "PROPIO") !== "PROPIO";
  const atiendeRequisiciones = puede("requisiciones.atender");

  const { datos: avance } = useCarga<AvanceExpediente | null>(
    () => (usuario ? fh.get("getAvanceExpediente", { id: usuario.id }) : Promise.resolve(null)),
    [usuario?.id],
    null
  );
  const { datos: pendientes } = useCarga<Autorizacion[]>(
    () => fh.get("getMisAutorizacionesPendientes"),
    [],
    []
  );
  const { datos: porVencer } = useCarga<any[]>(
    () => (veOtros ? fh.get("getDocumentosPorVencer", { dias: 30 }) : Promise.resolve([])),
    [veOtros],
    []
  );
  const { datos: total } = useCarga<number | null>(
    () =>
      puede("colaboradores.ver") && alcance("colaboradores.ver") !== "PROPIO"
        ? fh.get("getColaboradores", { per_page: 1 }).then((r: any) => r.total)
        : Promise.resolve(null),
    [],
    null
  );
  // Registros en borrador que falta completar y activar
  const { datos: borradores } = useCarga<number>(
    () =>
      puede("colaboradores.crear")
        ? fh.get("getColaboradores", { estatus: "BORRADOR", per_page: 1 }).then((r: any) => r.total)
        : Promise.resolve(0),
    [],
    0
  );
  // Factor Humano: requisiciones con candidato seleccionado que falta dar de alta
  const { datos: porAlta } = useCarga<any[]>(
    () =>
      atiendeRequisiciones
        ? fh.get("getRequisiciones", { por_alta: 1 }).then((r: any) => r.data)
        : Promise.resolve([]),
    [atiendeRequisiciones],
    []
  );

  const accesos = menuVisible(puede)
    .flatMap((o) => o.collapse || [])
    .filter((o) => o.route && o.key !== "autorizaciones");

  return (
    <PaginaFH
      sinTarjeta
      titulo={`Hola, ${usuario?.nombre_completo?.split(" ")[0] || ""}`}
      subtitulo={[usuario?.puesto, usuario?.area, usuario?.empresa].filter(Boolean).join(" · ")}
    >
      <Grid container spacing={2.5} mb={2.5}>
        <Grid item xs={12} sm={6} lg={3}>
          <Indicador
            icono="task_alt"
            titulo="Por autorizar"
            valor={pendientes.length}
            detalle={pendientes.length ? "Trámites esperando tu respuesta" : "Estás al día"}
            color={pendientes.length ? COLORES.naranja : COLORES.verde}
            onClick={() => navigate("/fh/autorizaciones")}
          />
        </Grid>
        {avance && (
          <Grid item xs={12} sm={6} lg={3}>
            <Indicador
              icono="badge"
              titulo="Mi expediente"
              valor={`${avance.porcentaje}%`}
              detalle={<BarraAvance valor={avance.porcentaje} mt={0.5} />}
              onClick={() => usuario && navigate(`/fh/colaboradores/${usuario.id}`)}
            />
          </Grid>
        )}
        {total !== null && (
          <Grid item xs={12} sm={6} lg={3}>
            <Indicador
              icono="groups"
              titulo="Colaboradores activos"
              valor={total}
              detalle={
                borradores > 0 ? `${borradores} en borrador por activar` : "Dentro de tu alcance"
              }
              color={borradores > 0 ? COLORES.naranja : COLORES.cielo}
              onClick={() =>
                navigate(
                  borradores > 0 ? "/fh/colaboradores?estatus=BORRADOR" : "/fh/colaboradores"
                )
              }
            />
          </Grid>
        )}
        {atiendeRequisiciones ? (
          <Grid item xs={12} sm={6} lg={3}>
            <Indicador
              icono="person_add_alt_1"
              titulo="Por dar de alta"
              valor={porAlta.length}
              detalle="Candidatos seleccionados en requisiciones"
              color={porAlta.length ? COLORES.naranja : COLORES.verde}
              onClick={() => navigate("/fh/requisiciones?por_alta=1")}
            />
          </Grid>
        ) : (
          veOtros && (
            <Grid item xs={12} sm={6} lg={3}>
              <Indicador
                icono="event"
                titulo="Documentos por vencer"
                valor={porVencer.length}
                detalle="En los próximos 30 días"
                color={porVencer.length ? COLORES.rojo : COLORES.verde}
              />
            </Grid>
          )
        )}
      </Grid>

      <Grid container spacing={2.5}>
        <Grid item xs={12} lg={7}>
          <Panel
            titulo="Pendientes de autorizar"
            accion={
              pendientes.length > 0 && (
                <Button
                  size="small"
                  endIcon={<Icon>arrow_forward</Icon>}
                  onClick={() => navigate("/fh/autorizaciones")}
                >
                  Ver todos
                </Button>
              )
            }
          >
            {pendientes.length === 0 ? (
              <Vacio texto="No tienes trámites por autorizar." />
            ) : (
              pendientes.slice(0, 6).map((a) => {
                const [icono, color] = ICONO_TRAMITE[a.tipo_tramite] || [
                  "task_alt",
                  COLORES.indigo,
                ];
                return (
                  <Renglon
                    key={a.id}
                    icono={icono}
                    color={color}
                    onClick={() => navigate("/fh/autorizaciones")}
                    derecha={a.delegada ? <Chip size="small" label="Delegada" /> : undefined}
                  >
                    {resumenPendiente(a)}
                  </Renglon>
                );
              })
            )}
          </Panel>
        </Grid>

        <Grid item xs={12} lg={5}>
          {atiendeRequisiciones ? (
            <Panel titulo="Candidatos por dar de alta">
              {porAlta.length === 0 ? (
                <Vacio texto="Ningún candidato seleccionado pendiente." />
              ) : (
                porAlta.slice(0, 6).map((r: any) => (
                  <Renglon
                    key={r.id}
                    icono="how_to_reg"
                    color={COLORES.verde}
                    onClick={() => navigate(`/fh/requisiciones/${r.id}`)}
                    derecha={<Chip size="small" color="success" label={r.por_alta_count} />}
                  >
                    <b>{r.folio}</b> · {r.puesto?.nombre} en {r.area?.nombre}
                  </Renglon>
                ))
              )}
            </Panel>
          ) : (
            <Panel titulo="Documentos por vencer">
              {porVencer.length === 0 ? (
                <Vacio texto="Nada vence en los próximos 30 días." />
              ) : (
                porVencer.slice(0, 6).map((d: any) => (
                  <Renglon
                    key={d.id}
                    icono="description"
                    color={COLORES.rojo}
                    derecha={
                      <Typography variant="caption" color="error.main" fontWeight={600}>
                        {formatoFecha(d.fecha_vencimiento)}
                      </Typography>
                    }
                  >
                    {nombrePersona(d.colaborador)} · {d.tipo_documento?.nombre}
                  </Renglon>
                ))
              )}
            </Panel>
          )}
        </Grid>

        <Grid item xs={12}>
          <Panel titulo="Accesos rápidos">
            <Grid container spacing={1.5}>
              {usuario && puede("cv.editar") && (
                <Grid item xs={12} sm={6} md={4} lg={3}>
                  <Acceso
                    icono="school"
                    texto="Actualizar mi CV"
                    onClick={() => navigate(`/fh/colaboradores/${usuario.id}?tab=cv`)}
                  />
                </Grid>
              )}
              {accesos.map((a) => (
                <Grid item xs={12} sm={6} md={4} lg={3} key={a.key}>
                  <Acceso icono={a.icon} texto={a.name} onClick={() => navigate(a.route!)} />
                </Grid>
              ))}
            </Grid>
          </Panel>
        </Grid>
      </Grid>
    </PaginaFH>
  );
};

const Acceso: React.FC<{ icono: string; texto: string; onClick: () => void }> = ({
  icono,
  texto,
  onClick,
}) => (
  <Box
    onClick={onClick}
    sx={{
      display: "flex",
      alignItems: "center",
      gap: 1.25,
      p: 1.25,
      borderRadius: 2,
      border: "1px solid",
      borderColor: "divider",
      cursor: "pointer",
      transition: "all .15s",
      "&:hover": {
        borderColor: "primary.light",
        bgcolor: alpha(marca.indigo, 0.04),
        color: "primary.main",
      },
    }}
  >
    <Icon sx={{ color: "primary.main", fontSize: 20 }}>{icono}</Icon>
    <Typography variant="body2" fontWeight={600}>
      {texto}
    </Typography>
  </Box>
);

/** Una línea por trámite pendiente en la bandeja. */
const resumenPendiente = (a: Autorizacion): React.ReactNode => {
  const t = a.tramite || {};
  if (a.tipo_tramite === "INCIDENCIA") {
    return (
      <>
        {t.tipo?.nombre} de <b>{nombrePersona(t.colaborador)}</b> del {formatoFecha(t.fecha_inicio)}{" "}
        al {formatoFecha(t.fecha_fin)}
      </>
    );
  }
  if (a.tipo_tramite === "SUELDO") {
    return (
      <>
        Cambio de sueldo de <b>{nombrePersona(t.colaborador)}</b> desde el{" "}
        {formatoFecha(t.fecha_inicio)}
      </>
    );
  }
  if (a.tipo_tramite === "REQUISICION") {
    return (
      <>
        Requisición <b>{t.folio}</b>: {t.plazas} plaza(s) de {t.puesto?.nombre} en {t.area?.nombre}
      </>
    );
  }
  return (
    <>
      Transferencia de <b>{nombrePersona(t.colaborador)}</b>
      {t.area_destino ? ` al área ${t.area_destino.nombre}` : ""}
      {t.proyecto_destino ? ` al proyecto ${t.proyecto_destino.nombre}` : ""}
    </>
  );
};

export default InicioPage;
