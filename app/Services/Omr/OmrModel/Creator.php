<?php

namespace App\Services\Omr\OmrModel;

use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;
use App\Models\User;
use App\Services\Part\HeaderEdit;

class Creator
{
    public function __construct(
        protected ModelDetails $details,
        protected ModelFile $file,
        protected CompliantFileMaker $maker,
    ) {
    }

    /**
     * Adds the model to the set. Its file is stored with the Model status on every model file and the
     * given keywords and history on the main model.
     *
     * @param array{alt_model?: bool, alt_model_name?: ?string, missing_parts?: bool, missing_patterns?: bool, missing_stickers?: bool, notes?: ?string, keywords?: ?string, history?: list<array{date: mixed, author: string, comment: string}>} $data
     */
    public function create(string $contents, string $filename, Set $set, User $author, array $data = []): OmrModel
    {
        $model = OmrModel::create([
            'set_id' => $set->id,
            'approved' => true,
            ...$this->details->attributes($author, $data),
        ]);
        $this->file->store($model, $this->maker->repositoryFile(
            $contents,
            $filename,
            HeaderEdit::parseKeywordInput($data['keywords'] ?? null),
            $data['history'] ?? [],
        ));

        return $model;
    }
}
