// useDinamicTable.ts
import type { DinamicTableProps } from "./types";
import { Tooltip, Chip, Box, IconButton } from "@mui/material";
import AccionesTable from "./AccionesTable";
import { useMaterialUIController } from "context";
import _ from "lodash";
import { columnsNames } from "./columnsNames";
import moment from "moment";
import { useCallback, useEffect, useState } from "react";
import PreviewIcon from "@mui/icons-material/Preview";

export const useDinamicTable = (props: DinamicTableProps) => {
  const [data, setData] = useState<any[]>(props?.data || []);
  const [controller] = useMaterialUIController();
  const { darkMode } = controller;

  const estatusRequisicion = [
    {
      id: 1,
      tipo: "Creada",
      variant: "filled" as const,
      colorChip: "#1d80c2" as const,
      colorTexto: "#fff" as const,
    },
    {
      id: 2,
      tipo: "Autorizada Jefe Inmediato",
      variant: "filled" as const,
      colorChip: "#e09706" as const,
      colorTexto: "#000" as const,
    },
    {
      id: 3,
      tipo: "Autorizada Director de Area",
      variant: "filled" as const,
      colorChip: "#e09706" as const,
      colorTexto: "#000" as const,
    },
    {
      id: 4,
      tipo: "Autorizada DAF",
      variant: "filled" as const,
      colorChip: "#edfc1c" as const,
      colorTexto: "#000" as const,
    },
    {
      id: 5,
      tipo: "Autorizada DG",
      variant: "filled" as const,
      colorChip: "#edfc1c" as const,
      colorTexto: "#000" as const,
    },
    {
      id: 6,
      tipo: "Atendida",
      variant: "filled" as const,
      colorChip: "#2cad46" as const,
      colorTexto: "#010b02" as const,
    },
    {
      id: 7,
      tipo: "Rechazada",
      variant: "filled" as const,
      colorChip: "#cf190f" as const,
      colorTexto: "#fff" as const,
    },
  ];

  const estatusOrdenCompra = [
    {
      id: 1,
      tipo: "Generada",
      variant: "filled" as const,
      colorChip: "#1d80c2" as const,
      colorTexto: "#fff" as const,
    },
    {
      id: 2,
      tipo: "Enviada",
      variant: "filled" as const,
      colorChip: "#e09706" as const,
      colorTexto: "#000" as const,
    },
    {
      id: 4,
      tipo: "Aceptada",
      variant: "filled" as const,
      colorChip: "#e09706" as const,
      colorTexto: "#000" as const,
    },
    {
      id: 5,
      tipo: "Surtida",
      variant: "filled" as const,
      colorChip: "#2cad46" as const,
      colorTexto: "#000" as const,
    },
    {
      id: 6,
      tipo: "Rechazada",
      variant: "filled" as const,
      colorChip: "#edfc1c" as const,
      colorTexto: "#000" as const,
    },
    {
      id: 7,
      tipo: "XML Validado",
      variant: "filled" as const,
      colorChip: "#2cad46" as const,
      colorTexto: "#010b02" as const,
    },
  ];

  const esNumero = (valor: any) => {
    const valorLimpio = (valor + "").replace(/[%$,\s]/g, "");
    return !isNaN(Number(valorLimpio));
  };

  // Renderiza el valor de cada celda
  const renderCell = (value: any, row: any, key: string) => {
    if (key === "estatus" || key === "activo") {
      return (
        <Chip
          label={value === 1 || value === true ? "Activo" : "Inactivo"}
          color={value === 1 || value === true ? "success" : "error"}
          size="small"
        />
      );
    }
    if (key === "disponibilidad") {
      return (
        <Chip
          label={value === 1 || value === true ? "Disponible" : "No disponible"}
          color={value === 1 || value === true ? "success" : "error"}
          size="small"
        />
      );
    }
    if (key === "computo") {
      return (
        <Chip
          label={value === 1 ? "Equipo de cómputo" : "No es cómputo"}
          color={value === 1 ? "info" : "default"}
          size="small"
        />
      );
    }
    if (key === "subido") {
      return (
        <Chip
          label={value === 1 ? "Registrado" : "Sin registrar"}
          color={value === 1 ? "success" : "error"}
          size="small"
        />
      );
    }
    if (key === "detalles") {
      const totalProductos = value.length;
      return (
        <Chip
          label={`${totalProductos} producto${value !== 1 ? "s" : ""}`}
          color="primary"
          size="small"
          variant="outlined"
        />
      );
    }
    if (key === "estatus_requisicion") {
      return estatusRequisicionChip(value);
    }
    if (key === "estatus_orden") {
      return estatusOrdenCompraChip(value);
    }
    if (key === "total_proveedores") {
      return (
        <Chip
          label={`${value} proveedor${value !== 1 ? "es" : ""}`}
          color="default"
          size="small"
          variant="outlined"
        />
      );
    }

    if (key === "proveedores_respondidos") {
      return (
        <Chip label={`${value} respondido${value !== 1 ? "s" : ""}`} color="success" size="small" />
      );
    }

    if (key === "id_requisicion" && props?.esListaCotizaciones) {
      return datosRequisicionCotizacion(value, row);
    }

    if (key === "proveedores_pendientes") {
      return (
        <Chip
          label={`${value} pendiente${value !== 1 ? "s" : ""}`}
          color={value > 0 ? "warning" : "success"}
          size="small"
        />
      );
    }

    const isDate = ["linea_base", "fecha_inicio", "fecha_fin", "fecha_final"].includes(key);
    const isDateTime = key === "fecha_registro";

    let text =
      value === 0
        ? "0"
        : isDate
        ? moment(value || "").format("DD/MM/YYYY")
        : isDateTime
        ? moment(value || "").format("DD/MM/YYYY HH:mm")
        : value ?? "";

    return (
      <Tooltip title={String(text)}>
        <span style={{ whiteSpace: "nowrap", overflow: "hidden", textOverflow: "ellipsis" }}>
          {String(text)}
        </span>
      </Tooltip>
    );
  };

  const estatusRequisicionChip = (id_estatus_requisicion: number) => {
    const estatusRequisicionText = estatusRequisicion.find(
      (e: any) => e?.id === id_estatus_requisicion
    );
    return (
      <Box sx={{ display: "flex", justifyContent: "center", width: "100%" }}>
        <Chip
          label={estatusRequisicionText?.tipo || ""}
          variant={estatusRequisicionText?.variant}
          sx={{
            display: "flex",
            justifyContent: "center",
            alignItems: "center",
            width: "max-content",
            backgroundColor: estatusRequisicionText?.colorChip || "#e0e0e0",
            color: estatusRequisicionText?.colorTexto,
          }}
        />
      </Box>
    );
  };

  const estatusOrdenCompraChip = (id_estatus_orden_compra: number) => {
    const estatusOrdenCompraText = estatusOrdenCompra.find(
      (e: any) => e?.id === id_estatus_orden_compra
    );
    return (
      <Box sx={{ display: "flex", justifyContent: "center", width: "100%" }}>
        <Chip
          label={estatusOrdenCompraText?.tipo || ""}
          variant={estatusOrdenCompraText?.variant}
          sx={{
            display: "flex",
            justifyContent: "center",
            alignItems: "center",
            width: "max-content",
            backgroundColor: estatusOrdenCompraText?.colorChip || "#e0e0e0",
            color: estatusOrdenCompraText?.colorTexto,
          }}
        />
      </Box>
    );
  };

  const datosRequisicionCotizacion = (value: any, row: any) => {
    return (
      <Tooltip title="Ver requisición">
        <Box sx={{ display: "flex", alignItems: "center", gap: 1 }}>
          <IconButton
            size="small"
            onClick={() => props?.enAccion && props?.enAccion("ver_requisicion", row)}
            sx={{ color: darkMode ? "#fff" : "#1d80c2" }}
          >
            <PreviewIcon fontSize="large" />
          </IconButton>
        </Box>
      </Tooltip>
    );
  };

  const buildMDColumns = () => {
    if (!props?.data?.length) return { columns: [], rows: [] };

    const rawKeys = Object.keys(props.data[0]);
    const keys = props?.columnsOrder
      ? props.columnsOrder.filter((k) => rawKeys.includes(k))
      : props?.columnsToShow
      ? rawKeys.filter((k) => props.columnsToShow.includes(k))
      : rawKeys;

    const actionColumn = props?.actions
      ? [
          {
            Header: "Herramientas",
            accessor: "__acciones__",
            align: "center" as const,
            width: "50px",
            disableSortBy: true,
          },
        ]
      : [];

    const dataColumns = keys.map((key) => ({
      Header:
        columnsNames.find((c: any) => c?.id === key)?.value ||
        (key[0].toUpperCase() + key.substring(1)).replaceAll("_", " "),
      accessor: key,
      align: esNumero(props.data[0]?.[key]) ? ("center" as const) : ("left" as const),
    }));

    const columns = [...actionColumn, ...dataColumns];

    const rows = data.map((item) => {
      const row: Record<string, any> = {};

      if (props?.actions) {
        row["__acciones__"] = (
          <AccionesTable
            esListaDocumentos={props?.esListaDocumentos}
            esListaInventario={props?.esListaInventario}
            esListaRequisicion={props?.esListaRequisicion}
            esListaProveedores={props?.esListaProveedores}
            esListaCotizaciones={props?.esListaCotizaciones}
            esListaRequisicionEstadisticas={props?.esListaRequisicionEstadisticas}
            row={item}
            tit={props?.titulo}
            titulo={props?.titulo === "Herramientas"}
            enAccion={(accion) => props?.enAccion && props?.enAccion(accion, item)}
          />
        );
      }

      keys.forEach((key) => {
        row[key] = renderCell(item[key], item, key);
      });
      row["__searchText__"] = keys
        .map((key) => String(item[key] ?? ""))
        .join(" ")
        .toLowerCase();

      return row;
    });

    return { columns, rows };
  };

  const handleFiltro = useCallback(
    (textoFiltrar: string) => {
      if (props.canSearch) return;
      const text_ = textoFiltrar
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "");

      if (_.isEmpty(text_)) {
        setData(props?.data || []);
        return;
      }

      const rawKeys = Object.keys((props?.data || [])?.[0] || {});
      const columnsToFilter = rawKeys.filter((e) => !e.includes("id") && !e.includes("fecha"));

      setData(
        (props?.data || []).filter((c: any) => {
          return columnsToFilter.some(
            (key) =>
              typeof c?.[key] === "string" &&
              c[key]
                .toLowerCase()
                .normalize("NFD")
                .replace(/[\u0300-\u036f]/g, "")
                .includes(text_.trim())
          );
        })
      );
    },
    [props?.data, props?.canSearch]
  );

  useEffect(() => {
    setData(props?.data || []);
  }, [props?.data]);

  return {
    darkMode,
    handleFiltro,
    data,
    buildMDColumns,
  };
};
