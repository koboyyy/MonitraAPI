<?php

test('the API health endpoint returns an up status', function () {
    $this->getJson('/healthz')
        ->assertOk()
        ->assertJsonPath('status', 'up');
});
