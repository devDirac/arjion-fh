@extends('fh.pdf.layout')
@php($v = fn ($x) => filled($x) ? $x : '—')
@section('contenido')
<h1>Solicitud de Empleo</h1>

<table class="datos">
    <tr><td class="et">Puesto</td><td>{{ $v($c->puesto?->nombre) }}</td><td class="et">Fecha de ingreso</td><td>{{ $c->fecha_ingreso?->format('d/m/Y') ?? '—' }}</td></tr>
    <tr><td class="et">Área</td><td>{{ $v($c->area?->nombre) }}</td><td class="et">Sueldo</td><td>{{ $sensibles && $c->sueldo_contrato !== null ? '$' . number_format((float) $c->sueldo_contrato, 2) : '—' }}</td></tr>
</table>

<h2>Datos personales</h2>
<table class="datos">
    <tr><td class="et">Nombre</td><td colspan="3"><b>{{ $c->nombre_completo }}</b></td></tr>
    <tr><td class="et">Fecha de nacimiento</td><td>{{ $c->fecha_nacimiento?->format('d/m/Y') ?? '—' }}@if($c->fecha_nacimiento) ({{ $c->fecha_nacimiento->age }} años)@endif</td>
        <td class="et">Género</td><td>{{ ['M' => 'Masculino', 'F' => 'Femenino', 'X' => 'No binario'][$c->genero] ?? '—' }}</td></tr>
    <tr><td class="et">CURP</td><td>{{ $sensibles ? $v($c->curp) : '—' }}</td><td class="et">RFC</td><td>{{ $sensibles ? $v($c->rfc) : '—' }}</td></tr>
    <tr><td class="et">NSS</td><td>{{ $sensibles ? $v($c->nss) : '—' }}</td><td class="et">Dependientes</td><td>{{ $v($c->no_dependientes) }}</td></tr>
    <tr><td class="et">Correo personal</td><td>{{ $v($c->correo_personal) }}</td><td class="et">Celular</td><td>{{ $v($c->celular) }}</td></tr>
    <tr><td class="et">Teléfono</td><td>{{ $v($c->telefono) }}</td><td class="et">Escolaridad</td><td>{{ $v($c->escolaridad?->nombre) }} {{ $c->estatus_titulo ? '(' . mb_strtolower($c->estatus_titulo) . ')' : '' }}</td></tr>
</table>

<h2>Domicilio y contacto de emergencia</h2>
@php($d = $c->domicilio)
<table class="datos">
    <tr><td class="et">Domicilio</td><td colspan="3">
        @if($d){{ trim($d->calle . ' ' . $d->numero_ext . ($d->numero_int ? ' int. ' . $d->numero_int : '')) }}, {{ $d->colonia }}, {{ $d->municipio }}, {{ $d->estado }}, C.P. {{ $d->codigo_postal }}@else — @endif
    </td></tr>
    <tr><td class="et">Avisar a</td><td>{{ $v($d?->contacto_emergencia_nombre) }}</td><td class="et">Teléfono / parentesco</td><td>{{ $v($d?->contacto_emergencia_telefono) }} {{ $d?->contacto_emergencia_parentesco ? '· ' . $d->contacto_emergencia_parentesco : '' }}</td></tr>
</table>

<h2>Escolaridad</h2>
<table class="lista">
    <tr><th>Nivel</th><th>Institución</th><th>Carrera</th><th>Periodo</th><th>Estatus</th></tr>
    @forelse($educacion as $e)
    <tr><td>{{ $v($e->escolaridad?->nombre) }}</td><td>{{ $e->institucion }}</td><td>{{ $v($e->carrera) }}</td>
        <td>{{ $e->fecha_inicio?->format('m/Y') ?? '' }} – {{ $e->fecha_fin?->format('m/Y') ?? '' }}</td><td>{{ $v($e->estatus_titulo) }}</td></tr>
    @empty
    <tr><td colspan="5" class="muted">Sin registros</td></tr>
    @endforelse
</table>

<h2>Experiencia laboral</h2>
<table class="lista">
    <tr><th>Empresa</th><th>Puesto</th><th>Periodo</th><th>Funciones</th></tr>
    @forelse($experiencia as $e)
    <tr><td>{{ $e->empresa }}</td><td>{{ $e->puesto }}</td>
        <td>{{ $e->fecha_inicio?->format('m/Y') ?? '' }} – {{ $e->fecha_fin?->format('m/Y') ?? 'actual' }}</td><td>{{ $v($e->funciones) }}</td></tr>
    @empty
    <tr><td colspan="4" class="muted">Sin registros</td></tr>
    @endforelse
</table>

<h2>Idiomas, certificaciones y cursos</h2>
<table class="lista">
    <tr><th style="width:22%">Tipo</th><th>Descripción</th><th style="width:20%">Fecha / nivel</th></tr>
    @foreach($idiomas as $i)<tr><td>Idioma</td><td>{{ $i->idioma }}</td><td>{{ ucfirst(mb_strtolower($i->nivel)) }}</td></tr>@endforeach
    @foreach($certificaciones as $ce)<tr><td>Certificación</td><td>{{ $ce->certificacion?->nombre }} {{ $ce->folio ? '· ' . $ce->folio : '' }}</td><td>{{ $ce->fecha_obtencion?->format('d/m/Y') ?? '—' }}</td></tr>@endforeach
    @foreach($cursos as $cu)<tr><td>Curso</td><td>{{ $cu->nombre }} {{ $cu->institucion ? '· ' . $cu->institucion : '' }}</td><td>{{ $cu->fecha_fin?->format('d/m/Y') ?? '—' }}</td></tr>@endforeach
    @if($idiomas->isEmpty() && $certificaciones->isEmpty() && $cursos->isEmpty())<tr><td colspan="3" class="muted">Sin registros</td></tr>@endif
</table>

<p style="margin-top:14px; font-size:8.5pt">Declaro que la información proporcionada es verídica y autorizo su verificación.</p>
<table class="firmas" style="margin-top:20px">
    <tr><td></td><td><div class="linea">{{ $c->nombre_completo }}<br><span class="muted">Firma del solicitante</span></div></td><td></td></tr>
</table>
@endsection
