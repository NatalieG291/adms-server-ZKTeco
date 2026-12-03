<?php

namespace Tests\Feature;

use App\Http\Controllers\iclockController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class UnifiedBiometricReceiveTest extends TestCase
{
    public function test_biodata_records_keep_template_indexes_and_store_other_types(): void
    {
        $fingerLog = Mockery::mock();
        $fingerLog->shouldReceive('insert')->once();

        $biometricTemplates = Mockery::mock();
        $storedTemplates = [];
        $biometricTemplates->shouldReceive('updateOrInsert')
            ->times(4)
            ->withArgs(function (array $identity, array $values) use (&$storedTemplates): bool {
                $storedTemplates[] = [$identity, $values];

                return true;
            });

        $fingerprints = Mockery::mock();
        $fingerprintIndexes = [];
        $fingerprints->shouldReceive('updateOrInsert')
            ->twice()
            ->withArgs(function (array $identity) use (&$fingerprintIndexes): bool {
                $fingerprintIndexes[] = $identity['template_index'];

                return true;
            });

        $faces = Mockery::mock();
        $faces->shouldReceive('updateOrInsert')
            ->once()
            ->withArgs(fn (array $identity): bool => $identity === [
                'pin' => '205989',
                'fid' => 0,
                'template_index' => 0,
            ]);

        $pendingQuery = Mockery::mock();
        $pendingQuery->shouldReceive('where')->with('pin', '205989')->andReturnSelf();
        $pendingQuery->shouldReceive('where')->with('fid', '0')->andReturnSelf();
        $pendingQuery->shouldReceive('first')->once()->andReturn(null);

        DB::shouldReceive('table')->with('finger_log')->once()->andReturn($fingerLog);
        DB::shouldReceive('table')->with('biometric_templates')->times(4)->andReturn($biometricTemplates);
        DB::shouldReceive('table')->with('fingerprints')->twice()->andReturn($fingerprints);
        DB::shouldReceive('table')->with('faces')->once()->andReturn($faces);
        DB::shouldReceive('table')->with('pending_replications')->once()->andReturn($pendingQuery);

        $request = Request::create(
            '/iclock/cdata?SN=DEVICE-1&table=BIODATA',
            'POST',
            ['SN' => 'DEVICE-1', 'table' => 'BIODATA'],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain'],
            implode("\n", [
                'BIODATA Pin=205989 No=0 Index=0 Valid=1 Duress=0 Type=1 MajorVer=12 MinorVer=0 Format=0 Tmp=YmluYXJ5',
                'BIODATA Pin=205989 No=0 Index=1 Valid=1 Duress=0 Type=1 MajorVer=12 MinorVer=0 Format=0 Tmp=YmluYXJ5Mg==',
                'BIODATA Pin=205989 No=0 Index=0 Valid=1 Duress=0 Type=2 MajorVer=8 MinorVer=0 Format=0 Tmp=ZmFjZQ==',
                'BIODATA Pin=205989 No=0 Index=0 Valid=1 Duress=0 Type=8 MajorVer=1 MinorVer=0 Format=0 Tmp=cGFsbQ==',
            ])
        );

        $response = (new iclockController)->receiveRecords($request);

        $this->assertSame([0, 1], $fingerprintIndexes);
        $this->assertSame('OK:4', $response);
        $this->assertSame([1, 1, 2, 8], array_column(array_column($storedTemplates, 0), 'bio_type'));
        $this->assertSame([0, 1, 0, 0], array_column(array_column($storedTemplates, 0), 'template_index'));
    }

    public function test_biodata_uses_protocol_defaults_for_optional_fields(): void
    {
        $fingerLog = Mockery::mock();
        $fingerLog->shouldReceive('insert')->once();

        $biometricTemplates = Mockery::mock();
        $biometricTemplates->shouldReceive('updateOrInsert')
            ->once()
            ->withArgs(fn (array $identity, array $values): bool => $identity === [
                'pin' => '205989',
                'bio_type' => 8,
                'biological_no' => 0,
                'template_index' => 0,
            ] && $values['valid'] === 1
                && $values['duress'] === 0
                && $values['major_version'] === null
                && $values['minor_version'] === null
                && $values['format'] === 0);

        DB::shouldReceive('table')->with('finger_log')->once()->andReturn($fingerLog);
        DB::shouldReceive('table')->with('biometric_templates')->once()->andReturn($biometricTemplates);

        $request = Request::create(
            '/iclock/cdata?SN=DEVICE-1&table=BIODATA',
            'POST',
            ['SN' => 'DEVICE-1', 'table' => 'BIODATA'],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain'],
            'BIODATA Pin=205989 Type=8 Tmp=cGFsbQ=='
        );

        $response = (new iclockController)->receiveRecords($request);

        $this->assertSame('OK:1', $response);
    }

    public function test_biodata_multiple_records_in_one_line_are_all_stored(): void
    {
        $fingerLog = Mockery::mock();
        $fingerLog->shouldReceive('insert')->once();

        $biometricTemplates = Mockery::mock();
        $storedIdentity = [];
        $biometricTemplates->shouldReceive('updateOrInsert')
            ->twice()
            ->withArgs(function (array $identity) use (&$storedIdentity): bool {
                $storedIdentity[] = $identity;

                return true;
            });

        $faces = Mockery::mock();
        $faces->shouldReceive('updateOrInsert')->twice();

        DB::shouldReceive('table')->with('finger_log')->once()->andReturn($fingerLog);
        DB::shouldReceive('table')->with('biometric_templates')->twice()->andReturn($biometricTemplates);
        DB::shouldReceive('table')->with('faces')->twice()->andReturn($faces);

        $request = Request::create(
            '/iclock/cdata?SN=DEVICE-1&table=BIODATA',
            'POST',
            ['SN' => 'DEVICE-1', 'table' => 'BIODATA'],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain'],
            'BIODATA Pin=205989 No=0 Index=0 Valid=1 Duress=0 Type=2 MajorVer=12 MinorVer=0 Format=0 Tmp=apUBEOAH3 BIODATA Pin=205989 No=0 Index=2 Valid=1 Duress=0 Type=2 MajorVer=12 MinorVer=0 Format=0 Tmp=apUBEOA'
        );

        $response = (new iclockController)->receiveRecords($request);

        $this->assertSame('OK:2', $response);
        $this->assertSame([0, 2], array_column($storedIdentity, 'template_index'));
    }
}
