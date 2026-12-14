import React, { useEffect, useRef } from "react";
import { Box, Chip, Divider, Icon, IconButton, Tooltip, Typography } from "@mui/material";

/**
 * Editor de texto enriquecido sencillo (negritas, cursivas, listas, ligas) para el cuerpo del correo.
 * Usa contentEditable; el servidor limpia el HTML (sin scripts, estilos ni eventos).
 */
const BOTONES = [
  { cmd: "bold", icono: "format_bold", titulo: "Negritas" },
  { cmd: "italic", icono: "format_italic", titulo: "Cursivas" },
  { cmd: "underline", icono: "format_underlined", titulo: "Subrayado" },
  { cmd: "insertUnorderedList", icono: "format_list_bulleted", titulo: "Viñetas" },
  { cmd: "insertOrderedList", icono: "format_list_numbered", titulo: "Lista numerada" },
  { cmd: "createLink", icono: "link", titulo: "Insertar liga" },
  { cmd: "removeFormat", icono: "format_clear", titulo: "Quitar formato" },
];

const EditorCorreo: React.FC<{
  valor: string;
  onCambio: (html: string) => void;
  variables?: string[];
}> = ({ valor, onCambio, variables = [] }) => {
  const caja = useRef<HTMLDivElement>(null);

  // Solo se escribe el HTML desde fuera cuando cambia por algo que no fue el usuario (p. ej. limpiar)
  useEffect(() => {
    if (caja.current && caja.current.innerHTML !== valor) {
      caja.current.innerHTML = valor;
    }
  }, [valor]);

  const ejecutar = (cmd: string) => {
    caja.current?.focus();
    if (cmd === "createLink") {
      const url = window.prompt("Dirección de la liga (https://...)");
      if (!url) return;
      document.execCommand(cmd, false, url);
    } else {
      document.execCommand(cmd, false);
    }
    onCambio(caja.current?.innerHTML || "");
  };

  const insertar = (texto: string) => {
    caja.current?.focus();
    document.execCommand("insertText", false, texto);
    onCambio(caja.current?.innerHTML || "");
  };

  return (
    <Box sx={{ border: "1px solid #d0d7de", borderRadius: 2, overflow: "hidden" }}>
      <Box
        display="flex"
        alignItems="center"
        flexWrap="wrap"
        gap={0.5}
        px={1}
        py={0.5}
        sx={{ background: "#f6f8fa" }}
      >
        {BOTONES.map((b) => (
          <Tooltip key={b.cmd} title={b.titulo}>
            <IconButton
              size="small"
              onMouseDown={(e) => e.preventDefault()}
              onClick={() => ejecutar(b.cmd)}
            >
              <Icon fontSize="small">{b.icono}</Icon>
            </IconButton>
          </Tooltip>
        ))}
        {variables.length > 0 && (
          <>
            <Divider orientation="vertical" flexItem sx={{ mx: 1 }} />
            <Typography variant="caption" color="text.secondary" mr={0.5}>
              Insertar:
            </Typography>
            {variables.map((v) => (
              <Tooltip
                key={v}
                title={AYUDA_VARIABLES[v] || "Se reemplaza por el dato de cada destinatario"}
              >
                <Chip
                  size="small"
                  label={v}
                  onMouseDown={(e) => e.preventDefault()}
                  onClick={() => insertar(v)}
                  sx={{ cursor: "pointer" }}
                />
              </Tooltip>
            ))}
          </>
        )}
      </Box>
      <Box
        ref={caja}
        contentEditable
        suppressContentEditableWarning
        onInput={() => onCambio(caja.current?.innerHTML || "")}
        sx={{
          minHeight: 220,
          p: 2,
          outline: "none",
          fontSize: 14,
          lineHeight: 1.5,
          "& ul, & ol": { pl: 3 },
          "&:empty:before": { content: '"Escribe el mensaje..."', color: "#8c959f" },
        }}
      />
    </Box>
  );
};

/** Qué pone cada variable en el correo de cada destinatario (también funcionan en el asunto). */
const AYUDA_VARIABLES: Record<string, string> = {
  "{nombre}": "Su nombre de pila. Ej.: «Hola {nombre}» → «Hola Iván»",
  "{nombre_completo}": "Su nombre con apellidos",
  "{puesto}": "Su puesto actual",
  "{area}": "Su área",
};

export default EditorCorreo;
