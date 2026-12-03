<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Area;
use App\Models\FH\Colaborador;
use App\Models\FH\Escolaridad;
use App\Models\FH\Proyecto;
use App\Models\FH\Puesto;
use App\Models\FH\Ubicacion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Padrón en Excel: exportación (según alcance) e importación masiva con plantilla.
 * La importación crea colaboradores en BORRADOR y, si se pide, intenta activarlos (si les falta algo, se quedan en borrador).
 */
class ExcelColaboradoresService
{
    /** llave => [encabezado, obligatorio, nota] — mismo orden en plantilla e importación. */
    public const COLUMNAS = [
        'no_control' => ['No. de control', false, 'Único por colaborador.'],
        'nombre' => ['Nombre', true, null],
        'apellido_paterno' => ['Apellido paterno', true, null],
        'apellido_materno' => ['Apellido materno', false, null],
        'genero' => ['Género', false, 'M, F o X.'],
        'fecha_nacimiento' => ['Fecha de nacimiento', false, 'dd/mm/aaaa'],
        'curp' => ['CURP', false, '18 caracteres, en mayúsculas.'],
        'rfc' => ['RFC', false, 'Con homoclave.'],
        'nss' => ['NSS', false, '11 dígitos.'],
        'correo' => ['Correo de la empresa', false, 'Único por colaborador.'],
        'correo_personal' => ['Correo personal', false, null],
        'celular' => ['Celular', false, null],
        'telefono_empresa' => ['Teléfono de la empresa', false, null],
        'extension' => ['Extensión', false, null],
        'escolaridad' => ['Escolaridad', false, 'Clave de la hoja Catálogos.'],
        'area' => ['Área', false, 'Código EMPRESA/DIRECCIÓN/ÁREA de la hoja Catálogos. Necesario para activar.'],
        'puesto' => ['Puesto', false, 'Clave de la hoja Catálogos. Necesario para activar.'],
        'proyecto_principal' => ['Proyecto principal', false, 'Clave de la hoja Catálogos. Necesario para activar.'],
        'jefe_inmediato' => ['Jefe inmediato', false, 'Correo o No. de control de un colaborador ACTIVO. Necesario para activar.'],
        'ubicacion' => ['Ubicación', false, 'Clave de la hoja Catálogos.'],
        'fecha_ingreso' => ['Fecha de ingreso', false, 'dd/mm/aaaa. Necesaria para activar.'],
        'sueldo_contrato' => ['Sueldo de contrato', false, 'Solo números.'],
        'calle' => ['Calle', false, null],
        'numero_ext' => ['Número exterior', false, null],
        'numero_int' => ['Número interior', false, null],
        'colonia' => ['Colonia', false, null],
        'municipio' => ['Municipio / alcaldía', false, null],
        'estado' => ['Estado', false, null],
        'codigo_postal' => ['Código postal', false, '5 dígitos.'],
    ];

    private const DOMICILIO = ['calle', 'numero_ext', 'numero_int', 'colonia', 'municipio', 'estado', 'codigo_postal'];
    private const FILAS_PLANTILLA = 1000;

    public function __construct(private ColaboradorService $colaboradores)
    {
    }

    /* ======================= Exportación ======================= */

    /**
     * @param Collection<Colaborador> $colaboradores
     * @param callable(Colaborador): bool $verSensibles
     */
    public function exportar(Collection $colaboradores, callable $verSensibles, bool $incluirSensibles): StreamedResponse
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet()->setTitle('Padrón');

        $columnas = ['No. de control', 'Nombre', 'Apellido paterno', 'Apellido materno', 'Estatus', 'Empresa', 'Dirección', 'Área',
            'Puesto', 'Proyecto principal', 'Proyectos adicionales', 'Jefe inmediato', 'Correo', 'Celular', 'Teléfono empresa',
            'Extensión', 'Ubicación', 'Escolaridad', 'Género', 'Fecha de nacimiento', 'Fecha de ingreso'];
        if ($incluirSensibles) {
            array_push($columnas, 'CURP', 'RFC', 'NSS', 'Sueldo de contrato');
        }
        $hoja->fromArray($columnas, null, 'A1');

