<?php

it('answers ping', function () {
    $this->getJson('/api/v1/ping')
        ->assertOk()
        ->assertJson(['app' => 'satu-rt', 'message' => 'pong']);
});
