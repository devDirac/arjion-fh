<?php

namespace App\Http\Controllers\API\FH;

use App\Exceptions\ReglaNegocioException;
use App\Http\Controllers\API\BaseController;
use App\Models\FH\Colaborador;
use App\Services\FH\PermisoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Base de los controladores del módulo de Factor Humano.
 * Conserva el formato de respuesta de Compras (sendResponse / sendError) y centraliza
 * transacción, validación, permisos y manejo de errores para no repetirlo en cada método.
 */
abstract class FhController extends BaseController
{
    protected function usuario(): Colaborador
    {
        return auth()->user();
    }

    /** Ejecuta la acción dentro de una transacción y traduce las excepciones a respuestas. */
    protected function ejecutar(callable $accion, string $mensajeError, bool $transaccion = true)
    {
        try {
            $resultado = $transaccion ? DB::transaction($accion) : $accion();
            return $resultado instanceof \Symfony\Component\HttpFoundation\Response
                ? $resultado
                : $this->sendResponse($resultado);
        } catch (ValidationException $e) {
            return $this->sendError('El formato de datos no es válido.', $e->errors(), 422);
        } catch (ReglaNegocioException $e) {
            return $this->sendError($e->getMessage(), $e->detalle(), 422);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage() ?: 'No tienes permiso para realizar esta acción.', [], 403);
        } catch (ModelNotFoundException $e) {
            return $this->sendError('El registro no existe.', [], 404);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $this->sendError($e->getMessage() ?: $mensajeError, [], $e->getStatusCode());
        } catch (\Throwable $e) {
            Log::error("FH: {$mensajeError}", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return $this->sendError($mensajeError, config('app.debug') ? $e->getMessage() : [], 500);
        }
    }

    protected function validar(Request $request, array $reglas): array
    {
        return Validator::make($request->all(), $reglas)->validate();
    }

    /** Falla con 403 si el usuario no puede ejercer $permiso sobre $objetivo (según su alcance). */
    protected function autorizarSobre(string $permiso, Colaborador $objetivo): void
    {
        if (!app(PermisoService::class)->puedeSobre($this->usuario(), $permiso, $objetivo)) {
            throw new AuthorizationException('No tienes permiso sobre este colaborador.');
        }
    }

    protected function autorizar(string $permiso): void
    {
        if (!app(PermisoService::class)->puede($this->usuario(), $permiso)) {
            throw new AuthorizationException('No tienes permiso para realizar esta acción.');
        }
    }

    protected function colaborador(int $id, string $permiso): Colaborador
    {
        $c = Colaborador::findOrFail($id);
        $this->autorizarSobre($permiso, $c);
        return $c;
    }
}
