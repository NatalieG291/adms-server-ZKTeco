<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class SetCompanyDatabase
{
    public function handle(Request $request, Closure $next): Response
    {
        $database = config('company.multiempresa')
            ? $request->session()->get('company_database')
            : config('company.default_database');

        if (config('company.multiempresa') && Auth::check()) {
            $companyKey = $request->session()->get('company_key');
            $user = Auth::user();
            $hasAccess = $companyKey !== null
                && ($user->hasRole('admin') || DB::table('user_companies')
                    ->where('user_id', $user->id)
                    ->where('company_key', $companyKey)
                    ->exists());

            if (!$hasAccess || $database === null || trim($database) === '') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login');
            }
        }

        config([
            'database.connections.cliente.database' => $database,
        ]);
        DB::purge('cliente');

        return $next($request);
    }
}
