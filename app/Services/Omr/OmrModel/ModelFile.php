<?php

namespace App\Services\Omr\OmrModel;

use App\Jobs\GenerateOmrModelImage;
use App\Models\Omr\OmrModel;
use App\Services\Part\HeaderEdit;
use Illuminate\Support\Facades\Storage;

class ModelFile
{
    public function __construct(
        protected CompliantFileMaker $maker,
    ) {
    }

    /**
     * Replaces the model's file and queues a new image. Media paths are per model, so the old file is
     * cleared first or removing it would delete a new file of the same name.
     */
    public function store(OmrModel $model, string $contents): void
    {
        $model->clearMediaCollection('file');
        $model->addMediaFromString($contents)
            ->usingFilename($model->filename())
            ->toMediaCollection('file');
        GenerateOmrModelImage::dispatch($model);
    }

    /**
     * The contents of the model's stored file.
     */
    public function contents(OmrModel $model): ?string
    {
        $file = $model->getFirstMedia('file');

        return is_null($file) ? null : Storage::disk($file->disk)->get($file->getPathRelativeToRoot());
    }

    /**
     * The contents made OMR compliant for the model's set, author and license, as the repository keeps
     * them: every model file has the Model status and the main model has the keywords and history of
     * the form data. Unofficial parts are included; embedded parts are left as they are.
     *
     * @param array{keywords?: ?string, history?: list<array{date: mixed, author: string, comment: string}>} $data
     */
    public function compliant(OmrModel $model, string $contents, string $filename, array $data): string
    {
        $model->load(['set', 'user']);
        $made = $this->maker->make($contents, $filename, [
            'set' => $model->set,
            'sub_model_name' => $model->alt_model ? $model->alt_model_name : null,
            'author' => $model->user->author_string,
            'license' => $model->license,
        ]);

        return $this->maker->repositoryFile(
            $made['contents'],
            $made['filename'],
            HeaderEdit::parseKeywordInput($data['keywords'] ?? null),
            $data['history'] ?? [],
        );
    }

    /**
     * Makes the model's stored file compliant again for its current details and the form data,
     * renaming it when the model's details change its filename.
     *
     * @param array{keywords?: ?string, history?: list<array{date: mixed, author: string, comment: string}>} $data
     */
    public function update(OmrModel $model, array $data): void
    {
        $contents = $this->contents($model);
        $updated = is_null($contents) ? null : $this->compliant($model, $contents, $model->getFirstMedia('file')->file_name, $data);

        if (is_null($updated) || $updated === $contents) {
            $this->syncFilename($model);
        } else {
            $this->store($model, $updated);
        }
    }

    /**
     * Renames the stored file when the model's details change its filename.
     */
    public function syncFilename(OmrModel $model): void
    {
        $file = $model->getFirstMedia('file');
        if ($file && $file->file_name !== $model->filename()) {
            $file->file_name = $model->filename();
            $file->save();
        }
    }
}
