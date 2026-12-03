<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $titulo }}</title>
<style>
    @page { margin: 22mm 16mm 24mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1f2933; line-height: 1.35; }
    header { position: fixed; top: -16mm; left: 0; right: 0; height: 14mm; border-bottom: 2px solid #1a3a6b; }
    header .empresa { font-size: 11pt; font-weight: bold; color: #1a3a6b; }
    header .doc { font-size: 8.5pt; color: #52606d; }
    header .folio { position: absolute; right: 0; top: 0; text-align: right; font-size: 9pt; }
    footer { position: fixed; bottom: -18mm; left: 0; right: 0; height: 14mm; border-top: 1px solid #cbd2d9; font-size: 7pt; color: #52606d; text-align: right; padding-top: 4px; }
    h1 { font-size: 13pt; color: #1a3a6b; margin: 0 0 8px 0; text-align: center; }
    h2 { font-size: 10pt; background: #1a3a6b; color: #fff; padding: 3px 6px; margin: 12px 0 0 0; }
    table { width: 100%; border-collapse: collapse; }
    table.datos td { border: 1px solid #cbd2d9; padding: 4px 6px; vertical-align: top; }
    table.datos td.et { background: #f0f4f8; width: 24%; font-weight: bold; font-size: 8.5pt; }
    table.lista th { background: #f0f4f8; border: 1px solid #cbd2d9; padding: 4px; font-size: 8.5pt; text-align: left; }
    table.lista td { border: 1px solid #cbd2d9; padding: 4px; font-size: 8.5pt; vertical-align: top; }
    .texto { border: 1px solid #cbd2d9; padding: 6px; min-height: 28px; white-space: pre-line; }
    .firmas td { width: 33%; text-align: center; padding: 26px 8px 0 8px; vertical-align: bottom; font-size: 8.5pt; }
    .firmas .linea { border-top: 1px solid #1f2933; padding-top: 3px; }
    .digital { font-size: 7.5pt; color: #3e7c17; }
    .pendiente { font-size: 7.5pt; color: #b44d12; }
    .muted { color: #7b8794; }
    p { margin: 6px 0; }
</style>
</head>
<body>
<header>
    <div class="empresa">{{ $empresa ?? 'Arjion' }}</div>
    <div class="doc">Factor Humano · {{ $titulo }}</div>
    @isset($folio)<div class="folio"><b>{{ $folio }}</b><br><span class="muted">Generado {{ now()->timezone(config('fh.zona_horaria'))->format('d/m/Y H:i') }}</span></div>@endisset
</header>
<footer>
    @if(!empty($formato['clave']))<b>Formatos</b> ID: {{ $formato['clave'] }}. Revisión: No. {{ $formato['revision'] ?: '—' }}. Fecha: {{ $formato['fecha'] ?: '—' }}. C.c.p. R-2<br>@endif
    Este documento es propiedad de <b>{{ $empresa ?? 'la empresa' }}</b> y no deberá ser reproducido sin previa autorización por escrito.
</footer>
<main>
@yield('contenido')
</main>
</body>
</html>
