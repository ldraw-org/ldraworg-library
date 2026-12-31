<?php

use App\Jobs\SendDailyDigests;
use App\Jobs\SendWeeklyErrorsDigests;
use App\Jobs\RefreshForumActivity;
use App\Jobs\SyncRebrickableData;
use App\Jobs\UpdateTrackerHistory;
use Illuminate\Support\Facades\Schedule;
use Laravel\Pulse\Contracts\Storage as PulseStorage;

Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('queue:prune-batches')->daily();
Schedule::job(new UpdateTrackerHistory())->daily();
Schedule::job(new SendDailyDigests())->daily()->environments(['production']);
Schedule::job(new SendWeeklyErrorsDigests())->weekly()->environments(['production']);
Schedule::job(new SyncRebrickableData())->weeklyOn(1, '23:30')->environments(['production']);
Schedule::command('lib:daily-maintenance')->dailyAt('23:30');
Schedule::job(new RefreshForumActivity())->hourly();
// Pulse itself only trims on 1 in 1000 ingests, so a quiet server keeps old entries
Schedule::call(fn () => app(PulseStorage::class)->trim())->name('pulse-trim')->daily();
