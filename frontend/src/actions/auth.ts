import { Sesion } from "types/fh";

export const SET_USER = "SET_USER";
export const SET_SESION = "SET_SESION";
export const RESET_STATE = "RESET_STATE";

// Se conserva por compatibilidad con la plantilla de Compras
export const setUser = (user: any) => ({ type: SET_USER, value: user });

export const setSesion = (sesion: Sesion) => ({ type: SET_SESION, value: sesion });

export const resetState = () => ({ type: RESET_STATE });
