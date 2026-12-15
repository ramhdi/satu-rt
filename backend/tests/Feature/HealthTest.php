<?php

use Illuminate\Support\Facades\Http;

it('reports ok when database and ocr are up', function () {
    Http::fake(['*/health' => Http::response(['status' => 'ok'])]);

    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'up', 'ocr' => 'up']]);
});

it('reports degraded with 503 when ocr is down', function () {
    Http::fake(['*/health' => Http::response('boom', 500)]);

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertJson(['status' => 'degraded', 'checks' => ['database' => 'up', 'ocr' => 'down']]);
});
