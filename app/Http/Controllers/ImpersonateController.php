<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonateController extends Controller
{
    public function start(Request $request, $userId)
    {
        $adminActual = Auth::user();

        // 1. Verifica que quien ejecuta esto sea Administrador / Superusuario
        // (Ajusta esta condición según cómo valides roles en tu sistema, ej: $adminActual->rol === 'admin')
        if (!$this->esSuperUsuario($adminActual)) {
            abort(403, 'No tienes permisos para suplantar usuarios.');
        }

        // 2. Evita suplantar si ya estás dentro de una sesión suplantada
        if (session()->has('impersonate_original_id')) {
            return back()->with('error', 'Primero sal de la sesión actual antes de cambiar a otro usuario.');
        }

        $usuarioObjetivo = User::where('id', $userId)
            ->where('is_active', 1)
            ->firstOrFail();

        // No tiene caso suplantarse a sí mismo
        if ($adminActual->id === $usuarioObjetivo->id) {
            return back();
        }

        // 3. Guarda el ID original del admin en sesión y loguea como el cobrador
        session()->put('impersonate_original_id', $adminActual->id);
        Auth::login($usuarioObjetivo);

        return redirect()->route('rutas.index')
            ->with('success', 'Ahora estás viendo el sistema como: ' . $usuarioObjetivo->username);
    }

    public function leave()
    {
        if (!session()->has('impersonate_original_id')) {
            return redirect()->route('rutas.index');
        }

        $originalId = session()->pull('impersonate_original_id');
        $adminOriginal = User::findOrFail($originalId);

        Auth::login($adminOriginal);

        return redirect()->route('usuarios') // O la ruta principal del admin
            ->with('success', 'Has regresado a tu cuenta de Administrador.');
    }

    private function esSuperUsuario($user): bool
    {
        // 1. Si usas una relación Eloquent (ej. $user->role->name o $user->role->nombre)
        $nombreRol = strtolower(
            $user->role->name
            ?? $user->role->nombre
            ?? $user->rol
            ?? $user->role
            ?? ''
        );

        if (in_array($nombreRol, ['admin', 'Administrador', 'administrador'])) {
            return true;
        }

        // 2. Si guardas el ID del rol directamente en la tabla users (ej. role_id = 1)
        if (in_array((int) ($user->role_id ?? $user->rol_id ?? 0), [1])) {
            return true;
        }

        // 3. Respaldo por username o bandera booleana
        return strtolower($user->username ?? '') === 'admin' || (bool) ($user->is_admin ?? false);
    }
}