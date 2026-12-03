<?php

namespace App\Http\Controllers\API\FH;

use App\Models\FH\Colaborador;
use App\Services\FH\BitacoraService;
use App\Services\FH\ExcelColaboradoresService;
use Illuminate\Http\Request;

/** Alta masiva de colaboradores desde Excel (plantilla con catálogos vigentes, revisión previa y confirmación). */
class ImportacionController extends FhController
{
    public function __construct(private ExcelColaboradoresService $excel)
    {
    }

    public function getPlantillaImportacion()
    {
        return $this->ejecutar(fn () => $this->excel->plantilla(), 'Error al generar la plantilla.', false);
    }

    /** confirmar=false: solo revisa y devuelve errores por renglón. confirmar=true: crea los renglones sin errores. */
    public function importarColaboradores(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $d = $this->validar($request, [
                'archivo' => 'required|file|max:10240|mimes:xlsx,xls,csv',
                'confirmar' => 'nullable|boolean',
                'activar' => 'nullable|boolean',
            ]);
            $resultado = $this->excel->importar($request->file('archivo'), (bool) ($d['confirmar'] ?? false), (bool) ($d['activar'] ?? false));
            if (!empty($d['confirmar'])) {
                BitacoraService::registrar('IMPORTAR_EXCEL', new Colaborador(),
                    "Importación de Excel: {$resultado['creados']} creados, {$resultado['activados']} activados, {$resultado['con_errores']} con errores",
                    null, ['archivo' => $request->file('archivo')->getClientOriginalName()]);
            }
            return $resultado;
        }, 'Error al importar el archivo.', false);
    }
}
