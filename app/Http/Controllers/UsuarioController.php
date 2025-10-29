<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Models\Rol;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UsuarioController extends Controller
{
    /* ============================
     * LISTADO Y VISUALIZACIÓN
     * ============================ */

    public function index(Request $request)
    {
        $usuarios = Usuario::with('rol')
            ->when($request->filled('nombre'), function ($query) use ($request) {
                $query->where('nombre', 'like', '%' . $request->nombre . '%');
            })
            ->paginate(10);

        return view('usuarios.index', compact('usuarios'));
    }

    public function show(Usuario $usuario)
    {
        $usuario->load(['rol', 'reportes', 'movimientos']);
        return response()->json($usuario);
    }

    public function create()
    {
        $roles = Rol::all();
        return view('usuarios.create', compact('roles'));
    }

    /* ============================
     * CREACIÓN DE USUARIOS
     * ============================ */

    public function store(Request $request)
    {
        if (!Auth::user()->isAdmin()) {
            return response()->json(['message' => 'No tienes permisos para crear usuarios.'], 403);
        }

        $rolAdmin = Rol::where('nombre', 'Administrador')->first();

        $validated = $request->validate([
            'rol_id'        => ['required', 'exists:roles,id'],
            'cedula'        => ['required', 'string', 'max:20', 'unique:usuarios,cedula', 'regex:/^V-\d{2}\.\d{3}\.\d{3}$/'],
            'nombre'        => ['required', 'string', 'max:150'],
            'apellido'      => ['required', 'string', 'max:150'],
            'correo'        => ['required', 'email', 'max:255', 'unique:usuarios,correo'],
            'hash_password' => ['required', 'string', 'min:8'],
            'activo'        => ['boolean'],
            'is_admin'      => ['boolean'],
        ], [
            'cedula.regex' => 'La cédula debe tener el formato V-XX.XXX.XXX',
            'cedula.unique' => 'Esta cédula ya está registrada',
            'correo.unique' => 'Este correo ya está registrado',
            'apellido.required' => 'El apellido es requerido',
        ]);

        if ($rolAdmin && $validated['rol_id'] == $rolAdmin->id && !Auth::user()->isAdmin()) {
            return response()->json(['message' => 'Solo administradores pueden asignar el rol de Administrador.'], 403);
        }

        if ($request->boolean('is_admin') && !Auth::user()->isAdmin()) {
            return response()->json(['message' => 'Solo administradores pueden crear otros administradores.'], 403);
        }

        $validated['is_admin'] = $rolAdmin && ((int)$validated['rol_id'] === (int)$rolAdmin->id);
        $validated['hash_password'] = Hash::make($validated['hash_password']);

        $usuario = Usuario::create($validated);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Usuario creado correctamente', 'usuario' => $usuario], 201);
        }

        return redirect()->route('usuarios.index')->with('success', 'Usuario creado correctamente');
    }

    /* ============================
     * ACTUALIZACIÓN DE USUARIOS
     * ============================ */

    public function update(Request $request, Usuario $usuario)
    {
        if (!Auth::user()->canDeleteData()) {
            return abort(403, 'No tienes permisos para actualizar usuarios.');
        }

        $validated = $request->validate([
            'rol_id'        => ['sometimes', 'exists:roles,id'],
            'cedula'        => ['sometimes', 'string', 'max:20', Rule::unique('usuarios', 'cedula')->ignore($usuario->id)],
            'nombre'        => ['sometimes', 'string', 'max:150'],
            'apellido'      => ['sometimes', 'string', 'max:150'],
            'correo'        => ['sometimes', 'email', 'max:255', Rule::unique('usuarios', 'correo')->ignore($usuario->id)],
            'hash_password' => ['nullable', 'string', 'min:8'],
            'activo'        => ['boolean'],
            'is_admin'      => ['boolean'],
        ]);

        if (isset($validated['is_admin']) && $validated['is_admin'] && !Auth::user()->isAdmin()) {
            return abort(403, 'Solo administradores pueden asignar permisos de administrador.');
        }

        $rolAdmin = Rol::where('nombre', 'Administrador')->first();
        if ($rolAdmin && isset($validated['rol_id'])) {
            $validated['is_admin'] = ((int)$validated['rol_id'] === (int)$rolAdmin->id);
        }

        if (!empty($validated['hash_password'])) {
            $validated['hash_password'] = Hash::make($validated['hash_password']);
        }

        $usuario->update($validated);

        return response()->json($usuario);
    }

    /* ============================
     * ELIMINACIÓN DE USUARIOS
     * ============================ */

    public function destroy(Usuario $usuario)
    {
        if (!Auth::user()->canDeleteUser($usuario)) {
            return abort(403, 'No tienes permisos para eliminar este usuario. No puedes eliminar administradores ni a ti mismo.');
        }

        $usuario->delete();

        return response()->json(null, 204);
    }
}

