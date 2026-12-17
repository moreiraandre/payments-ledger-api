<?php

test('health endpoint reports database and redis status', function () {
    $response = $this->get('/health');

    $response->assertOk()->assertJson([
        'status' => 'ok',
        'checks' => ['database' => 'ok', 'redis' => 'ok'],
    ]);
});
