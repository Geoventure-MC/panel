<?php

namespace App\Http\Controllers\users;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminUserController extends Controller
{
    public function index()
    {
        $users = User::all();
        return view('admin.users.index', compact('users'));
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function add(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            // Adresse saisie par un super-admin : elle vaut vérifiée (condition du rapprochement SSO par e-mail).
            'email_verified_at' => now(),
        ]);
        // Créer un compte (même non admin) doit laisser une trace ; le mot de passe n'y figure jamais.
        AuditLog::record('user.create', $user, ['name' => $user->name]);

        return redirect()->route('admin.users')->with('success', __('messages.flash.user_added'));
    }

    public function edit($id)
    {
        $user = User::findOrFail($id);
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $id,
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        $userData = [
            'name' => $request->name,
            'email' => $request->email,
        ];

        if ($request->filled('password')) {
            $userData['password'] = Hash::make($request->password);
        }

        $user->update($userData);
        AuditLog::record('user.update', $user, ['name' => $user->name, 'password_changed' => $request->filled('password')]);

        return redirect()->route('admin.users')->with('success', __('messages.flash.user_updated'));
    }

    public function updateRole(Request $request, $id)
    {
        // Garde-fou : seul un super-admin peut changer les rôles.
        abort_unless(auth()->user()->isSuperAdmin(), 403);

        $validated = $request->validate([
            'role' => 'required|in:superadmin,moderator',
        ]);

        $user = User::findOrFail($id);
        $newRole = $validated['role'];

        // Empêche de rétrograder le dernier super-admin (sinon plus aucun accès complet).
        if ($user->isSuperAdmin() && $newRole !== 'superadmin') {
            $superadminCount = User::where('role', 'superadmin')->count();
            if ($superadminCount <= 1) {
                return redirect()->route('admin.users')
                    ->with('error', __('messages.flash.role_last_superadmin'));
            }
        }

        // is_admin reste la porte d'accès /admin : les deux rôles y ont accès.
        $user->update(['role' => $newRole, 'is_admin' => true]);
        AuditLog::record('user.role.update', $user, ['role' => $newRole]);

        return redirect()->route('admin.users')->with('success', __('messages.flash.role_updated'));
    }

    /** Secours d'un AUTRE compte (téléphone perdu) : le sien se désactive par sa propre page, avec mot de passe. */
    public function resetTwoFactor(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if (auth()->id() === $user->id) {
            return redirect()->route('admin.users')->with('error', __('messages.flash.two_factor_reset_self'));
        }

        $request->validate(['confirm' => 'accepted']);

        if (!$user->hasTwoFactor()) {
            return redirect()->route('admin.users')->with('error', __('messages.flash.two_factor_reset_none'));
        }

        $user->forceFill(['totp_secret' => null, 'totp_recovery_codes' => null])->save();
        AuditLog::record('security.2fa.reset', $user, ['name' => $user->name]);

        return redirect()->route('admin.users')->with('success', __('messages.flash.two_factor_reset'));
    }

    public function delete($id)
    {
        $user = User::findOrFail($id);

        // Empêche de supprimer son propre compte.
        if (auth()->id() === $user->id) {
            return redirect()->route('admin.users')
                ->with('error', __('messages.flash.user_delete_self'));
        }

        // Empêche de supprimer le dernier admin (sinon plus aucun accès admin).
        if ($user->is_admin && User::where('is_admin', true)->count() <= 1) {
            return redirect()->route('admin.users')
                ->with('error', __('messages.flash.user_delete_last_admin'));
        }

        $user->delete();
        AuditLog::record('user.delete', $user);

        return redirect()->route('admin.users')->with('success', __('messages.flash.user_deleted'));
    }
}