        $fila = 2;
        foreach ($colaboradores as $c) {
            $principal = $c->asignacionesVigentes->firstWhere('es_principal', true);
            $adicionales = $c->asignacionesVigentes->where('es_principal', false)
                ->map(fn ($a) => $a->proyecto?->clave . ' (' . (float) $a->porcentaje . '%)')->implode(', ');
            $valores = [
                $c->no_control, $c->nombre, $c->apellido_paterno, $c->apellido_materno, $c->estatus, $c->empresa?->nombre,
                $c->area?->empresaDireccion?->direccion?->nombre, $c->area?->nombre, $c->puesto?->nombre,
                $principal ? "{$principal->proyecto?->clave} - {$principal->proyecto?->nombre} (" . (float) $principal->porcentaje . '%)' : null,
                $adicionales ?: null, $c->jefeInmediato?->nombre_completo, $c->correo, $c->celular, $c->telefono_empresa, $c->extension,
                $c->ubicacion?->nombre, $c->escolaridad?->nombre, $c->genero,
                $c->fecha_nacimiento ? ExcelDate::PHPToExcel($c->fecha_nacimiento) : null,
                $c->fecha_ingreso ? ExcelDate::PHPToExcel($c->fecha_ingreso) : null,
            ];
            if ($incluirSensibles) {
                $ver = $verSensibles($c);
                array_push($valores, $ver ? $c->curp : null, $ver ? $c->rfc : null, $ver ? $c->nss : null,
                    $ver && $c->sueldo_contrato !== null ? (float) $c->sueldo_contrato : null);
            }
            $hoja->fromArray($valores, null, "A{$fila}", true);
            // NSS y no. de control como texto para no perder ceros a la izquierda
            $hoja->setCellValueExplicit("A{$fila}", (string) $c->no_control, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            if ($incluirSensibles) {
                $hoja->setCellValueExplicit("X{$fila}", (string) ($verSensibles($c) ? $c->nss : ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $fila++;
        }

        $ultima = Coordinate::stringFromColumnIndex(count($columnas));
        $fin = max(2, $fila - 1);
        $hoja->getStyle("T2:U{$fin}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        if ($incluirSensibles) {
            $hoja->getStyle("Y2:Y{$fin}")->getNumberFormat()->setFormatCode('"$"#,##0.00');
        }
        $this->estiloEncabezado($hoja, "A1:{$ultima}1");
        $hoja->setAutoFilter("A1:{$ultima}" . max(1, $fila - 1));
        $hoja->freezePane('C2');
        foreach (range(1, count($columnas)) as $i) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        return $this->descargar($libro, 'Padron-colaboradores-' . now()->format('Ymd-Hi') . '.xlsx');
    }

    /* ======================= Plantilla ======================= */

    public function plantilla(): StreamedResponse
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet()->setTitle('Colaboradores');
        $catalogos = $libro->createSheet()->setTitle('Catálogos');
        $instrucciones = $libro->createSheet()->setTitle('Instrucciones');

        // Encabezados con nota
        $i = 1;
        foreach (self::COLUMNAS as [$titulo, $obligatorio, $nota]) {
            $celda = Coordinate::stringFromColumnIndex($i) . '1';
            $hoja->setCellValue($celda, $titulo . ($obligatorio ? ' *' : ''));
            if ($nota) {
                $hoja->getComment($celda)->getText()->createText($nota);
            }
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(max(14, mb_strlen($titulo) + 4));
            $i++;
        }
        $ultima = Coordinate::stringFromColumnIndex(count(self::COLUMNAS));
        $this->estiloEncabezado($hoja, "A1:{$ultima}1");
        $hoja->freezePane('D2');
        // Texto en columnas que pierden ceros o se convierten solas
        foreach (['no_control', 'curp', 'rfc', 'nss', 'celular', 'telefono_empresa', 'extension', 'codigo_postal', 'numero_ext', 'numero_int'] as $llave) {
            $col = $this->columna($llave);
            $hoja->getStyle("{$col}2:{$col}" . (self::FILAS_PLANTILLA + 1))->getNumberFormat()->setFormatCode('@');
        }
        foreach (['fecha_nacimiento', 'fecha_ingreso'] as $llave) {
            $col = $this->columna($llave);
            $hoja->getStyle("{$col}2:{$col}" . (self::FILAS_PLANTILLA + 1))->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }

        // Catálogos vigentes con listas desplegables
        $listas = [
            'area' => ['Área (código)', 'Descripción', $this->areas()->map(fn ($a) => [$a['codigo'], $a['descripcion']])],
            'puesto' => ['Puesto (clave)', 'Nombre', Puesto::where('estatus', 1)->orderBy('nombre')->get()->map(fn ($p) => [$p->clave, $p->nombre])],
            'proyecto_principal' => ['Proyecto (clave)', 'Nombre', Proyecto::where('estatus', 1)->orderBy('clave')->get()->map(fn ($p) => [$p->clave, $p->nombre])],
            'escolaridad' => ['Escolaridad (clave)', 'Nombre', Escolaridad::where('estatus', 1)->orderBy('valor')->get()->map(fn ($e) => [$e->clave, $e->nombre])],
            'ubicacion' => ['Ubicación (clave)', 'Nombre', Ubicacion::where('estatus', 1)->orderBy('nombre')->get()->map(fn ($u) => [$u->clave, $u->nombre])],
            'genero' => ['Género', 'Significado', collect([['M', 'Masculino'], ['F', 'Femenino'], ['X', 'No binario']])],
        ];
        $col = 1;
        foreach ($listas as $llave => [$t1, $t2, $filas]) {
            $c1 = Coordinate::stringFromColumnIndex($col);
            $c2 = Coordinate::stringFromColumnIndex($col + 1);
            $catalogos->setCellValue("{$c1}1", $t1)->setCellValue("{$c2}1", $t2);
            $catalogos->fromArray($filas->values()->all(), null, "{$c1}2", true);
            $this->estiloEncabezado($catalogos, "{$c1}1:{$c2}1");
            $catalogos->getColumnDimension($c1)->setAutoSize(true);
            $catalogos->getColumnDimension($c2)->setAutoSize(true);
            if ($filas->isNotEmpty()) {
                $rango = "'Catálogos'!\${$c1}\$2:\${$c1}\$" . ($filas->count() + 1);
                $this->lista($hoja, $this->columna($llave), $rango);
            }
            $col += 3;
        }

        $instrucciones->fromArray([
            ['Importación de colaboradores · Arjion Factor Humano'],
            [''],
            ['1. Captura una persona por renglón en la hoja «Colaboradores», a partir del renglón 2. Los títulos con * son obligatorios.'],
            ['2. Área, puesto, proyecto, escolaridad y ubicación se eligen de la lista (vienen de la hoja «Catálogos»).'],
            ['3. Jefe inmediato: correo de la empresa o No. de control de un colaborador que ya esté ACTIVO en el sistema.'],
            ['4. Fechas en formato dd/mm/aaaa.'],
            ['5. Sube el archivo en Colaboradores › Importar. Primero verás la revisión renglón por renglón; nada se guarda hasta que confirmes.'],
            ['6. Se importan solo los renglones sin errores. Quedan en borrador, o activos si marcas «Activar» y tienen área, puesto, proyecto, jefe y fecha de ingreso.'],
            ['7. Después completa documentos, horario y CV desde el expediente de cada colaborador.'],
        ]);
        $instrucciones->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $instrucciones->getColumnDimension('A')->setWidth(130);

        $libro->setActiveSheetIndex(0);
        return $this->descargar($libro, 'Plantilla-importacion-colaboradores.xlsx');
    }

    /* ======================= Importación ======================= */

    /**
     * Revisa el archivo y, si $confirmar, crea los renglones válidos.
     * @return array{total:int, validas:int, con_errores:int, creados:int, activados:int, filas:array}
     */
    public function importar(UploadedFile $archivo, bool $confirmar, bool $activar): array
    {
        $renglones = $this->leer($archivo);
        if (count($renglones) > config('fh.max_filas_importacion')) {
            throw new ReglaNegocioException('El archivo tiene más de ' . config('fh.max_filas_importacion') . ' renglones; divídelo en varios archivos.');
        }

        $catalogos = $this->mapasCatalogos();
        $vistos = ['correo' => [], 'curp' => [], 'no_control' => []];
        $filas = [];
        foreach ($renglones as $numero => $valores) {
            [$datos, $errores] = $this->convertir($valores, $catalogos);
            foreach (array_keys($vistos) as $unico) {
                $v = $datos[$unico] ?? null;
                if ($v) {
                    if (isset($vistos[$unico][$v])) {
                        $errores[] = "El {$this->etiqueta($unico)} {$v} se repite en el renglón {$vistos[$unico][$v]}.";
                    }
                    $vistos[$unico][$v] = $numero;
                }
            }
            $validador = Validator::make($datos, ColaboradorService::reglas(null), [], $this->atributos());
            foreach ($validador->errors()->all() as $mensaje) {
                $errores[] = $mensaje;
            }
            $filas[] = [
                'fila' => $numero,
                'nombre' => trim(($datos['nombre'] ?? '') . ' ' . ($datos['apellido_paterno'] ?? '') . ' ' . ($datos['apellido_materno'] ?? '')),
                'errores' => array_values(array_unique($errores)),
                'advertencias' => [],
                'datos' => $datos,
            ];
        }

        $creados = $activados = 0;
        if ($confirmar) {
            foreach ($filas as &$f) {
                if ($f['errores']) {
                    continue;
                }
                try {
                    $c = $this->colaboradores->crear($f['datos'], false);
                    $creados++;
                    $f['id'] = $c->id;
                    $f['estatus'] = Colaborador::BORRADOR;
                    if ($activar) {
                        $faltan = $this->colaboradores->faltantesParaActivar($c);
                        if ($faltan) {
                            $f['advertencias'][] = 'Quedó en borrador; le falta: ' . implode(', ', $faltan) . '.';
                        } else {
                            $this->colaboradores->activar($c);
                            $f['estatus'] = Colaborador::ACTIVO;
                            $activados++;
                        }
                    }
                } catch (\Throwable $e) {
                    $f['errores'][] = $e instanceof ReglaNegocioException || $e instanceof \Illuminate\Validation\ValidationException
                        ? $e->getMessage() : 'No se pudo guardar: ' . $e->getMessage();
                }
            }
            unset($f);
        }

        $conErrores = count(array_filter($filas, fn ($f) => $f['errores']));
        return [
            'total' => count($filas),
            'validas' => count($filas) - $conErrores,
            'con_errores' => $conErrores,
            'creados' => $creados,
            'activados' => $activados,
            'filas' => array_map(fn ($f) => array_diff_key($f, ['datos' => 1]), $filas),
        ];
    }

    /** @return array<int, array<string, mixed>> renglón de Excel => [llave => valor] */
    private function leer(UploadedFile $archivo): array
    {
        try {
            $libro = IOFactory::load($archivo->getRealPath());
        } catch (\Throwable) {
            throw new ReglaNegocioException('No se pudo leer el archivo. Usa la plantilla en formato .xlsx.');
        }
        $hoja = $libro->getSheetByName('Colaboradores') ?? $libro->getSheet(0);
        $datos = $hoja->toArray(null, false, false, false);
        if (!$datos) {
            return [];
        }

        // Ubica cada columna por su encabezado (sin importar acentos, mayúsculas ni el asterisco)
        $norm = fn ($t) => Str::of((string) $t)->replace('*', '')->ascii()->lower()->squish()->toString();
        $porTitulo = [];
        foreach (self::COLUMNAS as $llave => [$titulo]) {
            $porTitulo[$norm($titulo)] = $llave;
        }
        $indices = [];
        foreach ($datos[0] as $i => $titulo) {
            if (isset($porTitulo[$norm($titulo)])) {
                $indices[$i] = $porTitulo[$norm($titulo)];
            }
        }
        if (!in_array('nombre', $indices, true) || !in_array('apellido_paterno', $indices, true)) {
            throw new ReglaNegocioException('El archivo no tiene las columnas de la plantilla (Nombre, Apellido paterno...). Descarga la plantilla y vuelve a intentarlo.');
        }

        $renglones = [];
        foreach (array_slice($datos, 1, null, true) as $i => $fila) {
            $valores = [];
            foreach ($indices as $col => $llave) {
                $v = $fila[$col] ?? null;
                $valores[$llave] = is_string($v) ? trim($v) : $v;
            }
            if (count(array_filter($valores, fn ($v) => $v !== null && $v !== '')) === 0) {
                continue; // renglón vacío
            }
            $renglones[$i + 1] = $valores;
        }
        return $renglones;
    }

    /** Traduce claves de catálogo a ids y normaliza formatos. */
    private function convertir(array $v, array $cat): array
    {
        $errores = [];
        $texto = fn ($x) => $x === null || $x === '' ? null : (is_float($x) && floor($x) == $x ? (string) (int) $x : (string) $x);
        $mayus = fn ($x) => ($t = $texto($x)) === null ? null : mb_strtoupper($t);

        $datos = [];
        foreach (['no_control', 'nombre', 'apellido_paterno', 'apellido_materno', 'correo', 'correo_personal', 'celular',
                     'telefono_empresa', 'extension'] as $campo) {
            $datos[$campo] = $texto($v[$campo] ?? null);
        }
        foreach (['curp', 'rfc', 'genero'] as $campo) {
            $datos[$campo] = $mayus($v[$campo] ?? null);
        }
        $datos['nss'] = ($n = $texto($v['nss'] ?? null)) ? str_pad($n, 11, '0', STR_PAD_LEFT) : null;
        $datos['correo'] = $datos['correo'] ? mb_strtolower($datos['correo']) : null;

        foreach (['fecha_nacimiento', 'fecha_ingreso'] as $campo) {
            $valor = $v[$campo] ?? null;
            if ($valor === null || $valor === '') {
                $datos[$campo] = null;
                continue;
            }
            $fecha = $this->fecha($valor);
            if (!$fecha) {
                $errores[] = "{$this->etiqueta($campo)}: «{$valor}» no es una fecha válida (dd/mm/aaaa).";
            }
            $datos[$campo] = $fecha;
        }

        $sueldo = $v['sueldo_contrato'] ?? null;
        $datos['sueldo_contrato'] = $sueldo === null || $sueldo === '' ? null : (is_numeric(str_replace([',', '$', ' '], '', (string) $sueldo))
            ? (float) str_replace([',', '$', ' '], '', (string) $sueldo) : $sueldo);

        $buscar = function (string $llave, string $campo, array $mapa) use ($v, $mayus, &$datos, &$errores) {
            $clave = $mayus($v[$llave] ?? null);
            if ($clave === null) {
                return;
            }
            if (!isset($mapa[$clave])) {
                $errores[] = "{$this->etiqueta($llave)} «{$v[$llave]}» no existe en el catálogo (o está inactivo).";
                return;
            }
            $datos[$campo] = $mapa[$clave];
        };
        $buscar('area', 'id_area', $cat['areas']);
        $buscar('puesto', 'id_puesto', $cat['puestos']);
        $buscar('proyecto_principal', 'id_proyecto_principal', $cat['proyectos']);
        $buscar('escolaridad', 'id_escolaridad', $cat['escolaridades']);
        $buscar('ubicacion', 'id_ubicacion', $cat['ubicaciones']);

        $jefe = $texto($v['jefe_inmediato'] ?? null);
        if ($jefe !== null) {
            $id = Colaborador::activos()->where(fn ($q) => $q->where('correo', mb_strtolower($jefe))->orWhere('no_control', $jefe))->value('id');
            if ($id) {
                $datos['id_jefe_inmediato'] = $id;
            } else {
                $errores[] = "Jefe inmediato «{$jefe}»: no hay un colaborador activo con ese correo o No. de control.";
            }
        }

        $domicilio = [];
        foreach (self::DOMICILIO as $campo) {
            if (($x = $texto($v[$campo] ?? null)) !== null) {
                $domicilio[$campo] = $x;
            }
        }
        if ($domicilio) {
            if (isset($domicilio['codigo_postal'])) {
                $domicilio['codigo_postal'] = str_pad($domicilio['codigo_postal'], 5, '0', STR_PAD_LEFT);
            }
            $datos['domicilio'] = $domicilio;
        }

        return [array_filter($datos, fn ($x) => $x !== null), $errores];
    }

    private function fecha(mixed $valor): ?string
    {
        try {
            if (is_numeric($valor)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $valor))->toDateString();
            }
            foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y'] as $formato) {
                $f = \DateTime::createFromFormat('!' . $formato, (string) $valor);
                if ($f && $f->format($formato) === (string) $valor) {
                    return $f->format('Y-m-d');
                }
            }
        } catch (\Throwable) {
        }
        return null;
    }

    private function mapasCatalogos(): array
    {
        $porClave = fn ($modelo) => $modelo::where('estatus', 1)->get(['id', 'clave'])
            ->mapWithKeys(fn ($r) => [mb_strtoupper($r->clave) => $r->id])->all();
        return [
            'areas' => $this->areas()->mapWithKeys(fn ($a) => [mb_strtoupper($a['codigo']) => $a['id']])->all(),
            'puestos' => $porClave(Puesto::class),
            'proyectos' => $porClave(Proyecto::class),
            'escolaridades' => $porClave(Escolaridad::class),
            'ubicaciones' => $porClave(Ubicacion::class),
        ];
    }

    /** Áreas activas con código único EMPRESA/DIRECCIÓN/ÁREA (la clave del área solo es única dentro de su dirección). */
    private function areas(): Collection
    {
        return Area::with(['empresaDireccion.empresa:id,clave,nombre', 'empresaDireccion.direccion:id,clave,nombre'])
            ->where('estatus', 1)->get()
            ->map(fn (Area $a) => [
                'id' => $a->id,
                'codigo' => $a->empresaDireccion->empresa->clave . '/' . $a->empresaDireccion->direccion->clave . '/' . $a->clave,
                'descripcion' => $a->nombre . ' · ' . $a->empresaDireccion->direccion->nombre . ' · ' . $a->empresaDireccion->empresa->nombre,
            ])
            ->sortBy('codigo')->values();
    }

    private function atributos(): array
    {
        $atributos = [];
        foreach (self::COLUMNAS as $llave => [$titulo]) {
            $atributos[$llave] = $titulo;
        }
        return $atributos + [
            'id_area' => 'Área', 'id_puesto' => 'Puesto', 'id_proyecto_principal' => 'Proyecto principal',
            'id_escolaridad' => 'Escolaridad', 'id_ubicacion' => 'Ubicación', 'id_jefe_inmediato' => 'Jefe inmediato',
            'domicilio.codigo_postal' => 'Código postal',
        ];
    }

    private function etiqueta(string $llave): string
    {
        return mb_strtolower(self::COLUMNAS[$llave][0] ?? $llave);
    }

    private function columna(string $llave): string
    {
        return Coordinate::stringFromColumnIndex(array_search($llave, array_keys(self::COLUMNAS), true) + 1);
    }

    private function lista(Worksheet $hoja, string $columna, string $rango): void
    {
        $validacion = new DataValidation();
        $validacion->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Valor no válido')
            ->setError('Elige un valor de la lista (hoja Catálogos).')
            ->setFormula1($rango);
        $hoja->setDataValidation("{$columna}2:{$columna}" . (self::FILAS_PLANTILLA + 1), $validacion);
    }

    private function estiloEncabezado(Worksheet $hoja, string $rango): void
    {
        $estilo = $hoja->getStyle($rango);
        $estilo->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1A3A6B');
    }

    private function descargar(Spreadsheet $libro, string $nombre): StreamedResponse
    {
        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, $nombre, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
