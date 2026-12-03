<?php

namespace Tests\Feature\FH;

use App\Models\FH\Colaborador;
use App\Models\FH\Proyecto;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/** Acceso propio con usuario y contraseña, y borradores que se completan desde la edición. */
class AccesoTest extends FhTestCase
{
    private function conToken(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function borrador(array $extra = []): array
    {
        $this->como(6);
        return $this->postJson('/api/fh/createColaborador', $extra + ['nombre' => 'Óscar', 'apellido_paterno' => 'Núñez'])
            ->assertOk()->assertJsonPath('estatus', 'BORRADOR')->json();
    }

    public function test_al_activar_se_genera_usuario_y_contrasena_temporal_y_debe_cambiarla(): void
    {
        $b = $this->borrador();
        $id = $b['id'];
        $principal = Proyecto::where('clave', 'PRY-001')->value('id');

        // Completa el borrador desde la edición: fecha de ingreso y proyecto principal
        $this->putJson('/api/fh/editarColaborador', [
            'id' => $id, 'id_area' => $this->diana()->id_area, 'id_puesto' => $this->diana()->id_puesto,
            'fecha_ingreso' => '2026-12-14', 'id_proyecto_principal' => $principal, 'id_jefe_inmediato' => $this->carlos()->id,
        ])->assertOk();

        $r = $this->putJson('/api/fh/activarColaborador', ['id' => $id])->assertOk()->assertJsonPath('estatus', 'ACTIVO');
        $acceso = $r->json('acceso_nuevo');
        $this->assertSame('onunez', $acceso['usuario']);
        $this->assertSame(10, strlen($acceso['password_temporal']));
        $this->assertArrayNotHasKey('password', $r->json());

        // El expediente muestra el estado del acceso a FH, nunca la contraseña
        $this->getJson("/api/fh/getColaboradorPorId?id={$id}")
            ->assertJsonPath('acceso.usuario', 'onunez')
            ->assertJsonPath('acceso.tiene_password', true)
            ->assertJsonPath('acceso.debe_cambiar_password', true)
            ->assertJsonMissingPath('password');

        // Entra con la temporal: solo puede cambiarla
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/fh/iniciarSesionUsuario', ['usuario' => 'onunez', 'password' => 'mala1234'])
            ->assertStatus(422)->assertJsonPath('message', 'Usuario o contraseña incorrectos.');
        $login = $this->postJson('/api/fh/iniciarSesionUsuario', ['usuario' => 'onunez', 'password' => $acceso['password_temporal']])
            ->assertOk()->assertJsonPath('usuario.debe_cambiar_password', true);
        $token = $login->json('token');

        $this->conToken($token)->getJson('/api/fh/getColaboradores')->assertStatus(403)
            ->assertJsonPath('data.debe_cambiar_password', true);
        $this->conToken($token)->getJson('/api/fh/getSesion')->assertOk();

        $this->conToken($token)->putJson('/api/fh/cambiarMiPassword', [
            'password_actual' => $acceso['password_temporal'], 'password' => 'corta', 'password_confirmation' => 'corta',
        ])->assertStatus(422);
        $this->conToken($token)->putJson('/api/fh/cambiarMiPassword', [
            'password_actual' => 'equivocada1', 'password' => 'NuevaClave2026', 'password_confirmation' => 'NuevaClave2026',
        ])->assertStatus(422);
        $this->conToken($token)->putJson('/api/fh/cambiarMiPassword', [
            'password_actual' => $acceso['password_temporal'], 'password' => 'NuevaClave2026', 'password_confirmation' => 'NuevaClave2026',
        ])->assertOk()->assertJsonPath('usuario.debe_cambiar_password', false);

        // Ya puede usar el sistema, y la nueva contraseña sirve para entrar (también con el correo)
        $this->conToken($token)->getJson("/api/fh/getColaboradorPorId?id={$id}")->assertOk();
        Colaborador::find($id)->update(['correo' => 'oscar@demo.test']);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/fh/iniciarSesionUsuario', ['usuario' => 'oscar@demo.test', 'password' => 'NuevaClave2026'])
            ->assertOk()->assertJsonPath('usuario.usuario', 'onunez');
    }

    public function test_fh_restablece_la_contrasena_y_la_manda_por_correo(): void
    {
        Mail::fake();
        $this->como(6);
        $diana = $this->diana();
        $r = $this->postJson('/api/fh/generarAccesoColaborador', ['id' => $diana->id, 'enviar_correo' => true])->assertOk();
        $this->assertSame('diana', $r->json('usuario'));
        $this->assertSame('dev@demo.test', $r->json('enviado_a'));
        $this->assertTrue(Hash::check($r->json('password_temporal'), $diana->fresh()->password));
        $this->assertTrue($diana->fresh()->debe_cambiar_password);

        // Un borrador no recibe acceso; y quien solo ve no puede generarlo
        $b = $this->borrador();
        $this->postJson('/api/fh/generarAccesoColaborador', ['id' => $b['id']])->assertStatus(422);
        $this->como(5);
        $this->postJson('/api/fh/generarAccesoColaborador', ['id' => $diana->id])->assertStatus(403);
    }

    public function test_bloquea_tras_cinco_intentos_fallidos(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/fh/iniciarSesionUsuario', ['usuario' => 'mario', 'password' => 'x' . $i])->assertStatus(422);
        }
        $this->postJson('/api/fh/iniciarSesionUsuario', ['usuario' => 'mario', 'password' => 'Demo2026'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Demasiados intentos'));
    }

    public function test_proyecto_principal_del_borrador_se_corrige_sin_historial(): void
    {
        $p1 = Proyecto::where('clave', 'PRY-001')->value('id');
        $p2 = Proyecto::where('clave', 'PRY-002')->value('id');
        $b = $this->borrador(['id_proyecto_principal' => $p1, 'fecha_ingreso' => '2026-12-01']);
        $this->putJson('/api/fh/editarColaborador', ['id' => $b['id'], 'id_proyecto_principal' => $p2, 'fecha_ingreso' => '2026-12-15'])->assertOk();

        $asignaciones = Colaborador::find($b['id'])->asignaciones()->get();
        $this->assertCount(1, $asignaciones);
        $this->assertSame($p2, (int) $asignaciones[0]->id_proyecto);
        $this->assertSame('2026-12-15', $asignaciones[0]->fecha_inicio->toDateString());
        $this->assertNull($asignaciones[0]->fecha_fin);
    }

    public function test_quien_entra_desde_arjion_no_recibe_contrasena_al_activarse(): void
    {
        $b = $this->borrador(['legacy_id_usuario' => 999, 'id_area' => $this->diana()->id_area, 'id_puesto' => $this->diana()->id_puesto,
            'fecha_ingreso' => '2026-12-14', 'id_proyecto_principal' => Proyecto::where('clave', 'PRY-001')->value('id'),
            'id_jefe_inmediato' => $this->carlos()->id]);
        $this->putJson('/api/fh/activarColaborador', ['id' => $b['id']])->assertOk()->assertJsonMissingPath('acceso_nuevo');
    }
}
