<?php

namespace App\Services\Part;

use App\Models\CheckMessage as StoredCheckMessage;
use App\Models\Part\Part;
use App\Services\Check\CheckMessage;
use App\Services\Check\PartChecker;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Validator
{
    public function __construct(
        protected PartChecker $partChecker,
        protected StatusUpdater $statusUpdater,
    ) {
    }

    public function checkPart(Part $part, ?string $filename = null): void
    {
        if ($part->isText()) {
            $results = $this->partChecker->run($part);

            DB::transaction(function () use ($part, $results): void {
                $dismissed = $part->check_messages()->dismissed()->get();
                $part->check_messages()->delete();
                $part->check_messages()->createMany(
                    $results->map(fn (CheckMessage $check): array => [
                        ...$check->toArray(),
                        'admin_override' => $this->isDismissed($check, $dismissed),
                    ])->all()
                );
            });

            // Drop any previously loaded messages so later reads see the ones just stored
            $part->unsetRelation('check_messages');
        }
        $part->can_release = $part->isOfficial() || $part->check_messages->doesntHaveHoldableIssues();
        // Errors are part of the status, and ready for admin depends on the status
        $this->statusUpdater->handle(collect([$part]));
        $part->updateReadyForAdmin();
        $part->save();
    }

    /**
     * A warning stays dismissed while its details stay the same, so a different geometry mismatch shows again.
     *
     * @param Collection<int, StoredCheckMessage> $dismissed
     */
    protected function isDismissed(CheckMessage $check, Collection $dismissed): bool
    {
        return $check->check->isDismissable() && $dismissed->contains(
            fn (StoredCheckMessage $message): bool => $message->check === $check->check
                && $message->type === $check->type
                && $message->value === $check->value
        );
    }
}
