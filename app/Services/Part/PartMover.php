<?php

namespace App\Services\Part;

use App\Collections\PartCollection;
use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Jobs\FinalizeParts;
use App\Jobs\UpdateZip;
use App\Models\Part\Part;
use App\Models\User;
use App\Services\Check\Enums\PartError;
use App\Services\Check\PartChecks\LibraryApprovedName;
use App\Services\Parser\ParsedPartCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PartMover
{
    public function __construct(
        protected Finalizer      $finalizer,
        protected Writer         $writer,
        protected GenerateHeader $generateHeader,
        protected SyncUnknownPartNumber $syncUnknownPartNumber,
    ) {
    }

    /**
     * The full, lowercased filename a part would be moved to, e.g. "parts/3002.dat" for "3002" or "3002.DAT".
     */
    public function targetFilename(PartType $type, string $newName): string
    {
        return $type->folder() . '/' . Str::lower(pathinfo(basename($newName), PATHINFO_FILENAME)) . $type->extension();
    }

    /**
     * Why the part cannot be moved to the target filename, or null when it can.
     */
    public function moveError(Part $part, string $targetFilename): ?string
    {
        // Submit's name rule, without the folder separator a Name: line may contain
        $name = basename($targetFilename);
        if (str_contains($name, '\\') || !preg_match(LibraryApprovedName::PATTERN, $name)) {
            return PartError::PartNameInvalid->description();
        }

        if ($part->isUnofficial()) {
            if ($this->unofficialPartExists($targetFilename)) {
                return "An unofficial part named {$targetFilename} already exists";
            }

            $movesIntoPartsFolder = !$part->type->inPartsFolder()
                && (PartType::fromFolder(dirname($targetFilename))?->inPartsFolder() ?? false);
            if ($movesIntoPartsFolder && $this->headerCategory($part) === null) {
                return "Parts in the parts folder need a category, but none was found in the header of {$part->filename}";
            }

            return null;
        }

        if ($this->unofficialPartExists($part->filename)) {
            return "An unofficial part named {$part->filename} already exists";
        }

        if (Part::official()->where('filename', $targetFilename)->exists()) {
            return "An official part named {$targetFilename} already exists";
        }

        return null;
    }

    /**
     * Moves an official part by replacing it with a "~Moved to" part that references the new name.
     * The part at the new name is an existing unofficial part, or else a new copy of the official part.
     *
     * @return PartCollection the new unofficial parts: the copy (if one was made), then the moved to part
     */
    public function moveOfficialPart(Part $part, string $newName, User $actor): PartCollection
    {
        if ($part->isUnofficial()) {
            throw new \Exception("Part {$part->id} is Unofficial");
        }

        if (!$part->type->inPartsFolder()) {
            throw new \Exception("Parts not in parts folder do not get moved but obsoleted");
        }

        $newPartName = $this->targetFilename($part->type, $newName);

        $error = $this->moveError($part, $newPartName);
        if ($error !== null) {
            throw new \Exception($error);
        }

        // Make the copy and its moved to part together, or neither: a copy alone would orphan the new name
        $newParts = DB::transaction(function () use ($part, $newPartName, $actor): PartCollection {
            $newParts = new PartCollection();
            $upart = Part::unofficial()->firstWhere('filename', $newPartName);
            if ($upart === null) {
                $upart = $this->copyOfficialToUnofficialPart($part, $newPartName);
                $upart->history()->create([
                    'user_id' => $actor->id,
                    'comment' => 'Moved from ' . $part->meta_name,
                ]);
                $newParts->push($upart);
            }
            $newParts->push($this->addMovedTo($part, $upart, $actor));

            return $newParts;
        });

        $this->finalize($newParts);

        return $newParts;
    }

    public function moveUnofficialPart(Part $part, ?PartType $newType = null, string $newName = ''): Part
    {
        if ($newType === null && $newName === '') {
            throw new \Exception("No part move defined");
        }

        if ($part->isOfficial()) {
            throw new \Exception("Part {$part->id} is Official");
        }

        $newPartType = $newType ?? $part->type;

        if ($part->type->isImageFormat() && $newPartType->isDatFormat() ||
            $part->type->isDatFormat() && $newPartType->isImageFormat()) {
            throw new \Exception("Parts cannot be moved to a different format folder");
        }

        $oldMetaName = $part->meta_name;

        $newPartName = $this->targetFilename($newPartType, $newName === '' ? $part->filename : $newName);

        $error = $this->moveError($part, $newPartName);
        if ($error !== null) {
            throw new \Exception($error);
        }

        if ($part->isTexmap()) {
            $part->description = "{$newPartType->description()} {$newPartName}";
        }

        if (!$part->type->inPartsFolder() && $newPartType->inPartsFolder()) {
            $part->category = $this->headerCategory($part);
        } elseif (!$newPartType->inPartsFolder()) {
            $part->category = null;
        }

        if ($part->type->folder() !== $newPartType->folder()) {
            $part->type = $newPartType;
        }

        // Rename, relink and rewrite the parents together, or none of them: parents must match the part's name
        $changedParents = DB::transaction(function () use ($part, $newPartName, $oldMetaName): PartCollection {
            $part->filename = $newPartName;
            $this->syncUnknownPartNumber->handle($part);
            $part->save();
            // A renamed part no longer fixes the official part of its old name
            $part->official_part?->unofficial_part()->dissociate()->save();
            $official = Part::official()->firstWhere('filename', $newPartName);
            if ($official !== null) {
                $official->unofficial_part()->associate($part);
                $official->save();
            }

            return $this->updatePartReferences($part, $oldMetaName);
        });

        $this->finalize(new PartCollection([$part]));
        $changedParents->each(fn (Part $parent) => UpdateZip::dispatch($parent));

        return $part;
    }

    /**
     * Rebuilds the parts' derived data. It can be rebuilt later, so a failure is reported and retried rather than failing the move.
     */
    protected function finalize(PartCollection $parts): void
    {
        try {
            $this->finalizer->handle($parts);
        } catch (Throwable $e) {
            report($e);
            FinalizeParts::dispatch($parts);
        }
    }

    protected function headerCategory(Part $part): ?PartCategory
    {
        return (new ParsedPartCollection($part->header))->category();
    }

    protected function unofficialPartExists(string $filename): bool
    {
        return Part::unofficial()->where('filename', $filename)->exists();
    }

    /**
     * Points the unofficial parents of a renamed part at its new name.
     *
     * @return PartCollection the parents that were changed
     */
    protected function updatePartReferences(Part $part, string $oldMetaName): PartCollection
    {
        $newMetaName = $part->meta_name;
        $oldBase = pathinfo($oldMetaName, PATHINFO_FILENAME);
        $quotedOldBase = preg_quote($oldBase, '/');
        $newBase = pathinfo($newMetaName, PATHINFO_FILENAME);
        $quotedOldMetaName = preg_quote($oldMetaName, '/');
        $changed = new PartCollection();
        $part->parents()
            ->unofficial()
            ->with('body')
            ->each(function (Part $p) use ($newMetaName, $newBase, $quotedOldMetaName, $quotedOldBase, $changed) {
                $oldHeader = $p->header;
                $oldBody = $p->body->body;
                if ($p->category === PartCategory::Moved) {
                    $newDescription = preg_replace_callback(
                        "/(?<=~Moved to\s){$quotedOldBase}\b/",
                        fn (): string => $newBase,
                        $p->description
                    );
                    if ($newDescription !== null && $newDescription !== $p->description) {
                        $p->description = $newDescription;
                        $this->generateHeader->updatePartHeader($p);
                        $p->save();
                    }
                }
                // A callback inserts the name literally: as a replacement string, "s\973.dat" would read \97 as a backreference
                $newBody = preg_replace_callback(
                    "/(?<=\s){$quotedOldMetaName}(?=\s|$)/m",
                    fn (): string => $newMetaName,
                    $p->body->body
                );
                if ($newBody !== null && $newBody !== $p->body->body) {
                    $p->body->body = $newBody;
                    $p->body->save();
                }
                if ($p->header !== $oldHeader || $p->body->body !== $oldBody) {
                    $changed->push($p);
                }
            });

        return $changed;
    }

    protected function copyOfficialToUnofficialPart(Part $part, ?string $newName = null): Part
    {
        $attributes = [
                'user_id' => $part->user_id,
                'filename' => $part->filename,
                'description' => $part->description,
                'cmdline' => $part->cmdline,
                'bfc' => $part->bfc,
                'type' => $part->type,
                'type_qualifier' => $part->type_qualifier,
                'license' => $part->license,
                'preview' => $part->preview,
                'category' => $part->category,
                'help' => $part->help,
            ];
        if ($newName !== null && $newName !== $part->filename) {
            $attributes['filename'] = $newName;
        }
        $body = $part->body->body;
        $keywords = $part->keywords->pluck('keyword')->values()->all();
        $history = $part->history->all();
        return $this->writer->createOrUpdate($attributes, $body, $keywords, $history);
    }

    protected function addMovedTo(Part $oldPart, Part $newPart, User $user): Part
    {
        $values = [
            'description' => "~Moved to " . pathinfo($newPart->filename, PATHINFO_FILENAME),
            'filename' => $oldPart->filename,
            'user_id' => $user->id,
            'type' => $oldPart->type,
            'type_qualifier' => $oldPart->type_qualifier,
            'license' => $user->license,
            'bfc' => $newPart->bfc,
            'category' => PartCategory::Moved,
            'preview' => $oldPart->preview,
        ];
        $bodyText = "1 16 0 0 0 1 0 0 0 1 0 0 0 1 {$newPart->meta_name}\n";
        return $this->writer->createOrUpdate($values, $bodyText);
    }
}
