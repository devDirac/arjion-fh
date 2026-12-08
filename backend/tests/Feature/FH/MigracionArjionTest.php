<?php

namespace Tests\Feature\FH;

use App\Models\FH\Colaborador;
use App\Services\FH\AccesoService;
use App\Services\FH\MigracionArjionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * fh:migrar-arjion contra una copia mínima de las tablas de Arjion (SQLite en memoria).
 * Ids de Arjion altos (500+) para no chocar con los datos demo.
 */
class MigracionArjionTest extends FhTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.arjion_prueba' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->crearArjion();
    }

    private function crearArjion(): void
    {
        $s = Schema::connection('arjion_prueba');
        $catalogo = function (string $tabla, array $extra = []) use ($s) {
            $s->create($tabla, function (Blueprint $t) use ($extra) {
                $t->integer('id')->primary();
                $t->text('clave')->nullable();
                $t->text('nombre')->nullable();
                $t->text('descripcion')->nullable();
                $t->integer('estatus')->default(1);
                foreach ($extra as $col) {
                    $t->text($col)->nullable();
                }
            });
        };
        $catalogo('cat_empresas');
        $catalogo('cat_areas');
        $catalogo('cat_areas_direcciones', ['id_area', 'id_piso']);
        $catalogo('cat_perfil_dirac', ['evaluacion', 'titulo', 'nombre_ingles']);
        $catalogo('proyectos_sgi', ['vigente']);
        $catalogo('cat_escolaridad', ['valor']);
        $catalogo('cat_certificaciones');
        $catalogo('cat_archivos_usuarios', ['obligatorio']);
        $catalogo('cat_gfh_vacunas', ['dosis']);
        $s->create('usuarios_dirac', function (Blueprint $t) {
            $t->integer('id_usuario')->primary();
            foreach (['usuario', 'contrasenia', 'nombre', 'apellidos', 'genero', 'correo', 'telefono', 'nivel', 'curp', 'rfc', 'rfid'] as $c) {
                $t->text($c)->nullable();
            }
            foreach (['no_control', 'id_area', 'status', 'id_director_area', 'eliminado', 'extension', 'id_empresa', 'jefe_inmediato',
                'ubicacion', 'transporte', 'motivo_baja', 'rotacion', 'recontratable', 'odoo_id'] as $c) {
                $t->integer($c)->nullable();
            }
            foreach (['fecha_ingreso', 'fecha_nacimiento', 'fecha_baja', 'fecha_fin_relacion'] as $c) {
                $t->date($c)->nullable();
            }
        });
        $s->create('direcciones', function (Blueprint $t) {
            $t->integer('id_direccion')->primary();
            $t->integer('id_usuario');
            $t->integer('id_colonia')->nullable();
            foreach (['calle', 'numero', 'nombre_contacto', 'tel_contacto', 'tel_empresa', 'tel_celular', 'tipo_sangre', 'alergias',
                'lat', 'lon', 'nss', 'correo_personal', 'titulo_profesional', 'titulo_abrev'] as $c) {
                $t->text($c)->nullable();
            }
            foreach (['id_escolaridad', 'titulado', 'numero_int', 'no_dependientes'] as $c) {
                $t->integer($c)->nullable();
            }
            $t->decimal('sueldo_contrato', 12, 2)->nullable();
        });
        foreach (['usuario_area_direccion' => 'id_area_direccion', 'usuario_perfil_dirac' => 'id_perfil_dirac', 'usuario_proyecto' => 'id_proyecto'] as $tabla => $col) {
            $s->create($tabla, function (Blueprint $t) use ($col) {
                $t->increments('id');
                $t->integer('id_usuario');
                $t->integer($col);
            });
        }
        $s->create('dcmx_historico_sueldo', function (Blueprint $t) {
            $t->integer('id')->primary();
            $t->integer('id_usuario');
            $t->date('fecha_inicio')->nullable();
            $t->date('fecha_fin')->nullable();
            $t->date('fecha_captura')->nullable();
            $t->decimal('sueldo', 11, 2)->default(0);
            $t->text('compensaciones')->nullable();
            $t->integer('id_empresa')->nullable();
            $t->decimal('compensacion_especial', 11, 2)->default(0);
            $t->decimal('prima_vacacional', 11, 2)->default(0);
            $t->decimal('otros', 11, 0)->default(0);
        });
        $s->create('direccion_colonias', fn (Blueprint $t) => [$t->integer('id_paqueteria_colonia'), $t->text('nombre'), $t->integer('ciudad'), $t->integer('cp')]);
        $s->create('direccion_ciudades', fn (Blueprint $t) => [$t->integer('id_paqueteria_ciudad'), $t->text('nombre'), $t->integer('estado')]);
        $s->create('direccion_estados', fn (Blueprint $t) => [$t->integer('id_paqueteria_estado'), $t->text('nombre')]);
        $s->create('direccion_cp', fn (Blueprint $t) => [$t->integer('id_paqueteria_cp'), $t->text('valor')]);

        $a = DB::connection('arjion_prueba');
        $a->table('cat_empresas')->insert(['id' => 501, 'clave' => 'ORION', 'nombre' => 'Orión Ingeniería', 'estatus' => 1]);
        $a->table('cat_areas')->insert([
            ['id' => 501, 'clave' => 'DGO', 'nombre' => 'Dirección General Orión', 'estatus' => 1],
            ['id' => 502, 'clave' => 'DOB', 'nombre' => 'Dirección de Obra', 'estatus' => 1],
        ]);
        $a->table('cat_areas_direcciones')->insert([
            ['id' => 501, 'id_area' => 501, 'clave' => 'DG', 'nombre' => 'Dirección General', 'estatus' => 1],
            ['id' => 502, 'id_area' => 502, 'clave' => null, 'nombre' => 'Supervisión', 'estatus' => 1],
        ]);
        $a->table('cat_perfil_dirac')->insert([
            ['id' => 501, 'clave' => 'DGX', 'nombre' => 'Director General Orión', 'estatus' => 1, 'titulo' => 1],
            ['id' => 502, 'clave' => 'SUP', 'nombre' => 'Supervisor de obra', 'estatus' => 1, 'titulo' => 2],
        ]);
        $a->table('proyectos_sgi')->insert(['id' => 501, 'clave' => 'TORRE', 'nombre' => 'Torre Orión', 'estatus' => 1]);
        // "Maestría" ya existe en el catálogo base: se vincula, no se duplica
        $a->table('cat_escolaridad')->insert(['id' => 501, 'clave' => 'M', 'nombre' => 'Maestría', 'estatus' => 1, 'valor' => 7]);
        $a->table('direccion_estados')->insert(['id_paqueteria_estado' => 9, 'nombre' => 'Ciudad de México']);
        $a->table('direccion_ciudades')->insert(['id_paqueteria_ciudad' => 1, 'nombre' => 'Benito Juárez', 'estado' => 9]);
        $a->table('direccion_cp')->insert(['id_paqueteria_cp' => 100, 'valor' => '3100']);
        $a->table('direccion_colonias')->insert(['id_paqueteria_colonia' => 500, 'nombre' => 'Del Valle', 'ciudad' => 1, 'cp' => 100]);

        $base = ['status' => 1, 'eliminado' => 1, 'id_empresa' => 501, 'ubicacion' => 1, 'transporte' => 4, 'genero' => '1'];
        $usuarios = [
            ['id_usuario' => 501, 'usuario' => 'rgomez', 'contrasenia' => md5('secreta1'), 'nombre' => 'Rosa', 'apellidos' => 'Gómez de la Vega',
                'genero' => '0', 'correo' => 'Rosa.Gomez@orion.mx', 'id_area' => 501, 'id_director_area' => 501, 'nivel' => 'A',
                'jefe_inmediato' => 0, 'fecha_ingreso' => '2010-01-01', 'curp' => 'GOVR800101MDFMGS01', 'no_control' => 7001],
            ['id_usuario' => 502, 'usuario' => 'pobra', 'contrasenia' => md5('x'), 'nombre' => 'Pablo', 'apellidos' => 'De los Santos Ruiz',
                'correo' => 'pablo@orion.mx', 'id_area' => 502, 'id_director_area' => 502, 'jefe_inmediato' => 501, 'fecha_ingreso' => '2015-05-05'],
            ['id_usuario' => 503, 'usuario' => 'ana', 'nombre' => 'Ana', 'apellidos' => 'Luna', 'genero' => '0', 'correo' => 'ana@orion.mx',
                'id_area' => 502, 'id_director_area' => 502, 'jefe_inmediato' => 504, 'curp' => 'GOVR800101MDFMGS01'],
            ['id_usuario' => 504, 'usuario' => 'beto', 'nombre' => 'Beto', 'apellidos' => 'Sol', 'correo' => 'beto@orion.mx',
                'id_area' => 502, 'id_director_area' => 502, 'jefe_inmediato' => 503],
            // Baja: mismo correo que Pablo (lo conserva el activo)
            ['id_usuario' => 505, 'usuario' => 'pobra2', 'nombre' => 'Pablo', 'apellidos' => 'Santos', 'correo' => 'pablo@orion.mx',
                'status' => 0, 'eliminado' => 0, 'id_area' => 502, 'fecha_baja' => '2012-03-31', 'motivo_baja' => 1, 'recontratable' => 1],
            ['id_usuario' => 506, 'usuario' => 'sinap', 'nombre' => 'Sin', 'apellidos' => ''],
        ];
        foreach ($usuarios as $u) {
            $a->table('usuarios_dirac')->insert(array_merge($base, $u));
        }
        $a->table('usuario_area_direccion')->insert([
            ['id_usuario' => 501, 'id_area_direccion' => 501], ['id_usuario' => 502, 'id_area_direccion' => 502],
            ['id_usuario' => 503, 'id_area_direccion' => 502], ['id_usuario' => 504, 'id_area_direccion' => 502],
            ['id_usuario' => 505, 'id_area_direccion' => 502],
        ]);
        $a->table('usuario_perfil_dirac')->insert([['id_usuario' => 501, 'id_perfil_dirac' => 501], ['id_usuario' => 502, 'id_perfil_dirac' => 502]]);
        $a->table('usuario_proyecto')->insert([['id_usuario' => 501, 'id_proyecto' => 501], ['id_usuario' => 502, 'id_proyecto' => 501]]);
        // Rosa: tres meses igual (se juntan), luego aumento y compensación; la baja Pablo (505) cierra su último periodo
        $a->table('dcmx_historico_sueldo')->insert([
            ['id' => 1, 'id_usuario' => 501, 'fecha_inicio' => '2025-01-01', 'fecha_fin' => '2025-01-31', 'sueldo' => 50000, 'compensaciones' => ''],
            ['id' => 2, 'id_usuario' => 501, 'fecha_inicio' => '2025-02-01', 'fecha_fin' => '2025-02-28', 'sueldo' => 50000, 'compensaciones' => ''],
            ['id' => 3, 'id_usuario' => 501, 'fecha_inicio' => '2025-03-01', 'fecha_fin' => '2025-03-31', 'sueldo' => 50000, 'compensaciones' => ''],
            ['id' => 4, 'id_usuario' => 501, 'fecha_inicio' => '2025-04-01', 'fecha_fin' => '2025-04-30', 'sueldo' => 55000, 'compensaciones' => '$2,000.00'],
            ['id' => 5, 'id_usuario' => 501, 'fecha_inicio' => '2025-05-01', 'fecha_fin' => '2025-05-31', 'sueldo' => 55000, 'compensaciones' => '2000'],
            ['id' => 6, 'id_usuario' => 505, 'fecha_inicio' => '2011-01-01', 'fecha_fin' => '2012-03-31', 'sueldo' => 9000, 'compensaciones' => 'vales'],
            // Pablo: recibos quincenales (se pasan a mensual), una quincena incompleta y un aguinaldo (inicio = fin)
            ['id' => 7, 'id_usuario' => 502, 'fecha_inicio' => '2025-01-01', 'fecha_fin' => '2025-01-15', 'sueldo' => 10000, 'compensaciones' => '500'],
            ['id' => 8, 'id_usuario' => 502, 'fecha_inicio' => '2025-01-16', 'fecha_fin' => '2025-01-31', 'sueldo' => 10000, 'compensaciones' => '500'],
            ['id' => 9, 'id_usuario' => 502, 'fecha_inicio' => '2025-02-01', 'fecha_fin' => '2025-02-15', 'sueldo' => 4000, 'compensaciones' => '500'],
            ['id' => 10, 'id_usuario' => 502, 'fecha_inicio' => '2025-02-16', 'fecha_fin' => '2025-02-28', 'sueldo' => 10000, 'compensaciones' => '500'],
            ['id' => 11, 'id_usuario' => 502, 'fecha_inicio' => '2025-03-01', 'fecha_fin' => '2025-03-15', 'sueldo' => 12000, 'compensaciones' => '500'],
            ['id' => 12, 'id_usuario' => 502, 'fecha_inicio' => '2025-03-16', 'fecha_fin' => '2025-03-31', 'sueldo' => 12000, 'compensaciones' => '500'],
            ['id' => 13, 'id_usuario' => 502, 'fecha_inicio' => '2025-12-20', 'fecha_fin' => '2025-12-20', 'sueldo' => 50000, 'compensaciones' => ''],
        ]);
        $a->table('direcciones')->insert(['id_direccion' => 1, 'id_usuario' => 501, 'id_colonia' => 500, 'calle' => 'Insurgentes', 'numero' => '10',
            'nss' => '123-45-67890-1', 'id_escolaridad' => 501, 'titulado' => 1, 'tipo_sangre' => 'o +', 'nombre_contacto' => 'Luis Gómez']);
    }

    private function migrar(array $opciones = []): string
    {
        Artisan::call('fh:migrar-arjion', ['--conexion' => 'arjion_prueba', '--forzar' => true] + $opciones);
        return Artisan::output();
    }

    public function test_migra_catalogos_estructura_y_colaboradores(): void
    {
        $salida = $this->migrar();
        $this->assertStringContainsString('Migración terminada', $salida);

        $rosa = Colaborador::where('legacy_id_usuario', 501)->firstOrFail();
        $this->assertSame(['Rosa', 'Gómez', 'de la Vega', 'F', 'ACTIVO'], [$rosa->nombre, $rosa->apellido_paterno, $rosa->apellido_materno, $rosa->genero, $rosa->estatus]);
        $this->assertSame('rosa.gomez@orion.mx', $rosa->correo);
        $this->assertSame('7001', $rosa->no_control);
        $this->assertSame('12345678901', $rosa->nss);
        $this->assertSame('O+', $rosa->tipo_sangre);
        $this->assertSame('TITULADO', $rosa->estatus_titulo);
        $this->assertSame('MAE', $rosa->escolaridad->clave); // vinculada al catálogo base
        $this->assertSame('Orión Ingeniería', $rosa->empresa->nombre);
        $this->assertSame('Dirección General', $rosa->area->nombre);
        $this->assertSame('OC', $rosa->ubicacion->clave);
        $this->assertTrue($rosa->roles()->pluck('clave')->contains('DIRECTOR_GENERAL'));
        $this->assertSame('03100', $rosa->domicilio->codigo_postal);
        $this->assertSame('Benito Juárez', $rosa->domicilio->municipio);
        $this->assertSame('TORRE', $rosa->asignacionesVigentes()->first()->proyecto->clave);

        // Historial de sueldos: periodos iguales juntos; el vigente queda abierto y es su sueldo actual
        $historial = DB::table('fh_historial_sueldos')->where('id_colaborador', $rosa->id)->orderBy('fecha_inicio')->get();
        $this->assertCount(2, $historial);
        $this->assertSame(['2025-01-01', '2025-04-01'], [$historial[0]->fecha_inicio, $historial[0]->fecha_fin]);
        $this->assertNull($historial[1]->fecha_fin);
        $this->assertEquals([55000, 2000], [$historial[1]->sueldo, $historial[1]->compensaciones]);
        $this->assertEquals(55000, $rosa->sueldo_contrato);
        $bajaSueldo = DB::table('fh_historial_sueldos')->where('id_colaborador', Colaborador::where('legacy_id_usuario', 505)->value('id'))->first();
        $this->assertSame('2012-03-31', $bajaSueldo->fecha_fin);
        $this->assertStringContainsString('vales', $bajaSueldo->motivo);

        // Quincenas: mensual = quincena × 2; la quincena incompleta y el aguinaldo no cuentan como cambio
        $pablo = Colaborador::where('legacy_id_usuario', 502)->first();
        $sueldosPablo = DB::table('fh_historial_sueldos')->where('id_colaborador', $pablo->id)->orderBy('fecha_inicio')->get();
        $this->assertCount(2, $sueldosPablo);
        $this->assertEquals([20000, 1000, '2025-01-01', '2025-03-01'], [$sueldosPablo[0]->sueldo, $sueldosPablo[0]->compensaciones, $sueldosPablo[0]->fecha_inicio, $sueldosPablo[0]->fecha_fin]);
        $this->assertEquals([24000, null], [$sueldosPablo[1]->sueldo, $sueldosPablo[1]->fecha_fin]);
        $this->assertEquals(24000, $pablo->sueldo_contrato);

        $pablo = Colaborador::where('legacy_id_usuario', 502)->firstOrFail();
        $this->assertSame(['De los Santos', 'Ruiz'], [$pablo->apellido_paterno, $pablo->apellido_materno]);
        $this->assertSame($rosa->id, $pablo->id_jefe_inmediato);
        $this->assertSame('pablo@orion.mx', $pablo->correo);
        $this->assertTrue($pablo->roles()->pluck('clave')->contains('DIRECTOR'));
        $this->assertSame($pablo->id, DB::table('fh_empresa_direccion')->where('id', $pablo->area->id_empresa_direccion)->value('id_director'));

        $baja = Colaborador::where('legacy_id_usuario', 505)->firstOrFail();
        $this->assertSame(['BAJA', null, 'RENUNCIA', true], [$baja->estatus, $baja->correo, $baja->motivoBaja->clave, $baja->recontratable]);
        $this->assertSame('2012-03-31', $baja->fecha_baja->toDateString());

        // CURP repetida: la conserva el registro activo más antiguo; ciclo de jefes roto; sin apellidos no se migra
        $this->assertNull(Colaborador::where('legacy_id_usuario', 503)->value('curp'));
        $this->assertNull(Colaborador::where('legacy_id_usuario', 506)->first());
        $jefes = Colaborador::whereIn('legacy_id_usuario', [503, 504])->pluck('id_jefe_inmediato');
        $this->assertSame(1, $jefes->filter()->count());
        $this->assertStringContainsString('avisos', $salida);
        // El correo repetido se le quita a la baja; la CURP repetida entre dos activos se marca para revisar
        $this->assertStringContainsString('se deja vacío en este registro (baja)', $salida);
        $this->assertStringContainsString('repetido entre DOS ACTIVOS', $salida);
    }

    public function test_se_puede_repetir_y_simular_sin_duplicar(): void
    {
        $this->migrar(['--simular' => true]);
        $this->assertNull(Colaborador::where('legacy_id_usuario', 501)->first());

        $this->migrar();
        $antes = [Colaborador::count(), DB::table('fh_cat_areas')->count(), DB::table('fh_colaborador_rol')->count(), DB::table('fh_asignaciones_proyecto')->count(), DB::table('fh_historial_sueldos')->count()];
        DB::connection('arjion_prueba')->table('usuarios_dirac')->where('id_usuario', 502)->update(['telefono' => '5550001111']);
        $this->migrar();
        $despues = [Colaborador::count(), DB::table('fh_cat_areas')->count(), DB::table('fh_colaborador_rol')->count(), DB::table('fh_asignaciones_proyecto')->count(), DB::table('fh_historial_sueldos')->count()];
        $this->assertSame($antes, $despues);
        $this->assertSame('5550001111', Colaborador::where('legacy_id_usuario', 502)->value('telefono'));

        // --solo-nuevos no toca lo ya migrado
        DB::connection('arjion_prueba')->table('usuarios_dirac')->where('id_usuario', 502)->update(['telefono' => '5559999999']);
        $this->migrar(['--solo-nuevos' => true]);
        $this->assertSame('5550001111', Colaborador::where('legacy_id_usuario', 502)->value('telefono'));
    }

    public function test_entra_con_su_contrasena_de_arjion_y_se_guarda_cifrada(): void
    {
        $this->migrar();
        $acceso = app(AccesoService::class);
        $rosa = $acceso->validarCredenciales('rgomez', 'secreta1', '10.0.0.1');
        $rosa->refresh();
        $this->assertNull($rosa->password_legacy);
        $this->assertTrue(password_verify('secreta1', $rosa->password));
        $this->assertSame('Rosa', $acceso->validarCredenciales('rosa.gomez@orion.mx', 'secreta1', '10.0.0.2')->nombre);
    }

    public function test_se_niega_si_la_base_tiene_datos_demo(): void
    {
        $codigo = Artisan::call('fh:migrar-arjion', ['--conexion' => 'arjion_prueba']);
        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('datos demo', Artisan::output());
    }

    public function test_separa_apellidos_con_particulas(): void
    {
        $m = new MigracionArjionService();
        $this->assertSame(['García', 'López'], $m->separarApellidos('García  López'));
        $this->assertSame(['De la Cruz', 'Pérez'], $m->separarApellidos('De la Cruz Pérez'));
        $this->assertSame(['Hernández', null], $m->separarApellidos('Hernández'));
        $this->assertSame(['Ramírez', 'de la Torre García'], $m->separarApellidos('Ramírez de la Torre García'));
    }

    public function test_asignar_rol_desde_la_terminal(): void
    {
        $this->migrar();
        $this->assertSame(0, Artisan::call('fh:asignar-rol', ['colaborador' => 'rgomez']));
        $rosa = Colaborador::where('legacy_id_usuario', 501)->first();
        $this->assertTrue($rosa->roles()->pluck('clave')->contains('ADMIN_FH'));
        $this->assertSame(0, Artisan::call('fh:asignar-rol', ['colaborador' => 'rosa.gomez@orion.mx', 'rol' => 'admin_fh', '--quitar' => true]));
        $this->assertFalse($rosa->roles()->pluck('clave')->contains('ADMIN_FH'));
        $this->assertSame(1, Artisan::call('fh:asignar-rol', ['colaborador' => 'nadie']));
        $this->assertSame(1, Artisan::call('fh:asignar-rol', ['colaborador' => 'rgomez', 'rol' => 'NO_EXISTE']));
    }
}
