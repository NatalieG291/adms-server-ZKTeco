<?php

namespace Tests\Feature;

use App\Http\Middleware\SetCompanyDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SetCompanyDatabaseTest extends TestCase
{
    public function test_cliente_connection_uses_database_from_session_in_multiempresa_mode(): void
    {
        config([
            'company.multiempresa' => true,
            'database.connections.cliente.database' => 'STATIC_DATABASE',
        ]);

        $request = Request::create('/employees');
        $session = app('session.store');
        $session->start();
        $session->put('company_database', 'DATABASE_FROM_PATH_TRABAJO');
        $request->setLaravelSession($session);

        $response = app(SetCompanyDatabase::class)->handle(
            $request,
            fn () => response(config('database.connections.cliente.database'))
        );

        $this->assertSame('DATABASE_FROM_PATH_TRABAJO', $response->getContent());
    }
}
