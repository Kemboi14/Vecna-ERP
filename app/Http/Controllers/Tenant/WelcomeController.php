<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Completes sign-up: a signed, single-use link logs the new owner into the workspace.
 */
class WelcomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'This sign-in link has expired. Please sign in with your password.');

        $nonce = (string) $request->query('nonce');

        // Cache keys are tenant-scoped; add() is atomic, so the link works only once.
        if ($nonce === '' || ! Cache::add('welcome-link:' . $nonce, true, now()->addMinutes(15))) {
            return redirect('/app/login');
        }

        $user = User::query()->where('is_active', true)->find($request->query('user'));

        if (! $user) {
            return redirect('/app/login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/app');
    }
}
