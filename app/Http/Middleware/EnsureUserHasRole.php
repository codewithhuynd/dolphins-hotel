<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            abort(403, 'Bạn không đủ quyền truy cập chức năng này. Nếu cần, vui lòng liên hệ chủ khách sạn.');
        }

        return $next($request);
    }
}
