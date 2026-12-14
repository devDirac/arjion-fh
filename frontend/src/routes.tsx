/**
 * Menú del módulo de Factor Humano. Cada opción declara los permisos que la muestran
 * ("permisos": basta con tener uno). Sin "permisos" = visible para cualquier usuario con sesión.
 */
export interface OpcionMenu {
  key: string;
  name: string;
  icon: string; // nombre de ícono de Material Icons
  route?: string;
  permisos?: string[];
  collapse?: OpcionMenu[];
}

const routes: OpcionMenu[] = [
  { key: "inicio", name: "Inicio", icon: "home", route: "/fh/inicio" },
  {
    key: "colaboradores",
    name: "Colaboradores",
    icon: "groups",
    permisos: ["colaboradores.ver", "organigrama.ver", "correos.enviar"],
    collapse: [
      {
        key: "padron",
        name: "Padrón",
        icon: "list",
        route: "/fh/colaboradores",
        permisos: ["colaboradores.ver"],
      },
      {
        key: "alta",
        name: "Registrar colaborador",
        icon: "person_add",
        route: "/fh/colaboradores/nuevo",
        permisos: ["colaboradores.crear"],
      },
      {
        key: "organigrama",
        name: "Organigrama",
        icon: "account_tree",
        route: "/fh/organigrama",
        permisos: ["organigrama.ver"],
      },
      {
        key: "correos",
        name: "Envío de correos",
        icon: "forward_to_inbox",
        route: "/fh/correos",
        permisos: ["correos.enviar"],
      },
    ],
  },
  {
    key: "movimientos",
    name: "Movimientos",
    icon: "swap_horiz",
    collapse: [
      {
        key: "autorizaciones",
        name: "Mis autorizaciones",
        icon: "task_alt",
        route: "/fh/autorizaciones",
      },
      {
        key: "transferencias",
        name: "Transferencias",
        icon: "move_up",
        route: "/fh/transferencias",
        permisos: ["transferencias.ver", "transferencias.solicitar"],
      },
      {
        key: "incidencias",
        name: "Incidencias",
        icon: "event_busy",
        route: "/fh/incidencias",
        permisos: ["incidencias.ver", "incidencias.registrar", "incidencias.equipo"],
      },
    ],
  },
  {
    key: "reclutamiento",
    name: "Reclutamiento",
    icon: "person_search",
    permisos: ["requisiciones.ver", "requisiciones.solicitar", "requisiciones.atender"],
    collapse: [
      {
        key: "requisiciones",
        name: "Requisiciones",
        icon: "assignment_ind",
        route: "/fh/requisiciones",
        permisos: ["requisiciones.ver", "requisiciones.solicitar", "requisiciones.atender"],
      },
      {
        key: "nueva-requisicion",
        name: "Nueva requisición",
        icon: "post_add",
        route: "/fh/requisiciones/nueva",
        permisos: ["requisiciones.solicitar"],
      },
    ],
  },
  {
    key: "configuracion",
    name: "Configuración",
    icon: "settings",
    permisos: ["catalogos.editar", "seguridad.administrar", "modulos.asignar"],
    collapse: [
      {
        key: "catalogos",
        name: "Catálogos",
        icon: "category",
        route: "/fh/catalogos",
        permisos: ["catalogos.editar"],
      },
      {
        key: "horarios",
        name: "Horarios",
        icon: "schedule",
        route: "/fh/horarios",
        permisos: ["catalogos.editar"],
      },
      {
        key: "seguridad",
        name: "Roles, permisos y flujos",
        icon: "admin_panel_settings",
        route: "/fh/seguridad",
        permisos: ["seguridad.administrar"],
      },
      {
        key: "accesos-modulos",
        name: "Accesos a módulos",
        icon: "apps",
        route: "/fh/accesos-modulos",
        permisos: ["modulos.asignar"],
      },
    ],
  },
];

/** Opciones visibles según los permisos del usuario. */
export const menuVisible = (puede: (...p: string[]) => boolean): OpcionMenu[] =>
  routes
    .filter((r) => !r.permisos || puede(...r.permisos))
    .map((r) => ({
      ...r,
      collapse: r.collapse?.filter((c) => !c.permisos || puede(...c.permisos)),
    }))
    .filter((r) => !r.collapse || r.collapse.length > 0);

export default routes;
