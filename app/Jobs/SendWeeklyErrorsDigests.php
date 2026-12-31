<?php

namespace App\Jobs;

use App\Enums\PartStatus;
use App\Mail\WeeklyErrorsDigest;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendWeeklyErrorsDigests implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        User::whereRelation('parts', 'part_status', PartStatus::ErrorsFound)
            ->where('is_legacy', false)
            ->where('is_synthetic', false)
            ->where('is_ptadmin', false)
            ->where('mail_daily_digest', true)
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    Mail::to($user)->queue(new WeeklyErrorsDigest($user));
                }
            });
    }
}
