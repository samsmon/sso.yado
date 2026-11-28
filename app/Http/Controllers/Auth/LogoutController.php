<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RevokeTokenAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutController extends Controller
{
    public function __construct(
        private readonly RevokeTokenAction $revokeTokenAction,
        private readonly AuditLogService $auditLog,
    ) {}

    public function destroy(Request $request): RedirectResponse
    {
        // GET stays for client apps (same-site redirect), but other sites cannot force it.
        abort_if($request->isMethod('get') && $request->header('Sec-Fetch-Site') === 'cross-site', 403);

        /** @var User $user */
        $user = Auth::user();

        if ($user) {
            $this->revokeTokenAction->execute($user);
            $this->auditLog->record('auth.logout', 'Logout', $user);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirectUri = $request->query('redirect_uri');

        if ($redirectUri && $this->isAllowedRedirectUri($redirectUri)) {
            return redirect()->away($redirectUri);
        }

        return redirect()->route('login');
    }

    private function isAllowedRedirectUri(string $uri): bool
    {
        $parsed = parse_url($uri);

        if (empty($parsed['host'])) {
            return false;
        }

        $host = $parsed['host'];
        $scheme = $parsed['scheme'] ?? '';

        // Localhost hanya untuk development
        if (! app()->isProduction() && in_array($host, ['localhost', '127.0.0.1'], true)) {
            return in_array($scheme, ['https', 'http'], true);
        }

        if ($scheme !== 'https') {
            return false;
        }

        // Cek apakah host terdaftar di salah satu OAuth client redirect_uris
        return \Laravel\Passport\Client::where('revoked', false)
            ->get()
            ->contains(function ($client) use ($host) {
                foreach ($client->redirect_uris as $registeredUri) {
                    if (parse_url($registeredUri, PHP_URL_HOST) === $host) {
                        return true;
                    }
                }
                return false;
            });
    }
}
