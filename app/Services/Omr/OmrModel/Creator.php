<?php

namespace App\Services\Omr\OmrModel;

use App\Enums\License;
use App\Jobs\UpdateOmrCsv;
use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;

class Creator
{
    public function __construct(
        protected ModelDetails $details,
        protected ModelFile $file,
        protected CompliantFileMaker $maker,
    ) {
    }

    /**
     * Adds the model to the set by the author of the form data, who is added as a library user when
     * they are not one, under the file's license or else the one chosen. The file is stored made
     * OMR compliant, with the Model status on every model file and the given keywords and history on
     * the main model.
     *
     * @param array{author_name: string, author_username: string, author_email?: ?string, license?: ?string, alt_model?: bool, alt_model_name?: ?string, missing_parts?: bool, missing_patterns?: bool, missing_stickers?: bool, notes?: ?string, keywords?: ?string, history?: list<array{date: mixed, author: string, comment: string}>} $data
     */
    public function create(string $contents, string $filename, Set $set, array $data): OmrModel
    {
        $author = $this->details->author($data, $this->maker->fileLicense($contents, $filename) ?? License::tryFrom($data['license'] ?? ''));
        $model = OmrModel::create([
            'set_id' => $set->id,
            'approved' => true,
            ...$this->details->attributes($author, $data),
        ]);
        $this->file->store($model, $this->file->compliant($model, $contents, $filename, $data));

        UpdateOmrCsv::dispatch();

        return $model;
    }
}
