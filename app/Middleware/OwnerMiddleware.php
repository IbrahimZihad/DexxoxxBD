<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use Closure;

/** Admin-only actions: settings, user management, coupons, anything destructive. */
final class OwnerMiddleware implements MiddlewareContract
{
    public function __construct(private string $argument = '')
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user === null) {
            // JSON callers get a real 401 instead of a login page. Browser forms
            // keep the friendly redirect because a 401 page would lose their work.
            if ($request->wantsJson()) {
                return Response::json([
                    'ok' => false,
                    'message' => 'Sign in as an administrator to continue.',
                    'code' => 'unauthenticated',
                ], 401);
            }

            return Response::redirect(route('admin.login') . '?reason=required');
        }

        if ((string) $user['role'] !== 'admin') {
            Logger::security('owner_gate_denied', [
                'user_id' => $user['id'],
                'role' => $user['role'],
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);

            if ($request->wantsJson()) {
                return Response::json([
                    'ok' => false,
                    'message' => 'Only an administrator can do that.',
                    'code' => 'forbidden',
                ], 403);
            }

            throw new HttpException(403, 'Only an administrator can do that.');
        }

        return $next($request);
    }
}
