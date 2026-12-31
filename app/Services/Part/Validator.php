<?php

namespace App\Services\Part;

use App\Models\Part\Part;
use App\Services\Check\CheckMessage;
use App\Services\Check\PartChecker;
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
                $part->check_messages()->delete();
                $part->check_messages()->createMany(
                    $results->map(fn (CheckMessage $check) => $check->toArray())->all()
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
}
