<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\CompanyDirectory;
use Mockery;
use Tests\TestCase;

class LoginCompaniesTest extends TestCase
{
    public function test_login_page_loads_companies_when_multiempresa_is_enabled(): void
    {
        config(['company.multiempresa' => true]);

        $query = Mockery::mock();
        $query->shouldReceive('select')
            ->with('NOMBRE as nombre', 'CLAVE as clave')
            ->andReturnSelf();
        $query->shouldReceive('whereNotNull')->with('PATH_TRABAJO')->andReturnSelf();
        $query->shouldReceive('where')->with('PATH_TRABAJO', '<>', '')->andReturnSelf();
        $query->shouldReceive('whereLike')
            ->with('PATH_TRABAJO', '%' . now()->year . '%')
            ->andReturnSelf();
        $query->shouldReceive('orderBy')->with('NOMBRE')->andReturnSelf();
        $query->shouldReceive('get')
            ->once()
            ->andReturn(collect([(object) [
                'clave' => now()->year . '-ACME',
                'nombre' => 'Acme',
                'path_trabajo' => now()->year . 'ACME',
            ]]));

        $parameters = Mockery::mock();
        $parameters->shouldReceive('where')->with('CLAVE', 'PREAPE')->andReturnSelf();
        $parameters->shouldReceive('value')->with('VALOR')->once()->andReturn('2');

        $connection = Mockery::mock();
        $connection->shouldReceive('table')
            ->with('Supervisor_Giro.RFCEMP')
            ->andReturn($query);
        $connection->shouldReceive('table')
            ->with('Supervisor_Giro.ParametrosReloj')
            ->andReturn($parameters);

        DB::shouldReceive('connection')
            ->with('giro')
            ->twice()
            ->andReturn($connection);
        DB::shouldReceive('purge')->with('cliente')->once();

        $this->get('/login')
            ->assertOk()
            ->assertSee('<option value="' . now()->year . '-ACME"', false)
            ->assertSee('Acme');

        $this->assertSame('2', app(CompanyDirectory::class)->prefixFor('APE'));
    }

}
