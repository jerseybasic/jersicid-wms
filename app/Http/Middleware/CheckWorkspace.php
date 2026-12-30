<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckWorkspace
{
    public function handle(Request $request, Closure $next, string ...$workspaces): Response
    {
        if (!$request->user()) {
            abort(403, 'Unauthorized');
        }

        if ($request->user()->role === 'OWNER') {
            return $next($request);
        }
        $userWorkspace = $request->user()->workspace_default;

        if (!in_array($userWorkspace, $workspaces)) {
            abort(403, 'WORKSPACE ANDA TIDAK MEMILIKI AKSES KE MODUL INI.');
        }

        return $next($request);
    }
}
