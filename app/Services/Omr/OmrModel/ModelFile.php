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
     * Replaces the model's file and, unless told not to, queues a new image. Media paths are per model,
     * so the old file is cleared first or removing it would delete a new file of the same name.
     */
    public function store(OmrModel $model, string $contents, bool $newImage = true): void
    {
        $model->clearMediaCollection('file');
        $model->addMediaFromString($contents)
            ->usingFilename($model->filename())
            ->toMediaCollection('file');
        if ($newImage) {
            GenerateOmrModelImage::dispatch($model);
        }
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
     * The contents as the repository keeps them: every model file has the Model status and the main
     * model has the keywords and history of the form data.
     *
     * @param array{keywords?: ?string, history?: list<array{date: mixed, author: string, comment: string}>} $data
     */
    public function withHeader(string $contents, string $filename, array $data): string
    {
        return $this->maker->repositoryFile(
            $contents,
            $filename,
            HeaderEdit::parseKeywordInput($data['keywords'] ?? null),
            $data['history'] ?? [],
        );
    }

    /**
     * Writes the keywords and history of the form data into the model's stored file, renaming it when
     * the model's details change its filename. The image is kept, as the header does not change it.
     *
     * @param array{keywords?: ?string, history?: list<array{date: mixed, author: string, comment: string}>} $data
     */
    public function updateHeader(OmrModel $model, array $data): void
    {
        $contents = $this->contents($model);
        $updated = is_null($contents) ? null : $this->withHeader($contents, $model->getFirstMedia('file')->file_name, $data);

        if (is_null($updated) || $updated === $contents) {
            $this->syncFilename($model);
        } else {
            $this->store($model, $updated, newImage: false);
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
