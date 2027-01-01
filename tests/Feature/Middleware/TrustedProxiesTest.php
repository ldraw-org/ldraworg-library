<?php

use Illuminate\Support\Facades\Route;

it('identifies visitors by their own address rather than the shared proxy address', function () {
    Route::get('/_test/visitor', fn () => [request()->ip(), request()->isSecure(), request()->getHost()]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->get('http://library.test/_test/visitor', [
            'X-Forwarded-For' => '203.0.113.7, 172.70.1.1',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'evil.example.com',
        ])
        ->assertExactJson(['203.0.113.7', true, 'library.test']);
});
