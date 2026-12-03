@extends('fh.pdf.layout')
@php($v = fn ($x) => filled($x) ? $x : '—')
@section('contenido')
<h1>Requisición de Factor Humano</h1>

<h2>Datos generales</h2>
<table class="datos">
    <tr><td class="et">Folio</td><td>{{ $r->folio }}</td><td class="et">Fecha de solicitud</td><td>{{ $r->created_at->timezone(config('fh.zona_horaria'))->format('d/m/Y') }}</td></tr>
    <tr><td class="et">Empresa</td><td>{{ $r->empresa->nombre }}</td><td class="et">Dirección</td><td>{{ $r->area->empresaDireccion->direccion->nombre }}</td></tr>
    <tr><td class="et">Área</td><td>{{ $r->area->nombre }}</td><td class="et">Solicitó</td><td>{{ $r->solicitante->nombre_completo }}</td></tr>
    <tr><td class="et">Estatus</td><td colspan="3">{{ $estatus }}</td></tr>
</table>

<h2>Vacante</h2>
<table class="datos">
    <tr><td class="et">Puesto</td><td>{{ $r->puesto->nombre }}</td><td class="et">Número de plazas</td><td>{{ $r->plazas }}</td></tr>
    <tr><td class="et">Tipo de vacante</td><td>{{ $r->tipo_vacante === 'NUEVA' ? 'Nueva creación' : 'Sustitución' }}@if($r->sustituye) de {{ $r->sustituye->nombre_completo }}@endif</td>
        <td class="et">Temporalidad</td><td>{{ ucfirst(mb_strtolower($r->temporalidad)) }}@if($r->duracion_meses) ({{ $r->duracion_meses }} meses)@endif</td></tr>
    <tr><td class="et">Proyecto</td><td>{{ $v($r->proyecto?->nombre) }}</td><td class="et">Lugar de trabajo</td><td>{{ $v($r->lugar_trabajo ?: $r->ubicacion?->nombre) }}</td></tr>
    <tr><td class="et">Fecha requerida</td><td>{{ $r->fecha_requerida?->format('d/m/Y') ?? '—' }}</td>
        <td class="et">Sueldo</td><td>Hasta ${{ number_format((float) $r->sueldo_pretendido, 2) }}
            @if($r->sueldo_autorizado !== null)<br><b>Autorizado: ${{ number_format((float) $r->sueldo_autorizado, 2) }}</b>@endif</td></tr>
</table>
<p><b>Justificación</b></p>
<div class="texto">{{ $r->justificacion }}</div>

<h2>Requisitos de competencia</h2>
<table class="datos">
    <tr><td class="et">Educación</td><td>{{ $v($r->escolaridad?->nombre) }}</td></tr>
    <tr><td class="et">Experiencia</td><td>{{ $v($r->experiencia) }}</td></tr>
    <tr><td class="et">Formación</td><td>{{ $v($r->formacion) }}</td></tr>
    <tr><td class="et">Habilidades</td><td>{{ $v($r->habilidades) }}</td></tr>
</table>

<h2>Laborales</h2>
<table class="datos">
    <tr><td class="et">Funciones que desarrollará</td><td>{{ $r->funciones }}</td></tr>
    <tr><td class="et">Actividades ocasionales</td><td>{{ $v($r->actividades_ocasionales) }}</td></tr>
    <tr><td class="et">Requiere equipo de cómputo</td><td>{{ $r->requiere_computo ? 'Sí' : 'No' }}</td></tr>
    <tr><td class="et">Reportará a</td><td>{{ $v($r->jefe?->nombre_completo) }}</td></tr>
    <tr><td class="et">Entrevistará</td><td>{{ $v($r->entrevistador?->nombre_completo) }}</td></tr>
    <tr><td class="et">Especialidad</td><td>{{ $v($r->especialidad) }}</td></tr>
    <tr><td class="et">Características especiales</td><td>{{ $v($r->caracteristicas_especiales) }}</td></tr>
</table>

<h2>Firmas</h2>
<table class="firmas">
    <tr>
        <td>
            <div class="digital">Firmado digitalmente<br>{{ $r->created_at->timezone(config('fh.zona_horaria'))->format('d/m/Y H:i') }}</div>
            <div class="linea">{{ $r->solicitante->nombre_completo }}<br><span class="muted">Elaboró</span></div>
        </td>
        @foreach($firmas as $f)
        <td>
            @if($f['estatus'] === 'AUTORIZADA')
                <div class="digital">Autorizado digitalmente<br>{{ $f['fecha'] }}</div>
            @elseif($f['estatus'] === 'RECHAZADA')
                <div class="pendiente">Rechazado {{ $f['fecha'] }}</div>
            @else
                <div class="pendiente">{{ $f['estatus'] === 'CANCELADA' ? 'Cancelado' : 'Pendiente' }}</div>
            @endif
            <div class="linea">{{ $f['nombre'] }}<br><span class="muted">{{ $f['cargo'] }}</span></div>
        </td>
        @endforeach
    </tr>
</table>
@foreach($firmas as $f)
    @if($f['comentario'])<p class="muted" style="font-size:8pt">{{ $f['cargo'] }}: {{ $f['comentario'] }}</p>@endif
@endforeach
@endsection
