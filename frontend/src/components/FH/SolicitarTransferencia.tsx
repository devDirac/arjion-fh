import React from "react";
import { Alert } from "@mui/material";
import { ModalFormulario } from "./Formulario";
import { useAviso } from "./Avisos";
import { fh } from "actions/fhApi";
import { Colaborador, Transferencia } from "types/fh";

/**
 * Solicitud de transferencia entre áreas/direcciones y/o de proyecto principal.
 * La autorizan el director de la dirección que recibe y la Dirección General. Con porcentaje < 100
 * solo una parte del tiempo pasa al proyecto destino.
 */
const SolicitarTransferencia: React.FC<{
  abierto: boolean;
  colaborador?: Colaborador | null;
  onCerrar: () => void;
  onHecho: (t: Transferencia) => void;
}> = ({ abierto, colaborador, onCerrar, onHecho }) => {
  const aviso = useAviso();
  const tieneEquipo = (colaborador?.subordinados_directos || 0) > 0;
  return (
    <ModalFormulario
      abierto={abierto}
      titulo={
        colaborador ? `Transferir a ${colaborador.nombre_completo}` : "Solicitar transferencia"
      }
      descripcion={
        <Alert severity="info">
          Indica el proyecto destino, el área destino o ambos. Con menos de 100% el colaborador
          reparte su tiempo: por ejemplo, 50% sigue en su proyecto actual y 50% pasa al nuevo. La
          autorizan el director de la dirección que recibe y la Dirección General; no cambia nada
          hasta la última autorización y se aplica en la fecha efectiva.
          {colaborador &&
            ` Hoy: ${colaborador.area?.nombre || "sin área"} · ${
              colaborador.asignaciones_vigentes?.find((a) => a.es_principal)?.proyecto?.nombre ||
              "sin proyecto"
            }.`}
        </Alert>
      }
      campos={[
        ...(colaborador
          ? []
          : [
              {
                nombre: "id_colaborador",
                etiqueta: "Colaborador",
                tipo: "colaborador" as const,
                requerido: true,
                ancho: 12 as const,
              },
            ]),
        {
          nombre: "id_proyecto_destino",
          etiqueta: "Proyecto destino",
          tipo: "catalogo",
          catalogo: "proyectos",
          ancho: 8,
        },
        {
          nombre: "porcentaje",
          etiqueta: "% del tiempo que se transfiere",
          tipo: "numero",
          ancho: 4,
          ayuda: "100 = cambia su proyecto principal. Menos = reparte su tiempo",
        },
        {
          nombre: "id_area_destino",
          etiqueta: "Área destino (solo si cambia de área; requiere 100%)",
          tipo: "area",
          ancho: 12,
        },
        {
          nombre: "id_puesto_destino",
          etiqueta: "Nuevo puesto (si cambia)",
          tipo: "catalogo",
          catalogo: "puestos",
          ancho: 6,
        },
        {
          nombre: "id_jefe_destino",
          etiqueta: "Nuevo jefe inmediato (si cambia)",
          tipo: "colaborador",
          ancho: 6,
        },
        ...(!colaborador || tieneEquipo
          ? [
              {
                nombre: "id_jefe_reemplazo",
                etiqueta: "¿A quién reportará su equipo?",
                tipo: "colaborador" as const,
                ancho: 6 as const,
                ayuda: "Obligatorio si tiene subordinados y cambia de dirección",
              },
            ]
          : []),
        {
          nombre: "fecha_efectiva",
          etiqueta: "Fecha efectiva",
          tipo: "fecha",
          requerido: true,
          ancho: 6,
        },
        {
          nombre: "sueldo_destino",
          etiqueta: "Nuevo sueldo (si cambia)",
          tipo: "numero",
          ancho: 4,
        },
        { nombre: "compensaciones_destino", etiqueta: "Compensaciones", tipo: "numero", ancho: 4 },
        { nombre: "viaticos_destino", etiqueta: "Viáticos", tipo: "numero", ancho: 4 },
        { nombre: "motivo", etiqueta: "Motivo", tipo: "area_texto", requerido: true, ancho: 12 },
      ]}
      iniciales={{ fecha_efectiva: new Date().toISOString().slice(0, 10), porcentaje: 100 }}
      textoGuardar="Solicitar"
      onCerrar={onCerrar}
      onGuardar={async (v) => {
        const t = await fh.post<Transferencia>("solicitarTransferencia", {
          ...v,
          id_colaborador: colaborador?.id ?? v.id_colaborador,
        });
        aviso.exito(
          t.estatus === "APLICADA"
            ? "Transferencia autorizada y aplicada."
            : t.estatus === "AUTORIZADA"
            ? "Transferencia autorizada; se aplicará en la fecha efectiva."
            : "Transferencia enviada a autorización."
        );
        onHecho(t);
      }}
    />
  );
};

export default SolicitarTransferencia;
