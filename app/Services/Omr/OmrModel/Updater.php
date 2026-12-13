<?php

namespace App\Services\Omr\OmrModel;

use App\Enums\License;
use App\Jobs\UpdateOmrCsv;
use App\Models\Omr\OmrModel;

class Updater
{
    public function __construct(
        protected ModelDetails $details,
        protected ModelFile $file,
        protected CompliantFileMaker $maker,
    ) {
    }

    /**
     * Updates a model's details and, when new file contents are given, replaces its file. The author
     * is found or added as for a new model, from the new file's license or else the stored file's.
     * The new or stored file is made OMR compliant for the model's details, with the Model status on
     * every model file and the given keywords and history on the main model.
     *
     * @param array{author_name: string, author_username: string, author_email?: ?string, license?: ?string, alt_model?: bool, alt_model_name?: ?string, missing_parts?: bool, missing_patterns?: bool, missing_stickers?: bool, notes?: ?string, keywords?: ?string, history?: list<array{date: mixed, author: string, comment: string}>} $data
     */
    public function update(OmrModel $model, array $data, ?string $contents = null, ?string $filename = null): OmrModel
    {
        $fileLicense = is_null($contents)
            ? $this->maker->fileLicense($this->file->contents($model) ?? '', $model->filename())
            : $this->maker->fileLicense($contents, $filename ?? $model->filename());
        $author = $this->details->author($data, $fileLicense ?? License::tryFrom($data['license'] ?? ''));
        $model->update($this->details->attributes($author, $data, $model));

        if (is_null($contents)) {
            $this->file->update($model, $data);
        } else {
            $this->file->store($model, $this->file->compliant($model, $contents, $filename ?? $model->filename(), $data));
        }

        UpdateOmrCsv::dispatch();

        return $model;
    }
}
