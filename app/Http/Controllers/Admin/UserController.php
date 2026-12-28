<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BasicController;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SoDe\Extend\Response;

class UserController extends BasicController
{
    public $model = User::class;
    public $reactView = 'Users';
    public $ignoreStatusFilter = true;

    public function setPaginationInstance(string $model)
    {
        return $model::with('roles:id,name')
            ->withCount(['sales' => function ($query) {
                $query->where('status_id', 'bc012ef5-96e8-4bbb-867b-061c4090d9d2');
            }]);
    }

    public function beforeSave(Request $request)
    {
        $allowed = $request->only(['id', 'name', 'lastname', 'phone']);

        if ($request->filled('password')) {
            $password = (string) $request->input('password');
            if (strlen($password) < 12) {
                throw new Exception('La contraseña debe tener al menos 12 caracteres.');
            }
            $allowed['password'] = Hash::make($password);
            $allowed['remember_token'] = null;
        }

        Log::info('ADMIN_USER_UPDATE', [
            'actor_id' => Auth::id(),
            'actor_email' => Auth::user()?->email,
            'target_id' => $request->input('id'),
            'changed_password' => $request->filled('password'),
            'ip' => $request->ip(),
        ]);

        return $allowed;
    }

    public function boolean(Request $request)
    {
        $response = new Response();
        try {
            if ($request->field !== 'status') {
                throw new Exception('Campo no permitido.');
            }

            $target = User::find($request->id);
            if (!$target) {
                throw new Exception('Usuario no encontrado.');
            }

            $newValue = filter_var($request->value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

            if ($newValue === 0) {
                if ((int) $target->id === (int) Auth::id()) {
                    throw new Exception('No puedes desactivar tu propia cuenta.');
                }
                if ($target->hasRole('Admin')) {
                    $activeAdmins = User::role('Admin')->where('status', 1)->count();
                    if ($activeAdmins <= 1) {
                        throw new Exception('No puedes desactivar al último administrador activo.');
                    }
                }
            }

            $target->status = $newValue;
            if ($newValue === 0) {
                $target->remember_token = null;
            }
            $target->save();

            Log::info('ADMIN_USER_STATUS', [
                'actor_id' => Auth::id(),
                'actor_email' => Auth::user()?->email,
                'target_id' => $target->id,
                'target_email' => $target->email,
                'new_status' => $newValue,
                'ip' => $request->ip(),
            ]);

            $response->status = 200;
            $response->message = 'Operacion correcta';
        } catch (\Throwable $th) {
            $response->status = 400;
            $response->message = $th->getMessage();
        } finally {
            return response($response->toArray(), $response->status);
        }
    }

    public function delete(Request $request, string $id)
    {
        $response = new Response();
        try {
            $target = User::find($id);
            if (!$target) {
                throw new Exception('Usuario no encontrado.');
            }

            if ((int) $target->id === (int) Auth::id()) {
                throw new Exception('No puedes banear tu propia cuenta.');
            }

            if ($target->hasRole('Admin')) {
                $activeAdmins = User::role('Admin')->where('status', 1)->count();
                if ($activeAdmins <= 1) {
                    throw new Exception('No puedes banear al último administrador activo.');
                }
            }

            // Bloqueo seguro (preserva integridad de llaves foráneas como sale_statuses)
            $target->status = null;
            $target->password = Hash::make(Str::random(40));
            $target->remember_token = null;
            $target->syncRoles([]);
            $target->save();

            Log::info('ADMIN_USER_BAN', [
                'actor_id' => Auth::id(),
                'actor_email' => Auth::user()?->email,
                'target_id' => $target->id,
                'target_email' => $target->email,
                'ip' => $request->ip(),
            ]);

            $response->status = 200;
            $response->message = 'Usuario baneado y revocado correctamente';
        } catch (\Throwable $th) {
            $response->status = 400;
            $response->message = $th->getMessage();
        } finally {
            return response($response->toArray(), $response->status);
        }
    }
}
