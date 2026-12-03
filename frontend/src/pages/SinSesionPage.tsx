import React, { useState } from "react";
import {
  Alert,
  Box,
  Button,
  Collapse,
  Divider,
  Icon,
  InputAdornment,
  Link,
  TextField,
  Typography,
} from "@mui/material";
import { CampoPassword } from "components/FH/Acceso";
import { mensajeError } from "actions/fhApi";
import logo from "assets/images/arjion_b.png";
import { marca } from "tema/temaFH";

const PUNTOS = [
  ["badge", "Expediente digital completo de cada colaborador"],
  ["task_alt", "Autorizaciones con flujos configurables y delegación"],
  ["person_search", "Requisición de personal de punta a punta"],
  ["insights", "Excel, organigrama y envío masivo de comunicados"],
];

/**
 * Pantalla de entrada: usuario (o correo) y contraseña. Quien viene desde el menú de Arjion (?id=...)
 * entra directo sin pasar por aquí. En desarrollo también permite pegar un id cifrado o un token.
 */
const SinSesionPage: React.FC<{
  error?: string;
  onId: (id: string) => void;
  onToken: (token: string) => void;
  onUsuario: (usuario: string, password: string) => Promise<void>;
}> = ({ error, onId, onToken, onUsuario }) => {
  const [valor, setValor] = useState("");
  const [usuario, setUsuario] = useState("");
  const [password, setPassword] = useState("");
  const [entrando, setEntrando] = useState(false);
  const [errorLogin, setErrorLogin] = useState("");
  const [ayuda, setAyuda] = useState(false);
  const [verDesarrollo, setVerDesarrollo] = useState(false);
  const desarrollo = process.env.NODE_ENV === "development";

  const entrarConUsuario = async () => {
    if (!usuario.trim() || !password) {
      setErrorLogin("Escribe tu usuario y tu contraseña.");
      return;
    }
    setEntrando(true);
    setErrorLogin("");
    try {
      await onUsuario(usuario.trim(), password);
    } catch (e) {
      setErrorLogin(mensajeError(e));
      setPassword("");
    } finally {
      setEntrando(false);
    }
  };

  const entrar = () => {
    const v = valor.trim();
    if (!v) return;
    // Los tokens de Sanctum tienen la forma "<id>|<texto>"
    if (/^\d+\|/.test(v)) onToken(v);
    else onId(v);
  };

  return (
    <Box minHeight="100vh" display="flex" sx={{ background: marca.fondo }}>
      <Box
        sx={{
          flex: "0 0 44%",
          display: { xs: "none", md: "flex" },
          flexDirection: "column",
          justifyContent: "space-between",
          p: 6,
          color: "#fff",
          background: `radial-gradient(1200px 600px at -10% -10%, ${marca.indigo}55, transparent 60%), radial-gradient(800px 500px at 120% 120%, ${marca.cielo}40, transparent 60%), ${marca.lateral}`,
        }}
      >
        <Box component="img" src={logo} alt="Arjion" sx={{ width: 140 }} />
        <Box>
          <Typography variant="h2" sx={{ color: "#fff", maxWidth: 440, lineHeight: 1.15 }}>
            Factor Humano, en un solo lugar.
          </Typography>
          <Box mt={4} display="grid" gap={2}>
            {PUNTOS.map(([icono, texto]) => (
              <Box key={icono} display="flex" alignItems="center" gap={1.5}>
                <Box
                  sx={{
                    width: 36,
                    height: 36,
                    borderRadius: 2,
                    display: "grid",
                    placeItems: "center",
                    background: "rgba(255,255,255,.08)",
                    border: "1px solid rgba(255,255,255,.12)",
                  }}
                >
                  <Icon sx={{ fontSize: 20, color: "#A5B4FC" }}>{icono}</Icon>
                </Box>
                <Typography sx={{ color: marca.lateralTexto, fontSize: 15 }}>{texto}</Typography>
              </Box>
            ))}
          </Box>
        </Box>
        <Typography variant="caption" sx={{ color: marca.lateralTexto }}>
          Arjion V12.26
        </Typography>
      </Box>

      <Box flex={1} display="flex" alignItems="center" justifyContent="center" p={3}>
        <Box sx={{ width: "100%", maxWidth: 420 }}>
          <Typography variant="overline" color="primary">
            Arjion · Factor Humano
          </Typography>
          <Typography variant="h3" mt={0.5} mb={1}>
            Bienvenido
          </Typography>
          <Typography variant="body2" color="text.secondary" mb={3}>
            Entra con tu usuario y contraseña.
          </Typography>
          {(errorLogin || error) && (
            <Alert severity={errorLogin ? "error" : "warning"} sx={{ mb: 2 }}>
              {errorLogin || error}
            </Alert>
          )}
          <Box
            component="form"
            display="grid"
            gap={2}
            onSubmit={(e: React.FormEvent) => {
              e.preventDefault();
              entrarConUsuario();
            }}
          >
            <TextField
              fullWidth
              label="Usuario o correo"
              value={usuario}
              autoFocus
              autoComplete="username"
              onChange={(e) => setUsuario(e.target.value)}
              InputProps={{
                startAdornment: (
                  <InputAdornment position="start">
                    <Icon fontSize="small" sx={{ color: "text.secondary" }}>
                      person
                    </Icon>
                  </InputAdornment>
                ),
              }}
            />
            <CampoPassword
              etiqueta="Contraseña"
              valor={password}
              onCambio={setPassword}
              autoComplete="current-password"
            />
            <Button type="submit" fullWidth variant="contained" size="large" disabled={entrando}>
              {entrando ? "Entrando..." : "Entrar"}
            </Button>
          </Box>
          <Box mt={2} textAlign="center">
            <Link component="button" variant="body2" onClick={() => setAyuda((a) => !a)}>
              ¿Olvidaste tu contraseña o es tu primera vez?
            </Link>
          </Box>
          <Collapse in={ayuda}>
            <Alert severity="info" sx={{ mt: 2 }}>
              Factor Humano te entrega tu usuario y una contraseña temporal (también puede
              enviártela por correo). Al entrar por primera vez el sistema te pide cambiarla. Si la
              olvidaste, pídeles que te generen una nueva. Si entras desde el menú de Arjion, no
              necesitas contraseña.
            </Alert>
          </Collapse>
          {desarrollo && (
            <Box mt={3}>
              <Divider>
                <Link
                  component="button"
                  variant="caption"
                  color="text.secondary"
                  onClick={() => setVerDesarrollo((v) => !v)}
                >
                  Modo desarrollo
                </Link>
              </Divider>
            </Box>
          )}
          {desarrollo && verDesarrollo && (
            <Box
              mt={2}
              p={2.5}
              sx={{
                border: "1px dashed",
                borderColor: "divider",
                borderRadius: 3,
                bgcolor: "#fff",
              }}
            >
              <Box display="flex" alignItems="center" gap={1} mb={1}>
                <Icon color="primary" fontSize="small">
                  terminal
                </Icon>
                <Typography variant="subtitle2">Modo desarrollo</Typography>
              </Box>
              <Typography variant="caption" display="block" color="text.secondary" mb={1.5}>
                Pega el token o el id cifrado que imprime <code>php artisan fh:token 6</code> en la
                API.
              </Typography>
              <TextField
                fullWidth
                value={valor}
                onChange={(e) => setValor(e.target.value)}
                placeholder="1|abc...  o  id cifrado"
                onKeyDown={(e) => e.key === "Enter" && entrar()}
              />
              <Button fullWidth variant="contained" size="large" sx={{ mt: 1.5 }} onClick={entrar}>
                Entrar
              </Button>
            </Box>
          )}
        </Box>
      </Box>
    </Box>
  );
};

export default SinSesionPage;
