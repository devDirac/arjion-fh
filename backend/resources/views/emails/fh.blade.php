@php
    // Logo: incrustado en el correo (se ve aunque el servidor no sea público); en la vista previa va como data URI
    $rutaLogo = resource_path('correo/logo-arjion.png');
    $logo = isset($message) ? $message->embed($rutaLogo) : 'data:image/png;base64,' . base64_encode(file_get_contents($rutaLogo));
    $fuente = "'Inter','Segoe UI',Roboto,Helvetica,Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<title>{{ $asunto }}</title>
<style>
  .fh-texto p { margin: 0 0 14px; }
  .fh-texto a { color: #4F46E5; text-decoration: underline; }
  .fh-texto h1, .fh-texto h2, .fh-texto h3, .fh-texto h4 { color: #0F172A; line-height: 1.3; margin: 22px 0 10px; }
  .fh-texto h1 { font-size: 22px; } .fh-texto h2 { font-size: 19px; } .fh-texto h3 { font-size: 17px; }
  .fh-texto ul, .fh-texto ol { margin: 0 0 14px; padding-left: 22px; }
  .fh-texto li { margin-bottom: 6px; }
  .fh-texto blockquote { margin: 0 0 14px; padding: 10px 16px; border-left: 3px solid #4F46E5; background: #F5F7FB; color: #334155; }
  .fh-texto table { border-collapse: collapse; margin: 0 0 14px; }
  .fh-texto td, .fh-texto th { border: 1px solid #E6E9F0; padding: 6px 10px; font-size: 14px; }
  .fh-texto th { background: #F8FAFC; text-align: left; }
  .fh-texto hr { border: 0; border-top: 1px solid #E6E9F0; margin: 22px 0; }
  @media (max-width: 620px) {
    .fh-tarjeta { width: 100% !important; border-radius: 0 !important; }
    .fh-relleno { padding-left: 22px !important; padding-right: 22px !important; }
    .fh-etiqueta { display: none !important; }
  }
</style>
</head>
<body style="margin:0;padding:0;background-color:#F5F7FB;">
@if (!empty($preheader))
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#F5F7FB;font-size:1px;line-height:1px;">{{ $preheader }}</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F5F7FB" style="background-color:#F5F7FB;">
<tr><td align="center" style="padding:32px 12px;">

  <table role="presentation" class="fh-tarjeta" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;background-color:#FFFFFF;border:1px solid #E6E9F0;border-radius:14px;overflow:hidden;">

    {{-- Encabezado --}}
    <tr><td bgcolor="#0F172A" class="fh-relleno" style="background-color:#0F172A;padding:26px 40px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
          <td valign="middle"><img src="{{ $logo }}" width="118" alt="Arjion" style="display:block;width:118px;height:auto;border:0;"></td>
          <td valign="middle" align="right" class="fh-etiqueta" style="font-family:{!! $fuente !!};font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#94A3B8;">
            Factor Humano
          </td>
        </tr>
      </table>
    </td></tr>
    <tr><td style="font-size:0;line-height:0;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
        <td bgcolor="#4F46E5" width="72%" height="4" style="background-color:#4F46E5;height:4px;font-size:0;line-height:0;">&nbsp;</td>
        <td bgcolor="#0EA5E9" width="28%" height="4" style="background-color:#0EA5E9;height:4px;font-size:0;line-height:0;">&nbsp;</td>
      </tr></table>
    </td></tr>

    {{-- Contenido --}}
    <tr><td class="fh-relleno fh-contenido" style="padding:36px 40px 30px;font-family:{!! $fuente !!};font-size:15px;line-height:1.65;color:#334155;">
      @if (!empty($titulo))
        <h1 style="margin:0 0 18px;font-size:22px;line-height:1.3;color:#0F172A;font-weight:700;">{{ $titulo }}</h1>
      @endif
      <div class="fh-texto">{!! $contenido !!}</div>
      @if (!empty($boton['url']))
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:26px 0 6px;">
          <tr><td bgcolor="#4F46E5" style="background-color:#4F46E5;border-radius:8px;">
            <a href="{{ $boton['url'] }}" target="_blank" style="display:inline-block;padding:12px 24px;font-family:{!! $fuente !!};font-size:14px;font-weight:600;color:#FFFFFF;text-decoration:none;border-radius:8px;">{{ $boton['texto'] ?? 'Ir a Factor Humano' }}</a>
          </td></tr>
        </table>
      @endif
    </td></tr>

    {{-- Pie --}}
    <tr><td bgcolor="#F8FAFC" class="fh-relleno" style="background-color:#F8FAFC;border-top:1px solid #E6E9F0;padding:22px 40px;font-family:{!! $fuente !!};font-size:12px;line-height:1.6;color:#64748B;">
      <strong style="color:#0F172A;font-weight:600;">{{ config('fh.correo_firma') }}</strong><br>
      {{ config('fh.correo_pie') }}
    </td></tr>
  </table>

  <table role="presentation" width="600" class="fh-tarjeta" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;">
    <tr><td align="center" style="padding:18px 12px 0;font-family:{!! $fuente !!};font-size:11px;color:#94A3B8;">
      © {{ date('Y') }} DIRAC · Mensaje automático, por favor no respondas a este correo.
    </td></tr>
  </table>

</td></tr>
</table>
</body>
</html>
