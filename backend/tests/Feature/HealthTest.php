<?php

use Illuminate\Support\Facades\DB;

it('reports that the API and database work', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson(['data' => ['status' => 'ok', 'checks' => ['database' => true]]]);
});

it('reports a database failure without leaking details', function () {
    DB::shouldReceive('select')->once()->andThrow(new RuntimeException('secret host'));

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertExactJson(['data' => ['status' => 'degraded', 'checks' => ['database' => false]]]);
});

it('returns API errors as JSON with a code', function () {
    $this->get('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertJsonPath('code', 'not_found');
});
