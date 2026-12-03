<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Services\CompanyDirectory;
use DB;
use Illuminate\Validation\Rule;

class UsersController extends Controller
{
    public function index()
    {
        $users = DB::Table('users')->get();

        $companies = config('company.multiempresa')
            ? app(CompanyDirectory::class)->all()
            : collect();

        return view('users.index', compact('users', 'companies'));
    }

    public function getCompanies()
    {
        $companies = config('company.multiempresa')
            ? app(CompanyDirectory::class)->all()
            : collect();

        return response()->json(['companies' => $companies]);
    }

    public function getPermissions(Request $request){
        $permissions = DB::table('permissions')
            ->select('name', 'description')
            ->get();

        return response()->json(['permissions' => $permissions]);
    }

    public function getUserPermissions(Request $request){
        $id = DB::table('users')->select('id')->where('email', '=', $request->email)->get();
        $user = User::find($id[0]->id);

        $permissions = $user->permissions;
        $user->setAttribute('company_keys', DB::table('user_companies')
            ->where('user_id', $user->id)
            ->pluck('company_key'));

        return response()->json(['data' => $user]);
    }

    public function store(Request $request)
    {
        $this->validateCompanyAssignments($request);
        $id = DB::table('users')->select('id')->where('email', '=', $request->email)->get();
        if($id->isNotEmpty()){
            return $this->update($request);
        }
        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => bcrypt($request->pass),
        ]);

        if ($request->roles) {
            $user->syncRoles($request->roles);
        }

        if ($request->perm) {
            $user->syncPermissions($request->perm);
        }

        if (config('company.multiempresa')) {
            $this->syncCompanyAccess($user, $request->input('companies', []));
        }

        return $user->load('roles', 'permissions');
    }

    public function update(Request $request)
    {
        $this->validateCompanyAssignments($request);
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        // Actualizar datos básicos
        $id = DB::table('users')->select('id')->where('email', '=', $request->email)->get();
        $user = User::find($id[0]->id);
        $pass = $request->pass;
        if ($request->filled('pass')) {
            $user->update([
                'name' => $request->name,
                'email' => $request->email,
                'password' => bcrypt($request->pass),
            ]);
        } else {
            $user->update([
                'name' => $request->name,
                'email' => $request->email,
            ]);
        }

        if ($request->has('roles')) {
            $user->syncRoles($request->roles);
        }

        if ($request->has('perm')) {

            $user->syncPermissions($request->perm);
        }

        if (config('company.multiempresa') && $request->has('companies')) {
            $this->syncCompanyAccess($user, $request->input('companies'));
        }

        return $user->load('roles', 'permissions');
    }

    private function validateCompanyAssignments(Request $request): void
    {
        if (!config('company.multiempresa')) {
            return;
        }

        $companyKeys = app(CompanyDirectory::class)->all()->pluck('clave')->all();
        $request->validate([
            'companies' => ['sometimes', 'array'],
            'companies.*' => ['required', 'string', Rule::in($companyKeys)],
        ]);
    }

    private function syncCompanyAccess(User $user, array $companyKeys): void
    {
        DB::table('user_companies')->where('user_id', $user->id)->delete();

        if ($companyKeys !== []) {
            DB::table('user_companies')->insert(
                collect($companyKeys)->unique()->map(fn (string $companyKey) => [
                    'user_id' => $user->id,
                    'company_key' => $companyKey,
                ])->all()
            );
        }
    }

    public function destroy(Request $request)
    {
        $id = DB::table('users')->select('id')->where('email', '=', $request->email)->get();
        $user = User::find($id[0]->id);
        $user->delete();
        return response()->json(['message' => 'Usuario eliminado']);
    }
}