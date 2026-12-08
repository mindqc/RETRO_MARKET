<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRole
{
    /**
     * Restrict access strictly to supreme Admin accounts.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user() ?? $request->user();
        $roleValue = $user?->role instanceof \BackedEnum
            ? strtolower((string) $user->role->value)
            : strtolower((string) ($user?->role ?? ''));

        if (! (($user?->isAdmin() ?? false) || $roleValue === 'admin')) {
            abort(403, 'Chỉ Quản trị viên (Admin) mới có quyền truy cập khu vực Hệ thống.');
        }

        return $next($request);
    }
}
