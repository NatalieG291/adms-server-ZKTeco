<?php

namespace Tests\Feature;

use App\Http\Controllers\iclockController;
use App\Services\CompanyDirectory;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class CompanyDirectoryTest extends TestCase
{
    public function test_company_directory_trims_values_and_lookup_keys(): void
    {
        $allQuery = Mockery::mock();
        $allQuery->shouldReceive('select')
            ->with('NOMBRE as nombre', 'CLAVE as clave')
            ->andReturnSelf();
        $allQuery->shouldReceive('whereNotNull')->with('PATH_TRABAJO')->andReturnSelf();
        $allQuery->shouldReceive('where')->with('PATH_TRABAJO', '<>', '')->andReturnSelf();
        $allQuery->shouldReceive('whereLike')
            ->with('PATH_TRABAJO', '%' . now()->year . '%')
            ->andReturnSelf();
        $allQuery->shouldReceive('orderBy')->with('NOMBRE')->andReturnSelf();
        $allQuery->shouldReceive('get')->andReturn(collect([
            (object) ['nombre' => ' Empresa ', 'clave' => ' KEY '],
        ]));

        $findQuery = Mockery::mock();
        $findQuery->shouldReceive('select')
            ->with('NOMBRE as nombre', 'CLAVE as clave', 'PATH_TRABAJO as path_trabajo')
            ->andReturnSelf();
        $findQuery->shouldReceive('where')->with('CLAVE', 'KEY')->andReturnSelf();
        $findQuery->shouldReceive('whereNotNull')->with('PATH_TRABAJO')->andReturnSelf();
        $findQuery->shouldReceive('where')->with('PATH_TRABAJO', '<>', '')->andReturnSelf();
        $findQuery->shouldReceive('whereLike')
            ->with('PATH_TRABAJO', '%' . now()->year . '%')
            ->andReturnSelf();
        $findQuery->shouldReceive('first')->andReturn((object) [
            'nombre' => ' Empresa ',
            'clave' => ' KEY ',
            'path_trabajo' => ' DATABASE ',
        ]);

        $prefixQuery = Mockery::mock();
        $prefixQuery->shouldReceive('where')->with('CLAVE', 'PREKEY')->andReturnSelf();
        $prefixQuery->shouldReceive('value')->with('VALOR')->andReturn(' 3 ');

        $connection = Mockery::mock();
        $connection->shouldReceive('table')
            ->with('Supervisor_Giro.RFCEMP')
            ->andReturn($allQuery, $findQuery);
        $connection->shouldReceive('table')
            ->with('Supervisor_Giro.ParametrosReloj')
            ->andReturn($prefixQuery);
        DB::shouldReceive('connection')->with('giro')->times(3)->andReturn($connection);

        $directory = app(CompanyDirectory::class);
        $all = $directory->all();
        $company = $directory->find(' KEY ');

        $this->assertSame('Empresa', $all->first()->nombre);
        $this->assertSame('KEY', $all->first()->clave);
        $this->assertSame('Empresa', $company->nombre);
        $this->assertSame('KEY', $company->clave);
        $this->assertSame('DATABASE', $company->path_trabajo);
        $this->assertSame('3', $directory->prefixFor(' KEY '));
    }

    public function test_it_resolves_an_employee_to_the_company_with_the_longest_matching_prefix(): void
    {
        $companiesQuery = Mockery::mock();
        $companiesQuery->shouldReceive('select')
            ->with('NOMBRE as nombre', 'CLAVE as clave', 'PATH_TRABAJO as path_trabajo')
            ->andReturnSelf();
        $companiesQuery->shouldReceive('whereNotNull')->with('PATH_TRABAJO')->andReturnSelf();
        $companiesQuery->shouldReceive('where')->with('PATH_TRABAJO', '<>', '')->andReturnSelf();
        $companiesQuery->shouldReceive('whereLike')
            ->with('PATH_TRABAJO', '%' . now()->year . '%')
            ->andReturnSelf();
        $companiesQuery->shouldReceive('get')->andReturn(collect([
            (object) ['nombre' => 'Empresa A', 'clave' => 'A ', 'path_trabajo' => 'DATABASE_A '],
            (object) ['nombre' => 'Empresa B', 'clave' => 'B ', 'path_trabajo' => 'DATABASE_B '],
        ]));

        $prefixesQuery = Mockery::mock();
        $prefixesQuery->shouldReceive('select')
            ->with('CLAVE as clave', 'VALOR as valor')
            ->andReturnSelf();
        $prefixesQuery->shouldReceive('whereIn')
            ->withArgs(fn ($column, $values) => $column === 'CLAVE'
                && collect($values)->sort()->values()->all() === ['PREA', 'PREB'])
            ->andReturnSelf();
        $prefixesQuery->shouldReceive('get')->andReturn(collect([
            (object) ['clave' => 'PREA ', 'valor' => '2 '],
            (object) ['clave' => 'PREB ', 'valor' => '21 '],
        ]));

        $connection = Mockery::mock();
        $connection->shouldReceive('table')
            ->with('Supervisor_Giro.RFCEMP')
            ->andReturn($companiesQuery);
        $connection->shouldReceive('table')
            ->with('Supervisor_Giro.ParametrosReloj')
            ->andReturn($prefixesQuery);
        DB::shouldReceive('connection')->with('giro')->twice()->andReturn($connection);

        $company = app(CompanyDirectory::class)->findByEmployeeId('210123');

        $this->assertSame('B', $company->clave);
        $this->assertSame('DATABASE_B', $company->path_trabajo);
        $this->assertSame('21', $company->prefijo);
    }

    public function test_employee_visibility_includes_selected_company_and_unidentified_employees(): void
    {
        config(['company.multiempresa' => true]);
        session()->put('company_key', 'B');

        [$condition, $bindings] = app(CompanyDirectory::class)
            ->employeeVisibilityCondition('e.Company');

        $this->assertSame('(e.Company = ? OR e.Company IS NULL)', $condition);
        $this->assertSame(['B'], $bindings);
    }

    public function test_iclock_user_records_use_the_resolved_company_database(): void
    {
        config(['company.multiempresa' => true]);
        $this->mockCompanyDirectoryQueries();

        $employeeQuery = Mockery::mock();
        $employeeQuery->shouldReceive('select')
            ->with(Mockery::type(Expression::class))
            ->andReturnSelf();
        $employeeQuery->shouldReceive('where')->with('CLAVE', '0123456789')->andReturnSelf();
        $employeeQuery->shouldReceive('first')->once()->andReturn((object) ['nombre' => 'Empleado']);

        $clientConnection = Mockery::mock();
        $clientConnection->shouldReceive('table')
            ->with('Supervisor_Giro.EMPPRIN')
            ->once()
            ->andReturn($employeeQuery);

        $employeesQuery = Mockery::mock();
        $employeesQuery->shouldReceive('updateOrInsert')
            ->with(
                ['employee_id' => '210123456789'],
                Mockery::on(fn ($values) => $values['Company'] === 'B'
                    && $values['name'] === 'Empleado')
            )
            ->once();

        DB::shouldReceive('purge')->with('cliente')->once();
        DB::shouldReceive('connection')->with('cliente')->once()->andReturn($clientConnection);
        DB::shouldReceive('table')->with('employees')->once()->andReturn($employeesQuery);
        DB::shouldReceive('raw')
            ->with("RTRIM(NOMBREP) + ' ' + RTRIM(NOMBREM) + ' ' + RTRIM(NOMBREN) as nombre")
            ->once()
            ->andReturn(new Expression("RTRIM(NOMBREP) + ' ' + RTRIM(NOMBREM) + ' ' + RTRIM(NOMBREN) as nombre"));

        $request = Request::create(
            '/iclock/cdata',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain'],
            "USER PIN=210123456789\tPri=0"
        );
        $response = (new iclockController())->receiveUser($request);

        $this->assertSame('OK', $response);
        $this->assertSame('DATABASE_B', config('database.connections.cliente.database'));
    }

    public function test_iclock_user_missing_from_empprin_is_saved_as_unidentified(): void
    {
        config(['company.multiempresa' => true]);
        $this->mockCompanyDirectoryQueries();

        $employeeQuery = Mockery::mock();
        $employeeQuery->shouldReceive('select')
            ->with(Mockery::type(Expression::class))
            ->andReturnSelf();
        $employeeQuery->shouldReceive('where')->with('CLAVE', '0000000000')->andReturnSelf();
        $employeeQuery->shouldReceive('first')->once()->andReturn(null);

        $clientConnection = Mockery::mock();
        $clientConnection->shouldReceive('table')
            ->with('Supervisor_Giro.EMPPRIN')
            ->once()
            ->andReturn($employeeQuery);

        $employeesQuery = Mockery::mock();
        $employeesQuery->shouldReceive('updateOrInsert')
            ->with(
                ['employee_id' => '210000000000'],
                Mockery::on(fn ($values) => $values['Company'] === null
                    && $values['name'] === 'Unknown Person')
            )
            ->once();

        DB::shouldReceive('purge')->with('cliente')->twice();
        DB::shouldReceive('connection')->with('cliente')->once()->andReturn($clientConnection);
        DB::shouldReceive('table')->with('employees')->once()->andReturn($employeesQuery);
        DB::shouldReceive('raw')
            ->with("RTRIM(NOMBREP) + ' ' + RTRIM(NOMBREM) + ' ' + RTRIM(NOMBREN) as nombre")
            ->once()
            ->andReturn(new Expression("RTRIM(NOMBREP) + ' ' + RTRIM(NOMBREM) + ' ' + RTRIM(NOMBREN) as nombre"));

        $request = Request::create(
            '/iclock/cdata',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain'],
            "USER PIN=210000000000\tName=Unknown Person\tPri=0"
        );
        $response = (new iclockController())->receiveUser($request);

        $this->assertSame('OK', $response);
        $this->assertNull(config('database.connections.cliente.database'));
    }

    private function mockCompanyDirectoryQueries(): void
    {
        $companiesQuery = Mockery::mock();
        $companiesQuery->shouldReceive('select')
            ->with('NOMBRE as nombre', 'CLAVE as clave', 'PATH_TRABAJO as path_trabajo')
            ->andReturnSelf();
        $companiesQuery->shouldReceive('whereNotNull')->with('PATH_TRABAJO')->andReturnSelf();
        $companiesQuery->shouldReceive('where')->with('PATH_TRABAJO', '<>', '')->andReturnSelf();
        $companiesQuery->shouldReceive('whereLike')
            ->with('PATH_TRABAJO', '%' . now()->year . '%')
            ->andReturnSelf();
        $companiesQuery->shouldReceive('get')->andReturn(collect([
            (object) ['nombre' => 'Empresa A', 'clave' => 'A ', 'path_trabajo' => 'DATABASE_A '],
            (object) ['nombre' => 'Empresa B', 'clave' => 'B ', 'path_trabajo' => 'DATABASE_B '],
        ]));

        $prefixesQuery = Mockery::mock();
        $prefixesQuery->shouldReceive('select')
            ->with('CLAVE as clave', 'VALOR as valor')
            ->andReturnSelf();
        $prefixesQuery->shouldReceive('whereIn')
            ->withArgs(fn ($column, $values) => $column === 'CLAVE'
                && collect($values)->sort()->values()->all() === ['PREA', 'PREB'])
            ->andReturnSelf();
        $prefixesQuery->shouldReceive('get')->andReturn(collect([
            (object) ['clave' => 'PREA ', 'valor' => '2 '],
            (object) ['clave' => 'PREB ', 'valor' => '21 '],
        ]));

        $connection = Mockery::mock();
        $connection->shouldReceive('table')
            ->with('Supervisor_Giro.RFCEMP')
            ->andReturn($companiesQuery);
        $connection->shouldReceive('table')
            ->with('Supervisor_Giro.ParametrosReloj')
            ->andReturn($prefixesQuery);
        DB::shouldReceive('connection')->with('giro')->twice()->andReturn($connection);
    }
}
