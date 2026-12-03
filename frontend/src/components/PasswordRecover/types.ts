export interface usePasswordRecoverProps {
  procesando: boolean;
  enAccion: (data: { correo: string }) => void;
}