<?php

namespace App\Jobs;

use App\Services\Part\ImageGenerator;
use App\Services\Part\SyncSubparts;
use App\Services\Part\Validator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Part\Part;

#[DeleteWhenMissingModels]
#[Timeout(1800)]
#[Queue('library')]
class UpdateParentParts implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        protected Part $part
    ) {
    }

    public function handle(SyncSubparts $subpartSync, ImageGenerator $imageGenerator, Validator $validator): void
    {
        if (!is_null($this->part->official_part)) {
            $this->part->official_part->parents()->official()->each(
                fn (Part $p) => $subpartSync->loadSubparts($p)
            );
        }
        Part::unofficial()
            ->waitingOn($this->part->filename)
            ->each(function (Part $p) use ($subpartSync, $imageGenerator) {
                $subpartSync->loadSubparts($p);
                $imageGenerator->regenerateImage($p);
            });
        $this->part->ancestors()->each(
            function (Part $p) use ($validator, $imageGenerator) {
                $imageGenerator->regenerateImage($p);
                $validator->checkPart($p);
            }
        );
        // Only the unofficial ones are compared to unofficial geometry
        Part::unofficial()
            ->patternsOfPartsUsing(array_filter([$this->part->id, $this->part->official_part?->id]))
            ->chunkById(200, fn (Collection $patterns) => CheckPart::dispatch($patterns));
    }
}
