import { CampoFH } from "./Formulario";

/** Campos del colaborador agrupados por sección; los usan el alta por pasos y la edición del expediente. */
export const camposPersonales: CampoFH[] = [
  { nombre: "nombre", etiqueta: "Nombre(s)", requerido: true, ancho: 4 },
  { nombre: "apellido_paterno", etiqueta: "Apellido paterno", requerido: true, ancho: 4 },
  { nombre: "apellido_materno", etiqueta: "Apellido materno", ancho: 4 },
  {
    nombre: "genero",
    etiqueta: "Género",
    tipo: "select",
    ancho: 4,
    opciones: [
      { valor: "M", etiqueta: "Masculino" },
      { valor: "F", etiqueta: "Femenino" },
      { valor: "X", etiqueta: "Otro / prefiere no decir" },
    ],
  },
  { nombre: "fecha_nacimiento", etiqueta: "Fecha de nacimiento", tipo: "fecha", ancho: 4 },
  { nombre: "no_dependientes", etiqueta: "Dependientes económicos", tipo: "numero", ancho: 4 },
  { nombre: "curp", etiqueta: "CURP", mayusculas: true, ancho: 4 },
  { nombre: "rfc", etiqueta: "RFC", mayusculas: true, ancho: 4 },
  { nombre: "nss", etiqueta: "NSS", ancho: 4, ayuda: "11 dígitos" },
  {
    nombre: "tipo_sangre",
    etiqueta: "Tipo de sangre",
    tipo: "select",
    ancho: 4,
    opciones: ["O+", "O-", "A+", "A-", "B+", "B-", "AB+", "AB-"].map((t) => ({
      valor: t,
      etiqueta: t,
    })),
  },
  { nombre: "alergias", etiqueta: "Alergias o condiciones médicas", tipo: "area_texto", ancho: 8 },
];

export const camposContacto: CampoFH[] = [
  { nombre: "correo", etiqueta: "Correo institucional", tipo: "correo", ancho: 6 },
  { nombre: "correo_personal", etiqueta: "Correo personal", tipo: "correo", ancho: 6 },
  { nombre: "celular", etiqueta: "Celular", ancho: 4 },
  { nombre: "telefono", etiqueta: "Teléfono", ancho: 4 },
  { nombre: "telefono_empresa", etiqueta: "Teléfono de oficina", ancho: 3 },
  { nombre: "extension", etiqueta: "Ext.", ancho: 3 },
];

export const camposLaborales: CampoFH[] = [
  { nombre: "no_control", etiqueta: "No. de control", ancho: 4 },
  {
    nombre: "usuario",
    etiqueta: "Usuario para entrar",
    ancho: 4,
    ayuda: "Si lo dejas vacío, se genera al activar (inicial + apellido)",
  },
  { nombre: "fecha_ingreso", etiqueta: "Fecha de ingreso", tipo: "fecha", ancho: 4 },
  {
    nombre: "id_area",
    etiqueta: "Adscripción: empresa, dirección y área",
    tipo: "area",
    ancho: 12,
  },
  { nombre: "id_puesto", etiqueta: "Puesto", tipo: "catalogo", catalogo: "puestos", ancho: 4 },
  { nombre: "id_jefe_inmediato", etiqueta: "Jefe inmediato", tipo: "colaborador", ancho: 6 },
  {
    nombre: "id_ubicacion",
    etiqueta: "Ubicación física",
    tipo: "catalogo",
    catalogo: "ubicaciones",
    ancho: 3,
  },
  {
    nombre: "id_transporte",
    etiqueta: "Transporte",
    tipo: "catalogo",
    catalogo: "transportes",
    ancho: 3,
  },
  { nombre: "rfid", etiqueta: "RFID", ancho: 4 },
  {
    nombre: "sueldo_contrato",
    etiqueta: "Sueldo de contrato (mensual)",
    tipo: "numero",
    ancho: 4,
    ayuda:
      "Queda en el historial. Un aumento con autorización de Dirección General se solicita en la pestaña Sueldo",
  },
];

export const camposEscolaridad: CampoFH[] = [
  {
    nombre: "id_escolaridad",
    etiqueta: "Último grado de estudios",
    tipo: "catalogo",
    catalogo: "escolaridades",
    ancho: 4,
  },
  {
    nombre: "estatus_titulo",
    etiqueta: "Estatus",
    tipo: "select",
    ancho: 4,
    opciones: [
      { valor: "TITULADO", etiqueta: "Titulado" },
      { valor: "PASANTE", etiqueta: "Pasante" },
      { valor: "TRUNCO", etiqueta: "Trunco" },
    ],
  },
  { nombre: "titulo_abrev", etiqueta: "Abreviatura (Ing., Lic.)", ancho: 4 },
  { nombre: "titulo_profesional", etiqueta: "Título profesional", ancho: 12 },
];

/** El domicilio se edita como objeto aparte; nombres con prefijo "domicilio." */
export const camposDomicilio: CampoFH[] = [
  {
    nombre: "codigo_postal",
    etiqueta: "Código postal",
    ancho: 3,
    ayuda: "Al escribir 5 dígitos se sugiere la colonia",
  },
  { nombre: "colonia", etiqueta: "Colonia", ancho: 5 },
  { nombre: "municipio", etiqueta: "Municipio / alcaldía", ancho: 4 },
  { nombre: "estado", etiqueta: "Estado", ancho: 4 },
  { nombre: "calle", etiqueta: "Calle", ancho: 4 },
  { nombre: "numero_ext", etiqueta: "No. ext.", ancho: 2 },
  { nombre: "numero_int", etiqueta: "No. int.", ancho: 2 },
  { nombre: "contacto_emergencia_nombre", etiqueta: "Contacto de emergencia", ancho: 6 },
  { nombre: "contacto_emergencia_telefono", etiqueta: "Teléfono de emergencia", ancho: 3 },
  { nombre: "contacto_emergencia_parentesco", etiqueta: "Parentesco", ancho: 3 },
];

export const CAMPOS_COLABORADOR = [
  ...camposPersonales,
  ...camposContacto,
  ...camposLaborales,
  ...camposEscolaridad,
].map((c) => c.nombre);

/** Solo los campos que acepta la API (quita relaciones y campos calculados). */
export const datosParaApi = (valores: Record<string, any>) => {
  const datos: Record<string, any> = {};
  CAMPOS_COLABORADOR.forEach((c) => {
    if (c in valores) datos[c] = valores[c];
  });
  return datos;
};
