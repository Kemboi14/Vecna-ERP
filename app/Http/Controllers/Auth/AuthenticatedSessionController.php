<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WorkspaceLinks;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Core\Models\Tenant;
use Modules\Core\Models\TenantUser;

/**
 * Central sign-in.
 *
 * One form for everyone: platform administrators are signed into /admin; workspace users
 * are matched to their workspace(s) by e-mail and password and handed over with a
 * single-use signed link. Errors never reveal whether an e-mail exists.
 */
class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse|View
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $email = strtolower(trim($credentials['email']));

        // 1. Vecna platform administrators (central database).
        $admin = User::query()->where('email', $email)->first();

        if ($admin && $admin->is_active !== false && $admin->hasRole(User::SUPER_ADMIN) && Hash::check($credentials['password'], $admin->password)) {
            Auth::login($admin, $request->boolean('remember'));
            $request->session()->regenerate();

            return redirect()->intended('/admin');
        }

        // 2. Workspace users: check the password inside every workspace the e-mail belongs to.
        $matches = TenantUser::query()
            ->where('email', $email)
            ->with('tenant.domains')
            ->get()
            ->map(fn (TenantUser $entry) => $entry->tenant)
            ->filter(fn (?Tenant $tenant) => $tenant?->is_active)
            ->filter(fn (Tenant $tenant) => $tenant->run(function () use ($email, $credentials) {
                $user = User::query()->where('email', $email)->where('is_active', true)->first();

                return $user !== null && Hash::check($credentials['password'], $user->password);
            }))
            ->values();

        if ($matches->isEmpty()) {
            throw ValidationException::withMessages([
                'email' => 'These details do not match our records. Check your e-mail and password.',
            ]);
        }

        if ($matches->count() === 1) {
            return redirect()->away(RegisteredUserController::welcomeUrl($matches->first(), $email));
        }

        return view('auth.choose-workspace', [
            'email' => $email,
            'workspaces' => $matches->map(fn (Tenant $tenant) => [
                'name' => $tenant->name,
                'address' => $tenant->primaryDomain(),
                'url' => RegisteredUserController::welcomeUrl($tenant, $email),
            ]),
        ]);
    }

    /** Go to a workspace's own sign-in page by its address. */
    public function workspace(Request $request): RedirectResponse
    {
        $data = $request->validate(['workspace' => ['required', 'string', 'max:63']]);

        $slug = Str::of($data['workspace'])->lower()->trim()
            ->replace(['https://', 'http://'], '')
            ->before('.')
            ->toString();

        $tenant = Tenant::query()->find($slug);

        if (! $tenant || ! $tenant->is_active) {
            return back()->withInput()->withErrors(['workspace' => 'We could not find a workspace with that address.']);
        }

        return redirect()->away($tenant->url('/app/login'));
    }

    /** E-mail the user links to all their workspaces. Same response whether or not the e-mail exists. */
    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $email = strtolower($data['email']);

        $workspaces = TenantUser::query()
            ->where('email', $email)
            ->with('tenant.domains')
            ->get()
            ->filter(fn (TenantUser $entry) => $entry->tenant?->is_active)
            ->map(fn (TenantUser $entry) => ['name' => $entry->tenant->name, 'url' => $entry->tenant->url('/app/login')])
            ->values()
            ->all();

        if ($workspaces !== []) {
            Mail::to($email)->send(new WorkspaceLinks($email, $workspaces));
        }

        return back()->with('status', 'If that e-mail belongs to a Vecna workspace, a sign-in link is on its way.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
