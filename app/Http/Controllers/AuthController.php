<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\CompanyDirectory;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->intended('/devices');
        }

        return view('auth.login', [
            'empresas' => config('company.multiempresa')
                ? app(CompanyDirectory::class)->all()
                : collect(),
        ]);
    }

    public function empresas()
    {
        return $this->showLogin();
    }

    public function login(Request $request)
    {
        $rules = [
            'email' => ['required', 'email'],
            'password' => ['required'],
        ];
        if (config('company.multiempresa')) {
            $rules['empresa'] = ['required', 'string'];
        }
        $validated = $request->validate($rules);
        $credentials = [
            'email' => $validated['email'],
            'password' => $validated['password'],
        ];

        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            if (config('company.multiempresa')) {
                $directory = app(CompanyDirectory::class);
                $company = $directory->find($validated['empresa']);
                $user = Auth::user();
                $hasAccess = $user->hasRole('admin') || DB::table('user_companies')
                    ->where('user_id', $user->id)
                    ->where('company_key', $validated['empresa'])
                    ->exists();

                if (!$company || !$hasAccess) {
                    Auth::logout();

                    return back()->withErrors([
                        'empresa' => 'No tienes permiso para consultar la empresa seleccionada.',
                    ])->onlyInput('email');
                }

                $prefix = $directory->prefixFor($company->clave);
                if ($prefix === null || trim($prefix) === '') {
                    Auth::logout();

                    return back()->withErrors([
                        'empresa' => 'La empresa seleccionada no tiene un prefijo configurado.',
                    ])->onlyInput('email');
                }
            }

            $request->session()->regenerate();

            if (config('company.multiempresa')) {
                $request->session()->put([
                    'company_key' => $company->clave,
                    'company_name' => $company->nombre,
                    'company_database' => $company->path_trabajo,
                    'company_prefix' => $prefix,
                ]);

                // $company = (object) [
                //     'prefijo' => (string) config('company.default_prefix'),
                //     'path_trabajo' => config('company.default_database'),
                // ];

                config(['database.connections.cliente.database' => $company->path_trabajo]);
                DB::purge('cliente');
            }

            return redirect()->route('devices.index');
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login');
    }
}


