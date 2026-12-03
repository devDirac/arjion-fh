<?php

namespace Database\Seeders;

use App\Models\FH\Area;
use App\Models\FH\Colaborador;
use App\Models\FH\Direccion;
use App\Models\FH\Empresa;
use App\Models\FH\EmpresaDireccion;
use App\Models\FH\NivelJerarquico;
use App\Models\FH\Proyecto;
use App\Models\FH\Puesto;
use App\Models\FH\Rol;
use App\Services\FH\ColaboradorService;
use Illuminate\Database\Seeder;

/**
 * Datos ficticios para desarrollo local y pruebas (no corre en producción).
 * Estructura: 2 empresas que comparten la dirección de Sistemas; árbol DG -> Director -> Gerente -> Desarrollador.
 */
class FhDemoSeeder extends Seeder
{
    public function run(ColaboradorService $servicio): void
    {
        if (Colaborador::exists()) {
            return;
        }

        $e1 = Empresa::create(['clave' => 'EMPA', 'nombre' => 'Empresa Demo A']);
        $e2 = Empresa::create(['clave' => 'EMPB', 'nombre' => 'Empresa Demo B']);
        $sis = Direccion::create(['clave' => 'DSDT', 'nombre' => 'Dirección de Sistemas']);
        $daf = Direccion::create(['clave' => 'DAF', 'nombre' => 'Dirección de Administración y Finanzas']);
        $dg = Direccion::create(['clave' => 'DG', 'nombre' => 'Dirección General']);

        $edDg = EmpresaDireccion::create(['id_empresa' => $e1->id, 'id_direccion' => $dg->id]);
        $edSisA = EmpresaDireccion::create(['id_empresa' => $e1->id, 'id_direccion' => $sis->id]);
        $edSisB = EmpresaDireccion::create(['id_empresa' => $e2->id, 'id_direccion' => $sis->id]);
        $edDaf = EmpresaDireccion::create(['id_empresa' => $e1->id, 'id_direccion' => $daf->id]);

        $aDg = Area::create(['id_empresa_direccion' => $edDg->id, 'clave' => 'DG', 'nombre' => 'Dirección General']);
        $aDes = Area::create(['id_empresa_direccion' => $edSisA->id, 'clave' => 'DES', 'nombre' => 'Desarrollo']);
        $aSop = Area::create(['id_empresa_direccion' => $edSisA->id, 'clave' => 'SOP', 'nombre' => 'Soporte']);
        $aDesB = Area::create(['id_empresa_direccion' => $edSisB->id, 'clave' => 'DES', 'nombre' => 'Desarrollo']);
        $aCont = Area::create(['id_empresa_direccion' => $edDaf->id, 'clave' => 'CONT', 'nombre' => 'Contabilidad']);

        $nivel = fn (int $orden) => NivelJerarquico::where('orden', $orden)->value('id');
        $p = fn ($clave, $nombre, $orden) => Puesto::create(['clave' => $clave, 'nombre' => $nombre, 'id_nivel_jerarquico' => $nivel($orden)]);
        $pDg = $p('DG', 'Director General', 1);
        $pDir = $p('DIR', 'Director de Área', 2);
        $pGer = $p('GDS', 'Gerente de Desarrollo de Software', 3);
        $pDev = $p('DEV', 'Desarrollador', 6);
        $pCon = $p('CONT', 'Contador', 6);

        $oc = Proyecto::create(['clave' => 'OC', 'nombre' => 'Oficinas Centrales', 'id_empresa' => $e1->id, 'id_direccion' => $dg->id]);
        $p1 = Proyecto::create(['clave' => 'PRY-001', 'nombre' => 'Proyecto Demo Norte', 'id_empresa' => $e1->id, 'id_direccion' => $sis->id]);
        Proyecto::create(['clave' => 'PRY-002', 'nombre' => 'Proyecto Demo Sur', 'id_empresa' => $e2->id, 'id_direccion' => $sis->id]);

        $alta = function (array $d) use ($servicio, $oc) {
            return $servicio->crear($d + ['fecha_ingreso' => '2024-01-15', 'id_proyecto_principal' => $oc->id], true);
        };

        $dirGeneral = $alta(['nombre' => 'Laura', 'apellido_paterno' => 'Directora', 'apellido_materno' => 'General',
            'id_area' => $aDg->id, 'id_puesto' => $pDg->id, 'legacy_id_usuario' => 1, 'correo' => 'dg@demo.test']);
        $dirSis = $alta(['nombre' => 'Mario', 'apellido_paterno' => 'Director', 'apellido_materno' => 'Sistemas',
            'id_area' => $aDes->id, 'id_puesto' => $pDir->id, 'id_jefe_inmediato' => $dirGeneral->id, 'legacy_id_usuario' => 2, 'correo' => 'dsdt@demo.test']);
        $dirDaf = $alta(['nombre' => 'Sofía', 'apellido_paterno' => 'Directora', 'apellido_materno' => 'Finanzas',
            'id_area' => $aCont->id, 'id_puesto' => $pDir->id, 'id_jefe_inmediato' => $dirGeneral->id, 'legacy_id_usuario' => 3, 'correo' => 'daf@demo.test']);
        $gerente = $alta(['nombre' => 'Carlos', 'apellido_paterno' => 'Gerente', 'apellido_materno' => 'Desarrollo',
            'id_area' => $aDes->id, 'id_puesto' => $pGer->id, 'id_jefe_inmediato' => $dirSis->id, 'legacy_id_usuario' => 4, 'correo' => 'gerente@demo.test']);
        $dev = $alta(['nombre' => 'Diana', 'apellido_paterno' => 'Desarrolladora', 'apellido_materno' => 'Demo',
            'id_area' => $aDes->id, 'id_puesto' => $pDev->id, 'id_jefe_inmediato' => $gerente->id, 'legacy_id_usuario' => 5, 'correo' => 'dev@demo.test']);
        $fh = $alta(['nombre' => 'Fernanda', 'apellido_paterno' => 'Factor', 'apellido_materno' => 'Humano',
            'id_area' => $aCont->id, 'id_puesto' => $pCon->id, 'id_jefe_inmediato' => $dirDaf->id, 'legacy_id_usuario' => 6, 'correo' => 'fh@demo.test']);

        // Acceso con usuario y contraseña (solo datos demo): usuario = nombre en minúsculas, contraseña Demo2026
        foreach ([$dirGeneral, $dirSis, $dirDaf, $gerente, $dev, $fh] as $demo) {
            $demo->forceFill([
                'usuario' => mb_strtolower(\Illuminate\Support\Str::ascii($demo->nombre)),
                'password' => \Illuminate\Support\Facades\Hash::make('Demo2026'),
                'password_actualizado_at' => now(),
            ])->save();
        }

        $edDg->update(['id_director' => $dirGeneral->id]);
        $edSisA->update(['id_director' => $dirSis->id]);
        $edSisB->update(['id_director' => $dirSis->id]);
        $edDaf->update(['id_director' => $dirDaf->id]);
        $aDes->update(['id_responsable' => $gerente->id]);

        // Todos traen ya el rol Colaborador (se asigna al activar); se agrega el rol de su función
        $rol = fn ($clave) => Rol::where('clave', $clave)->value('id');
        $fh->roles()->syncWithoutDetaching([$rol('ADMIN_FH')]);
        $dirGeneral->roles()->syncWithoutDetaching([$rol('DIRECTOR_GENERAL')]);
        foreach ([$dirSis, $dirDaf] as $d) {
            $d->roles()->syncWithoutDetaching([$rol('DIRECTOR')]);
        }
        $gerente->roles()->syncWithoutDetaching([$rol('JEFE')]);
    }
}
