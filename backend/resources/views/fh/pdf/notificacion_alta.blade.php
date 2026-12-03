@extends('fh.pdf.layout')
@section('contenido')
<h1>Notificación de Alta y Contratación de Personal</h1>

<p style="text-align:right"><b>Lugar y fecha:</b> {{ $ciudad }}, {{ $fecha }}</p>

<table class="datos" style="margin-top:8px">
    <tr><td class="et">De</td><td>{{ $de }}</td><td class="et">Área</td><td>Factor Humano</td></tr>
    <tr><td class="et">Para</td><td>{{ $para }}</td><td class="et">Área</td><td>{{ $paraArea }}</td></tr>
</table>

<p style="margin-top:18px; text-align: justify; font-size:10.5pt; line-height:1.6">
    {{ $articulo }} <b>{{ $c->nombre_completo }}</b>@if($noControl) con el número de control <b>{{ $noControl }}</b>@endif,
    quien observa conformidad con los requisitos de formación y experiencia para el puesto de <b>{{ $puesto }}</b>,
    y quien deberá iniciar sus labores el día <b>{{ $c->fecha_inicio_labores?->format('d/m/Y') }}</b> en <b>{{ $lugar }}</b>,
    con un sueldo base de <b>${{ number_format((float) $c->sueldo_base, 2) }} ({{ $sueldoLetra }})</b>
    @if((float) $c->compensacion > 0)
        y una compensación fija de <b>${{ number_format((float) $c->compensacion, 2) }} ({{ $compensacionLetra }})</b>.
    @else
        y en caso de existir compensación fija, ésta será de <b>$0.00</b>.
    @endif
</p>

<table class="datos" style="margin-top:14px">
    <tr><td class="et">Requisición</td><td>{{ $r->folio }}</td><td class="et">Proyecto</td><td>{{ $r->proyecto?->nombre ?? '—' }}</td></tr>
    <tr><td class="et">Reportará a</td><td colspan="3">{{ $r->jefe?->nombre_completo ?? '—' }}</td></tr>
</table>

<table class="firmas" style="margin-top:40px">
    <tr>
        <td><div class="linea">{{ $de }}<br><span class="muted">Factor Humano</span></div></td>
        <td><div class="linea">{{ $para }}<br><span class="muted">{{ $paraArea }}</span></div></td>
        <td><div class="linea">{{ $c->nombre_completo }}<br><span class="muted">De conformidad</span></div></td>
    </tr>
</table>
@endsection
