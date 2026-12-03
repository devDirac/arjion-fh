import { alpha, createTheme } from "@mui/material/styles";

/**
 * Tema propio del módulo (ya no usa el de la plantilla de Compras):
 * fondo claro, tarjetas con borde fino, tipografía Inter, índigo como color de marca
 * y barra lateral oscura. Todos los colores salen de aquí; las pantallas usan los tokens
 * (primary.main, text.secondary, divider...) en lugar de valores fijos.
 */
export const marca = {
  indigo: "#4F46E5",
  indigoOscuro: "#4338CA",
  cielo: "#0EA5E9",
  lateral: "#0F172A",
  lateralTexto: "#94A3B8",
  lateralActivo: "#1E293B",
  fondo: "#F5F7FB",
  borde: "#E6E9F0",
  texto: "#0F172A",
  textoSuave: "#64748B",
};

export const anchoLateral = 264;

// `as any`: la plantilla declara en ThemeOptions campos obligatorios propios (boxShadows, borders...) que aquí no se usan
const temaFH = createTheme({
  palette: {
    mode: "light",
    primary: {
      main: marca.indigo,
      dark: marca.indigoOscuro,
      light: "#818CF8",
      contrastText: "#fff",
    },
    secondary: { main: marca.cielo, contrastText: "#fff" },
    success: { main: "#16A34A", light: "#DCFCE7", dark: "#15803D" },
    warning: { main: "#D97706", light: "#FEF3C7", dark: "#B45309" },
    error: { main: "#DC2626", light: "#FEE2E2", dark: "#B91C1C" },
    info: { main: "#0284C7", light: "#E0F2FE", dark: "#0369A1" },
    background: { default: marca.fondo, paper: "#FFFFFF" },
    text: { primary: marca.texto, secondary: marca.textoSuave },
    divider: marca.borde,
    // la plantilla amplía el tipo de la paleta con colores propios que este tema no usa
  } as any,
  shape: { borderRadius: 10 },
  typography: {
    fontFamily: '"Inter", "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
    h1: { fontWeight: 700, fontSize: "2rem", letterSpacing: "-0.02em" },
    h2: { fontWeight: 700, fontSize: "1.75rem", letterSpacing: "-0.02em" },
    h3: { fontWeight: 700, fontSize: "1.5rem", letterSpacing: "-0.01em" },
    h4: { fontWeight: 700, fontSize: "1.375rem", letterSpacing: "-0.01em" },
    h5: { fontWeight: 650, fontSize: "1.125rem" },
    h6: { fontWeight: 650, fontSize: "1rem" },
    subtitle1: { fontWeight: 600 },
    subtitle2: { fontWeight: 600, fontSize: "0.8125rem" },
    body1: { fontSize: "0.9375rem" },
    body2: { fontSize: "0.875rem" },
    caption: { fontSize: "0.75rem" },
    button: { textTransform: "none", fontWeight: 600, letterSpacing: 0 },
    overline: { fontWeight: 700, letterSpacing: "0.08em", fontSize: "0.6875rem" },
  },
  components: {
    MuiCssBaseline: {
      styleOverrides: {
        body: { backgroundColor: marca.fondo },
        "*::-webkit-scrollbar": { width: 10, height: 10 },
        "*::-webkit-scrollbar-thumb": {
          background: "#CBD5E1",
          borderRadius: 8,
          border: `2px solid ${marca.fondo}`,
        },
      },
    },
    MuiButton: {
      defaultProps: { disableElevation: true },
      styleOverrides: {
        root: { borderRadius: 8, paddingInline: 14 },
        sizeSmall: { paddingInline: 10 },
        outlined: {
          borderColor: marca.borde,
          backgroundColor: "#fff",
          "&:hover": { backgroundColor: "#F8FAFC" },
        },
      },
    },
    MuiIconButton: { styleOverrides: { root: { borderRadius: 8 } } },
    MuiCard: {
      defaultProps: { elevation: 0 },
      styleOverrides: { root: { border: `1px solid ${marca.borde}`, borderRadius: 14 } },
    },
    MuiPaper: { styleOverrides: { rounded: { borderRadius: 12 } } },
    MuiTextField: { defaultProps: { size: "small" } },
    MuiOutlinedInput: {
      styleOverrides: {
        root: {
          backgroundColor: "#fff",
          "& .MuiOutlinedInput-notchedOutline": { borderColor: "#D7DCE5" },
          "&:hover .MuiOutlinedInput-notchedOutline": { borderColor: "#A5B4FC" },
        },
      },
    },
    MuiInputLabel: { styleOverrides: { root: { fontSize: "0.875rem" } } },
    MuiFormHelperText: { styleOverrides: { root: { marginLeft: 2 } } },
    MuiChip: {
      styleOverrides: {
        root: { fontWeight: 600, borderRadius: 8 },
        sizeSmall: { height: 24, fontSize: "0.75rem" },
      },
    },
    MuiTableHead: {
      styleOverrides: {
        root: {
          "& .MuiTableCell-head": {
            backgroundColor: "#F8FAFC",
            color: marca.textoSuave,
            fontWeight: 600,
            fontSize: "0.75rem",
            textTransform: "uppercase",
            letterSpacing: "0.04em",
            borderBottom: `1px solid ${marca.borde}`,
          },
        },
      },
    },
    MuiTableCell: { styleOverrides: { root: { borderBottom: `1px solid ${marca.borde}` } } },
    MuiTableRow: {
      styleOverrides: {
        root: { "&.MuiTableRow-hover:hover": { backgroundColor: alpha(marca.indigo, 0.04) } },
      },
    },
    MuiTabs: {
      styleOverrides: {
        root: { minHeight: 44, borderBottom: `1px solid ${marca.borde}` },
        indicator: { height: 3, borderRadius: 3 },
      },
    },
    MuiTab: {
      styleOverrides: {
        root: {
          textTransform: "none",
          fontWeight: 600,
          minHeight: 44,
          color: marca.textoSuave,
          "&.Mui-selected": { color: marca.indigo },
        },
      },
    },
    MuiDialog: { styleOverrides: { paper: { borderRadius: 16 } } },
    MuiDialogTitle: {
      styleOverrides: {
        root: {
          fontWeight: 700,
          fontSize: "1.0625rem",
          borderBottom: `1px solid ${marca.borde}`,
          paddingBlock: 14,
        },
      },
    },
    MuiDialogActions: {
      styleOverrides: { root: { borderTop: `1px solid ${marca.borde}`, padding: "12px 20px" } },
    },
    MuiAlert: { styleOverrides: { root: { borderRadius: 10, alignItems: "center" } } },
    MuiTooltip: {
      styleOverrides: {
        tooltip: { backgroundColor: marca.lateral, fontSize: "0.75rem", borderRadius: 6 },
      },
    },
    MuiLinearProgress: { styleOverrides: { root: { borderRadius: 4 } } },
    MuiMenu: {
      styleOverrides: {
        paper: { border: `1px solid ${marca.borde}`, boxShadow: "0 10px 30px rgba(15,23,42,.08)" },
      },
    },
    MuiAvatar: { styleOverrides: { root: { fontWeight: 700 } } },
  },
} as any);

export default temaFH;
