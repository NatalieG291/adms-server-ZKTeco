<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CompanyDirectory
{
    public function all(): Collection
    {
        $companies = DB::connection('giro')
            ->table('Supervisor_Giro.RFCEMP')
            ->select('NOMBRE as nombre', 'CLAVE as clave')
            ->whereNotNull('PATH_TRABAJO')
            ->where('PATH_TRABAJO', '<>', '')
            ->whereLike('PATH_TRABAJO', '%' . now()->year . '%')
            ->orderBy('NOMBRE')
            ->get();

        return $this->normalizeCompanies($companies);
    }

    public function find(string $key): ?object
    {
        $company = DB::connection('giro')
            ->table('Supervisor_Giro.RFCEMP')
            ->select('NOMBRE as nombre', 'CLAVE as clave', 'PATH_TRABAJO as path_trabajo')
            ->where('CLAVE', trim($key))
            ->whereNotNull('PATH_TRABAJO')
            ->where('PATH_TRABAJO', '<>', '')
            ->whereLike('PATH_TRABAJO', '%' . now()->year . '%')
            ->first();

        return $company ? $this->normalizeCompany($company) : null;
    }

    public function prefixFor(string $key): ?string
    {
        $prefix = DB::connection('giro')
            ->table('Supervisor_Giro.ParametrosReloj')
            ->where('CLAVE', 'PRE' . trim($key))
            ->value('VALOR');

        return $prefix === null ? null : trim((string) $prefix);
    }

    public function findByEmployeeId(string $employeeId): ?object
    {
        $companies = $this->companiesWithPrefixes();

        if ($companies->isEmpty()) {
            return null;
        }

        $matches = $companies
            ->filter(fn ($company) => $company->prefijo !== ''
                && str_starts_with(trim($employeeId), $company->prefijo))
            ->sortByDesc(fn ($company) => strlen($company->prefijo))
            ->values();

        if ($matches->isEmpty()) {
            return null;
        }

        $longestPrefixLength = strlen($matches->first()->prefijo);
        $longestMatches = $matches->filter(
            fn ($company) => strlen($company->prefijo) === $longestPrefixLength
        );

        return $longestMatches->count() === 1 ? $longestMatches->first() : null;
    }

    public function employeeVisibilityCondition(string $companyColumn): ?array
    {
        if (!config('company.multiempresa')) {
            return null;
        }

        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $companyColumn)) {
            throw new \InvalidArgumentException('Invalid company column.');
        }

        $selectedKey = trim((string) session('company_key', ''));

        if ($selectedKey === '') {
            return ['1 = 0', []];
        }

        return ["({$companyColumn} = ? OR {$companyColumn} IS NULL)", [$selectedKey]];
    }

    private function companiesWithPrefixes(): Collection
    {
        $companies = DB::connection('giro')
            ->table('Supervisor_Giro.RFCEMP')
            ->select('NOMBRE as nombre', 'CLAVE as clave', 'PATH_TRABAJO as path_trabajo')
            ->whereNotNull('PATH_TRABAJO')
            ->where('PATH_TRABAJO', '<>', '')
            ->whereLike('PATH_TRABAJO', '%' . now()->year . '%')
            ->get();
        $companies = $this->normalizeCompanies($companies)
            ->filter(fn ($company) => $company->clave !== '' && $company->path_trabajo !== '')
            ->values();

        if ($companies->isEmpty()) {
            return $companies;
        }

        $prefixes = DB::connection('giro')
            ->table('Supervisor_Giro.ParametrosReloj')
            ->select('CLAVE as clave', 'VALOR as valor')
            ->whereIn('CLAVE', $companies->map(fn ($company) => 'PRE' . $company->clave))
            ->get()
            ->mapWithKeys(fn ($parameter) => [
                trim((string) $parameter->clave) => trim((string) $parameter->valor),
            ]);

        return $companies->map(function ($company) use ($prefixes) {
            $company->prefijo = $prefixes->get('PRE' . $company->clave, '');

            return $company;
        });
    }

    private function normalizeCompanies(Collection $companies): Collection
    {
        return $companies->map(fn ($company) => $this->normalizeCompany($company));
    }

    private function normalizeCompany(object $company): object
    {
        foreach (['nombre', 'clave', 'path_trabajo', 'prefijo'] as $field) {
            if (isset($company->{$field})) {
                $company->{$field} = trim((string) $company->{$field});
            }
        }

        return $company;
    }

}
