<?php

namespace App\Mail;

use App\Collections\PartCollection;
use App\Enums\PartStatus;
use App\Enums\VoteType;
use App\Models\Part\Part;
use App\Models\User;
use App\Services\Check\Enums\CheckType;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WeeklyErrorsDigest extends Mailable
{
    use Queueable;
    use SerializesModels;

    public PartCollection $parts;
    public Carbon $date;

    public function __construct(
        protected User $user
    ) {
        $this->date = now();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Parts Tracker Weekly Hold Summary for ' . $this->date->format('Y-m-d'),
        );
    }

    public function content(): Content
    {
        $this->parts = $this->user->parts()
            ->where('part_status', PartStatus::ErrorsFound)
            ->with('media')
            ->withCount([
                'votes as hold_votes_count' => fn ($q) => $q->where('vote_type', VoteType::Hold),
                // A check can leave a message for every line of a part, so count the checks as the part page does
                'check_messages as errors_count' => fn ($q) => $q->where('check_type', CheckType::Error)
                    ->select(DB::raw('count(distinct `check`)')),
            ])
            ->orderBy('filename')
            ->get();

        return new Content(
            markdown: 'emails.weeklyerrorsdigest-markdown',
            with: ['holdReason' => $this->holdReason(...)],
        );
    }

    /** What gave the part its status, in the wording of the part page, e.g. "1 reviewer hold · 2 errors" */
    private function holdReason(Part $part): string
    {
        return collect([
            'reviewer hold' => $part->hold_votes_count,
            'admin hold' => (int) $part->manual_hold_flag,
            'error' => $part->errors_count,
        ])
            ->filter()
            ->map(fn (int $count, string $label): string => "{$count} " . Str::plural($label, $count))
            ->implode(' · ');
    }
}
