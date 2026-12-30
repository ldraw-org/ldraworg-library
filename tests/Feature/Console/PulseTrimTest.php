<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('trims old Pulse entries every day', function () {
    $entry = ['type' => 'cache_hit', 'key' => 'key', 'value' => null];
    DB::table('pulse_entries')->insert([
        ['timestamp' => now()->subDays(8)->getTimestamp()] + $entry,
        ['timestamp' => now()->subDay()->getTimestamp()] + $entry,
    ]);

    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'pulse-trim');
    $event->run(app());

    expect($event->expression)->toBe('0 0 * * *')
        ->and(DB::table('pulse_entries')->count())->toBe(1);
});
