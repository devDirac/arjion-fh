interface DataRow {
  id?: any;
  path?: any;
  estatus?: number;
}

export interface AccionesTableProps {
  enAccion: (accion: any) => void;
  row: DataRow;
  titulo?: boolean;
  tit?: string;
  esListaInventario?: boolean;
  esListaRequisicion?: boolean;
  esListaProveedores?: boolean;
  esListaCotizaciones?: boolean;
  esListaDocumentos?: boolean;
  esListaRequisicionEstadisticas?: boolean;
}

export interface DinamicTableProps {
  data: any;
  titulo?: string;
  actions?: boolean;
  enAccion?: (accion: string, row: any, idPermiso?: number) => void;
  columnsToShow?: any;
  canSearch?: boolean;
  columnsOrder?: string[];
  clickEnRow?: boolean;
  showCheckBox?: boolean;
  enCheckBox?: (rows: any) => void;
  sinFiltro?: boolean;
  sinExport?: boolean;
  selectableRowSelected?: (row: any) => boolean;
  esListaInventario?: boolean;
  esListaRequisicion?: boolean;
  esListaProveedores?: boolean;
  esListaCotizaciones?: boolean;
  esListaDocumentos?: boolean;
  esListaRequisicionEstadisticas?: boolean;
}
