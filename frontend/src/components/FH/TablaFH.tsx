import React from "react";
import {
  Box,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TablePagination,
  TableRow,
  Typography,
} from "@mui/material";

export interface ColumnaFH<T> {
  campo: string;
  titulo: string;
  render?: (fila: T) => React.ReactNode;
  ancho?: number | string;
  alinear?: "left" | "right" | "center";
}

interface Props<T> {
  columnas: ColumnaFH<T>[];
  filas: T[];
  acciones?: (fila: T) => React.ReactNode;
  onFila?: (fila: T) => void;
  vacio?: string;
  // Paginación del servidor (Laravel paginate). Sin esto se muestran todas las filas.
  paginacion?: {
    pagina: number;
    total: number;
    porPagina: number;
    onPagina: (p: number) => void;
    onPorPagina?: (n: number) => void;
  };
  denso?: boolean;
}

const valor = (fila: any, campo: string) =>
  campo.split(".").reduce((o, k) => (o == null ? o : o[k]), fila);

/** Tabla simple y consistente para todo el módulo. */
function TablaFH<T extends { id?: number | string }>({
  columnas,
  filas,
  acciones,
  onFila,
  vacio,
  paginacion,
  denso,
}: Props<T>) {
  return (
    <Box>
      <TableContainer
        sx={{ border: "1px solid", borderColor: "divider", borderRadius: 2.5, bgcolor: "#fff" }}
      >
        <Table
          size={denso ? "small" : "medium"}
          sx={{ "& thead": { display: "table-header-group" } }}
        >
          <TableHead>
            <TableRow>
              {columnas.map((c) => (
                <TableCell
                  key={c.campo}
                  sx={{ width: c.ancho, whiteSpace: "nowrap" }}
                  align={c.alinear}
                >
                  {c.titulo}
                </TableCell>
              ))}
              {acciones && (
                <TableCell sx={{ width: 1 }} align="right">
                  Acciones
                </TableCell>
              )}
            </TableRow>
          </TableHead>
          <TableBody>
            {filas.length === 0 && (
              <TableRow>
                <TableCell colSpan={columnas.length + (acciones ? 1 : 0)}>
                  <Typography variant="body2" color="text.secondary" align="center" py={2}>
                    {vacio || "Sin registros."}
                  </Typography>
                </TableCell>
              </TableRow>
            )}
            {filas.map((f, i) => (
              <TableRow
                key={(f.id as any) ?? i}
                hover
                onClick={onFila ? () => onFila(f) : undefined}
                sx={{
                  cursor: onFila ? "pointer" : "default",
                  "&:last-child td": { borderBottom: 0 },
                }}
              >
                {columnas.map((c) => (
                  <TableCell key={c.campo} align={c.alinear}>
                    {c.render ? c.render(f) : valor(f, c.campo) ?? "—"}
                  </TableCell>
                ))}
                {acciones && (
                  <TableCell
                    align="right"
                    onClick={(e) => e.stopPropagation()}
                    sx={{ whiteSpace: "nowrap" }}
                  >
                    {acciones(f)}
                  </TableCell>
                )}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </TableContainer>
      {paginacion && (
        <TablePagination
          component="div"
          count={paginacion.total}
          page={paginacion.pagina - 1}
          rowsPerPage={paginacion.porPagina}
          rowsPerPageOptions={paginacion.onPorPagina ? [25, 50, 100] : [paginacion.porPagina]}
          onPageChange={(_, p) => paginacion.onPagina(p + 1)}
          onRowsPerPageChange={(e) => paginacion.onPorPagina?.(Number(e.target.value))}
          labelRowsPerPage="Por página"
          labelDisplayedRows={({ from, to, count }) => `${from}–${to} de ${count}`}
        />
      )}
    </Box>
  );
}

export default TablaFH;
