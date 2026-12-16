<?php

namespace App\Http\Controllers\BackOffice;

use App\Http\Controllers\Controller;
use App\Mail\UserCreated;
use App\Models\User;
use App\Traits\PaginatesWithinRange;
use App\Traits\RedirectsToPreviousList;
use App\Traits\SearchesAccentInsensitively;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Spatie\Permission\Models\Role;

class UserController extends Controller implements HasMiddleware
{
    use PaginatesWithinRange;
    use RedirectsToPreviousList;
    use SearchesAccentInsensitively;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:create user', only: ['create', 'store']),
            new Middleware('permission:edit user', only: ['edit', 'update', 'resetTwoFactor']),
            new Middleware('permission:delete user', only: ['destroy']),
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search', null);

        $query = User::query();
        $query->with('roles');

        $this->whereAccentInsensitiveLike($query, ['name', 'email'], $search);

        $query->orderBy('created_at', 'desc');

        $data = $this->paginateWithinRange($query, 10)->withQueryString();

        return Inertia::render('backOffice/Users/Index', [
            'paginatedUsers' => $data,
            'filters' => [
                'search' => $search,
            ],
            'protectedEmail' => config('app.user.email'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        $roles = Role::all(['id', 'name']);

        return Inertia::render('backOffice/Users/Create', [
            'roles' => $roles,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:users',
            'roles' => 'required|array',
            'roles.*' => 'exists:roles,name',
        ]);

        // Generate a random password
        $password = Str::random(12);

        $user = new User;
        $user->name = $request->input('name');
        $user->email = $request->input('email');
        $user->password = Hash::make($password);
        $user->email_verified_at = now(); // Auto-verify admin-created users
        $user->save();

        // Assign roles
        $user->syncRoles($request->input('roles'));

        Log::info('User created', [
            'user_id' => $user->id,
            'roles' => $user->getRoleNames()->all(),
        ]);

        // Send email with credentials
        try {
            Mail::to($user->email)->send(new UserCreated($user, $password));
        } catch (Exception $e) {
            report($e);

            Log::error('User creation email failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return redirect()->route('bo.users.show', $user->id)
                ->with('warning', 'Utilisateur créé, mais l\'email contenant ses identifiants n\'a pas pu être envoyé.');
        }

        return redirect()->route('bo.users.show', $user->id)
            ->with('success', 'Utilisateur créé. Un email avec ses identifiants lui a été envoyé.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): Response
    {
        $user = User::with('roles')->findOrFail($id);

        return Inertia::render('backOffice/Users/Show', [
            'user' => $user,
            'protectedEmail' => config('app.user.email'),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id): Response
    {
        $user = User::with('roles')->findOrFail($id);
        $roles = Role::all(['id', 'name']);

        return Inertia::render('backOffice/Users/Edit', [
            'user' => $user,
            'roles' => $roles,
            'protectedEmail' => config('app.user.email'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $user = User::findOrFail($id);

        $protectedEmail = config('app.user.email');
        $isProtectedUser = $user->email === $protectedEmail;

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
            'roles' => 'required|array',
            'roles.*' => 'exists:roles,name',
        ]);

        // Prevent removing admin role from the protected user
        if ($isProtectedUser) {
            $roles = $request->input('roles');
            if (! in_array('admin', $roles)) {
                return back()->withErrors(['roles' => 'Le rôle admin ne peut pas être retiré du compte protégé.']);
            }
        }

        $user->name = $request->input('name');
        $user->email = $request->input('email');
        $user->save();

        // Update roles
        $user->syncRoles($request->input('roles'));

        Log::info('User updated', [
            'user_id' => $user->id,
            'roles' => $user->getRoleNames()->all(),
        ]);

        return redirect()->route('bo.users.show', $user->id)->with('success', 'Utilisateur mis à jour.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): RedirectResponse
    {
        $user = User::findOrFail($id);

        // Prevent deletion of the protected user
        $protectedEmail = config('app.user.email');
        if ($user->email === $protectedEmail) {
            return $this->redirectToPreviousList('bo.users.index')->with('error', 'Impossible de supprimer l\'utilisateur protégé.');
        }

        $user->delete();

        Log::info('User deleted', [
            'user_id' => $user->id,
        ]);

        return $this->redirectToPreviousList('bo.users.index')->with('success', 'Utilisateur supprimé.');
    }

    /**
     * Reset the two-factor authentication of a user who lost their device.
     *
     * Everything the lost device may still hold is revoked: the user's
     * passkeys (one may live on that device and would otherwise still sign
     * in on its own), their open sessions and their "remember me" cookies.
     * The user will have to sign in again and configure a new authenticator.
     */
    public function resetTwoFactor(User $user, DisableTwoFactorAuthentication $disableTwoFactorAuthentication): RedirectResponse
    {
        $disableTwoFactorAuthentication($user);
        $removedPasskeys = $user->passkeys()->delete();

        $user->setRememberToken(Str::random(60));
        $user->save();
        $revokedSessions = $this->revokeSessionsOf($user);

        Log::info('User two-factor authentication reset', [
            'user_id' => $user->id,
            'removed_passkeys' => $removedPasskeys,
            'revoked_sessions' => $revokedSessions,
            'reset_by' => auth()->id(),
        ]);

        return back()->with('success', 'La double authentification a été réinitialisée.');
    }

    /**
     * Delete the open sessions of a user and return how many were deleted.
     *
     * Only the database session driver can find a user's sessions; with any
     * other driver nothing is deleted and a warning is logged (null).
     */
    private function revokeSessionsOf(User $user): ?int
    {
        if (config('session.driver') !== 'database') {
            Log::warning('Open sessions not revoked: the session driver cannot list them per user', [
                'user_id' => $user->id,
                'session_driver' => config('session.driver'),
            ]);

            return null;
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table'))
            ->where('user_id', $user->getAuthIdentifier())
            ->delete();
    }
}
