import React, { useMemo, useState } from "react";
import { useNavigate } from "react-router-dom";
import {
  Box,
  Button,
  Icon,
  IconButton,
  InputAdornment,
  TextField,
  Typography,
} from "@mui/material";
import PaginaFH from "components/FH/PaginaFH";
import { FotoColaborador } from "components/FH/FotoColaborador";
import { fh } from "actions/fhApi";
import { useCarga } from "hooks/useFh";
import { NodoOrganigrama } from "types/fh";

const contar = (n: NodoOrganigrama): number =>
  n.subordinados.reduce((s, h) => s + 1 + contar(h), 0);

/** Conserva los nodos que coinciden con la búsqueda y la ruta hasta ellos. */
const filtrar = (nodos: NodoOrganigrama[], texto: string): NodoOrganigrama[] =>
  nodos
    .map((n) => {
      const hijos = filtrar(n.subordinados, texto);
      const coincide = `${n.nombre} ${n.puesto} ${n.area}`.toLowerCase().includes(texto);
      return coincide || hijos.length
        ? { ...n, subordinados: coincide ? n.subordinados : hijos }
        : null;
    })
    .filter(Boolean) as NodoOrganigrama[];

const Nodo: React.FC<{
  n: NodoOrganigrama;
  nivel: number;
  abiertos: Set<number>;
  alternar: (id: number) => void;
  resaltar: string;
}> = ({ n, nivel, abiertos, alternar, resaltar }) => {
  const navigate = useNavigate();
  const abierto = abiertos.has(n.id);
  const total = contar(n);
  const coincide =
    !!resaltar && `${n.nombre} ${n.puesto} ${n.area}`.toLowerCase().includes(resaltar);
  return (
    <Box
      sx={{
        ml: nivel ? 3 : 0,
        borderLeft: nivel ? "2px solid #cfd8dc" : "none",
        pl: nivel ? 1.5 : 0,
      }}
    >
      <Box display="flex" alignItems="center" gap={1} py={0.5}>
        <IconButton
          size="small"
          onClick={() => alternar(n.id)}
          disabled={!n.subordinados.length}
          sx={{ visibility: n.subordinados.length ? "visible" : "hidden" }}
        >
          <Icon fontSize="small">{abierto ? "expand_more" : "chevron_right"}</Icon>
        </IconButton>
        <Box
          onClick={() => navigate(`/fh/colaboradores/${n.id}`)}
          sx={{
            cursor: "pointer",
            px: 1.5,
            py: 0.75,
            borderRadius: 2,
            border: "1px solid #e0e0e0",
            background: coincide ? "#fff3e0" : nivel === 0 ? "#e3f2fd" : "#fff",
            "&:hover": { borderColor: "primary.main" },
            display: "flex",
            alignItems: "center",
            gap: 1.25,
          }}
        >
          <FotoColaborador id={n.id} nombre={n.nombre} tieneFoto={n.tiene_foto} tamano={30} />
          <Box>
            <Typography variant="body2" fontWeight={600}>
              {n.nombre}
            </Typography>
            <Typography variant="caption" color="text.secondary">
              {[n.puesto, n.area].filter(Boolean).join(" · ")}
            </Typography>
          </Box>
        </Box>
        {total > 0 && (
          <Typography variant="caption" color="text.secondary">
            {n.subordinados.length} directos · {total} en total
          </Typography>
        )}
      </Box>
      {abierto &&
        n.subordinados.map((h) => (
          <Nodo
            key={h.id}
            n={h}
            nivel={nivel + 1}
            abiertos={abiertos}
            alternar={alternar}
            resaltar={resaltar}
          />
        ))}
    </Box>
  );
};

const OrganigramaPage: React.FC = () => {
  const [texto, setTexto] = useState("");
  const [abiertos, setAbiertos] = useState<Set<number>>(new Set());
  const { datos, cargando, error } = useCarga<NodoOrganigrama[]>(
    async () => {
      const r: NodoOrganigrama[] = await fh.get("getOrganigrama");
      setAbiertos(new Set(r.map((n) => n.id))); // raíces abiertas
      return r;
    },
    [],
    []
  );

  const busqueda = texto.trim().toLowerCase();
  const visibles = useMemo(() => (busqueda ? filtrar(datos, busqueda) : datos), [datos, busqueda]);
  const todos = useMemo(() => {
    const ids: number[] = [];
    const recorrer = (ns: NodoOrganigrama[]) =>
      ns.forEach((n) => {
        ids.push(n.id);
        recorrer(n.subordinados);
      });
    recorrer(datos);
    return ids;
  }, [datos]);

  const alternar = (id: number) =>
    setAbiertos((s) => {
      const n = new Set(s);
      if (n.has(id)) n.delete(id);
      else n.add(id);
      return n;
    });

  return (
    <PaginaFH
      titulo="Organigrama"
      subtitulo="Construido a partir del jefe inmediato de cada colaborador activo."
      cargando={cargando}
      error={error}
      acciones={
        <>
          <Button size="small" onClick={() => setAbiertos(new Set(todos))}>
            Expandir todo
          </Button>
          <Button size="small" onClick={() => setAbiertos(new Set(datos.map((n) => n.id)))}>
            Contraer
          </Button>
        </>
      }
    >
      <TextField
        sx={{ mb: 2, maxWidth: 420 }}
        fullWidth
        placeholder="Buscar persona, puesto o área"
        value={texto}
        onChange={(e) => {
          setTexto(e.target.value);
          if (e.target.value) setAbiertos(new Set(todos));
        }}
        InputProps={{
          startAdornment: (
            <InputAdornment position="start">
              <Icon>search</Icon>
            </InputAdornment>
          ),
        }}
      />
      {visibles.map((n) => (
        <Nodo
          key={n.id}
          n={n}
          nivel={0}
          abiertos={abiertos}
          alternar={alternar}
          resaltar={busqueda}
        />
      ))}
      {!cargando && visibles.length === 0 && (
        <Typography variant="body2" color="text.secondary">
          Sin resultados.
        </Typography>
      )}
    </PaginaFH>
  );
};

export default OrganigramaPage;
