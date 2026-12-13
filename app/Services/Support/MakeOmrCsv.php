<?php

namespace App\Services\Support;

use App\Models\Omr\OmrModel;
use Illuminate\Support\Facades\Storage;
use League\Csv\Writer;

class MakeOmrCsv
{
    private const HEADERS = ['set_number', 'set_name', 'model_name', 'model_url', 'missing_parts', 'missing_patterns', 'missing_stickers'];

    public function handle(): void
    {
        $stream = tmpfile();

        $csv = Writer::from($stream);
        $csv->setEscape('');
        $csv->insertOne(self::HEADERS);
        $csv->insertAll($this->rows());

        rewind($stream);
        Storage::writeStream('library/omr.csv', $stream);
        fclose($stream);
    }

    /**
     * One row per OMR model that has a model file.
     */
    private function rows(): \Generator
    {
        $models = OmrModel::without('media')
            ->with(['media' => fn ($query) => $query->where('collection_name', 'file')])
            ->whereHas('media', fn ($query) => $query->where('collection_name', 'file'))
            ->lazyById(500);

        foreach ($models as $model) {
            yield [
                $model->set->number,
                $model->set->name,
                $model->alt_model ? $model->alt_model_name : 'Main Model',
                $model->media->first()->getUrl(),
                $model->missing_parts ? 'true' : 'false',
                $model->missing_patterns ? 'true' : 'false',
                $model->missing_stickers ? 'true' : 'false',
            ];
        }
    }
}
