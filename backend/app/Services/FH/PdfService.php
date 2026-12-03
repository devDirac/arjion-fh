<?php

namespace App\Services\FH;

use App\Models\FH\Autorizacion;
use App\Models\FH\Colaborador;
use App\Models\FH\Requisicion;
use App\Models\FH\RequisicionCandidato;
use App\Support\NumeroALetras;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/** Formatos impresos del proceso de contratación: requisición, notificación de alta y solicitud de empleo. */
class PdfService
{
    private const ESTATUS_REQUISICION = [
        'POR_AUTORIZAR' => 'Por autorizar', 'AUTORIZADA' => 'Autorizada · en reclutamiento', 'RECHAZADA' => 'Rechazada',
        'CANCELADA' => 'Cancelada', 'CUBIERTA' => 'Cubierta',
    ];

    public function requisicion(Requisicion $r): Response
    {
        $r->load(['empresa', 'area.empresaDireccion.direccion', 'puesto', 'proyecto', 'ubicacion', 'escolaridad', 'jefe', 'entrevistador',
            'sustituye', 'solicitante', 'autorizaciones.autorizador', 'autorizaciones.respondio', 'autorizaciones.rol', 'autorizaciones.empresa']);

        $firmas = $r->autorizaciones->map(fn (Autorizacion $a) => [
            'nombre' => $a->respondio?->nombre_completo ?? $a->autorizador?->nombre_completo
                ?? ($a->rol?->nombre . ($a->empresa ? ' · ' . $a->empresa->clave : '')),
            'cargo' => $this->cargo($a, $r),
            'estatus' => $a->estatus,
            'fecha' => $a->respondida_at?->timezone(config('fh.zona_horaria'))->format('d/m/Y H:i'),
            'comentario' => $a->comentario && !str_starts_with($a->comentario, 'Autorizado al solicitar') ? $a->comentario : null,
        ])->all();

        return $this->descargar('fh.pdf.requisicion', [
            'r' => $r, 'firmas' => $firmas, 'estatus' => self::ESTATUS_REQUISICION[$r->estatus] ?? $r->estatus,
        ], 'requisicion', $r->empresa->nombre, $r->folio, "Requisicion-{$r->folio}.pdf");
    }

    public function notificacionAlta(RequisicionCandidato $c, Colaborador $usuario): Response
    {
        $r = $c->requisicion->load(['empresa', 'area.empresaDireccion.direccion', 'area.empresaDireccion.director', 'puesto', 'proyecto', 'ubicacion', 'jefe']);
        $colaborador = $c->colaborador;
        $director = $r->area->empresaDireccion->director;
        $articulo = match ($colaborador?->genero) {
            'F' => 'La',
            'M' => 'El',
            default => 'El/La',
        };

        return $this->descargar('fh.pdf.notificacion_alta', [
            'c' => $c, 'r' => $r,
            'ciudad' => config('fh.ciudad_documentos'),
            'fecha' => $this->fechaLarga($c->fecha_notificacion ?? Carbon::today()),
            'de' => $usuario->nombre_completo,
            'para' => $director?->nombre_completo ?? $r->solicitante?->nombre_completo ?? '—',
            'paraArea' => $r->area->empresaDireccion->direccion->nombre,
            'articulo' => $articulo,
            'noControl' => $colaborador?->no_control,
            'puesto' => $r->puesto->nombre,
            'lugar' => $c->lugar_labores ?: ($r->lugar_trabajo ?: ($r->ubicacion?->nombre ?? $r->proyecto?->nombre ?? $r->area->nombre)),
            'sueldoLetra' => NumeroALetras::pesos($c->sueldo_base),
            'compensacionLetra' => NumeroALetras::pesos($c->compensacion),
        ], 'notificacion_alta', $r->empresa->nombre, $r->folio, 'Notificacion-alta-' . str($c->nombre_completo)->slug() . '.pdf');
    }

    public function solicitudEmpleo(Colaborador $c, bool $sensibles): Response
    {
        $c->load(['empresa', 'area', 'puesto', 'escolaridad', 'domicilio']);
        return $this->descargar('fh.pdf.solicitud_empleo', [
            'c' => $c,
            'sensibles' => $sensibles,
            'educacion' => $c->educacion()->with('escolaridad')->orderBy('fecha_inicio')->get(),
            'experiencia' => $c->experiencia()->orderByDesc('fecha_inicio')->get(),
            'idiomas' => $c->idiomas()->get(),
            'certificaciones' => $c->certificaciones()->with('certificacion')->get(),
            'cursos' => $c->cursos()->orderByDesc('fecha_fin')->get(),
        ], 'solicitud_empleo', $c->empresa?->nombre, $c->no_control ? "No. control {$c->no_control}" : null,
            'Solicitud-empleo-' . str($c->nombre_completo)->slug() . '.pdf');
    }

    /** Cargo con el que firma cada paso de autorización. */
    private function cargo(Autorizacion $a, Requisicion $r): string
    {
        if ($a->id_rol) {
            return $a->rol?->clave === AutorizacionService::ROL_DIRECTOR_GENERAL ? 'Dirección General' : ($a->rol?->nombre ?? 'Autorizó');
        }
        if ((int) $a->id_autorizador === (int) $r->area->empresaDireccion->id_director) {
            return 'Director de Área';
        }
        return 'Autorizó';
    }

    private function fechaLarga(Carbon $f): string
    {
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return $f->day . ' de ' . $meses[$f->month - 1] . ' de ' . $f->year;
    }

    private function descargar(string $vista, array $datos, string $formato, ?string $empresa, ?string $folio, string $archivo): Response
    {
        $html = view($vista, $datos + [
            'titulo' => match ($formato) {
                'requisicion' => 'Requisición de Factor Humano',
                'notificacion_alta' => 'Notificación de Alta y Contratación de Personal',
                default => 'Solicitud de Empleo',
            },
            'formato' => config("fh.formatos.{$formato}"),
            'empresa' => $empresa,
            'folio' => $folio,
        ])->render();

        $opciones = new Options();
        $opciones->set('defaultFont', 'DejaVu Sans');
        $opciones->set('isRemoteEnabled', false);
        $opciones->setChroot(base_path());
        $pdf = new Dompdf($opciones);
        $pdf->setPaper('letter');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $archivo . '"',
        ]);
    }
}
