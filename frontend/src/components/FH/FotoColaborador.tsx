import React, { useEffect, useRef, useState } from "react";
import {
  Avatar,
  Box,
  CircularProgress,
  Icon,
  IconButton,
  Menu,
  MenuItem,
  Tooltip,
} from "@mui/material";
import { fh } from "actions/fhApi";
import { useAviso } from "./Avisos";

/**
 * Foto del colaborador. La imagen está protegida (requiere token), así que se descarga como blob;
 * se guarda en memoria por id + versión para no pedirla en cada render.
 */
const cache = new Map<string, Promise<string>>();

export const urlFoto = (id: number, version: string | number = "") => {
  const llave = `${id}:${version}`;
  if (!cache.has(llave)) {
    const p = fh.urlArchivo("getFotoColaborador", { id, v: version || undefined });
    p.catch(() => cache.delete(llave));
    cache.set(llave, p);
  }
  return cache.get(llave)!;
};

interface Props {
  id: number;
  nombre?: string;
  tieneFoto?: boolean;
  tamano?: number;
  version?: string | number;
}

export const FotoColaborador: React.FC<Props> = ({
  id,
  nombre = "",
  tieneFoto,
  tamano = 40,
  version,
}) => {
  const [src, setSrc] = useState<string | undefined>();
  useEffect(() => {
    let vivo = true;
    setSrc(undefined);
    if (tieneFoto) {
      urlFoto(id, version)
        .then((u) => vivo && setSrc(u))
        .catch(() => undefined);
    }
    return () => {
      vivo = false;
    };
  }, [id, tieneFoto, version]);
  const iniciales = nombre
    .split(" ")
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0])
    .join("")
    .toUpperCase();
  return (
    <Avatar
      src={src}
      alt={nombre}
      sx={{ width: tamano, height: tamano, bgcolor: "primary.main", fontSize: tamano * 0.38 }}
    >
      {iniciales}
    </Avatar>
  );
};

/** Foto con menú para cambiarla o quitarla (FH o el propio colaborador). */
export const EditarFoto: React.FC<{
  id: number;
  nombre: string;
  tieneFoto: boolean;
  editable: boolean;
  onCambio: () => void;
}> = ({ id, nombre, tieneFoto, editable, onCambio }) => {
  const aviso = useAviso();
  const input = useRef<HTMLInputElement>(null);
  const [menu, setMenu] = useState<HTMLElement | null>(null);
  const [subiendo, setSubiendo] = useState(false);
  const [version, setVersion] = useState(Date.now());

  const subir = async (archivo?: File | null) => {
    if (!archivo) return;
    setSubiendo(true);
    try {
      await fh.upload("subirFotoColaborador", { id_colaborador: id, foto: archivo });
      setVersion(Date.now());
      aviso.exito("Foto actualizada.");
      onCambio();
    } catch (e) {
      aviso.error(e);
    } finally {
      setSubiendo(false);
      if (input.current) input.current.value = "";
    }
  };
  const quitar = async () => {
    setMenu(null);
    try {
      await fh.del("eliminarFotoColaborador", { id_colaborador: id });
      aviso.exito("Foto eliminada.");
      onCambio();
    } catch (e) {
      aviso.error(e);
    }
  };

  return (
    <Box position="relative" width={72} height={72}>
      <FotoColaborador
        id={id}
        nombre={nombre}
        tieneFoto={tieneFoto}
        tamano={72}
        version={version}
      />
      {subiendo && (
        <CircularProgress
          size={72}
          sx={{ position: "absolute", top: 0, left: 0, color: "primary.main" }}
        />
      )}
      {editable && (
        <>
          <Tooltip title={tieneFoto ? "Cambiar o quitar foto" : "Agregar foto"}>
            <IconButton
              size="small"
              onClick={(e) => (tieneFoto ? setMenu(e.currentTarget) : input.current?.click())}
              sx={{
                position: "absolute",
                right: -6,
                bottom: -6,
                background: "#fff",
                border: "1px solid #d0d7de",
                "&:hover": { background: "#f0f2f5" },
              }}
            >
              <Icon fontSize="small">photo_camera</Icon>
            </IconButton>
          </Tooltip>
          <input
            ref={input}
            hidden
            type="file"
            accept="image/jpeg,image/png,image/webp"
            onChange={(e) => subir(e.target.files?.[0])}
          />
          <Menu anchorEl={menu} open={!!menu} onClose={() => setMenu(null)}>
            <MenuItem
              onClick={() => {
                setMenu(null);
                input.current?.click();
              }}
            >
              Cambiar foto
            </MenuItem>
            <MenuItem onClick={quitar} sx={{ color: "#c62828" }}>
              Quitar foto
            </MenuItem>
          </Menu>
        </>
      )}
    </Box>
  );
};

export default FotoColaborador;
