<?php

namespace App\Livewire;

use Filament\Schemas\Schema;
use App\Filament\Forms\Components\SetSelect;
use App\Services\Support\SetPbg;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * @property \Filament\Schemas\Schema $form
 */
class PbgGenerator extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public ?array $data = [];
    public ?string $pbg = null;

    public bool $hasMessages = false;
    public bool $hasErrors = false;
    public array $errors = [];
    public bool $hasUnpatterned = false;
    public array $unpatterned = [];
    public bool $hasMissing = false;
    public array $missing = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('set-number')
                    ->required()
                    ->string(),
                Toggle::make('include-extra-parts')
                    ->helperText('Count the spare parts packed with the set')
                    ->default(true),
            ])
            ->statePath('data');
    }

    public function makePbg(): void
    {
        $data = $this->form->getState();
        $set = SetSelect::withSetVersion($data['set-number']);
        $set_pbg = app(SetPbg::class);
        // Guests only get sets from the Rebrickable downloads, so they can't use up the API's rate limit
        $this->pbg = $set_pbg->pbg($set, true, $data['include-extra-parts'], useApi: Auth::check()) ?: null;
        $this->hasMessages = $set_pbg->messages->isNotEmpty();
        $this->hasErrors = $set_pbg->messages->has('errors');
        $this->errors = $set_pbg->messages->get('errors');
        $this->hasUnpatterned = $set_pbg->messages->has('unpatterned');
        $this->unpatterned = $set_pbg->messages->get('unpatterned');
        $this->hasMissing = $set_pbg->messages->has('missing');
        $this->missing = $set_pbg->messages->get('missing');
    }

    public function pbgDownload()
    {
        return response()->streamDownload(
            function () {
                echo $this->pbg;
            },
            basename($this->data['set-number'] . '.pbg'),
            [
            'Content-Type' => 'text/plain',
        ]
        );
    }

    #[Layout('components.layout.base')]
    public function render(): View
    {
        return view('livewire.pbg-generator');
    }
}
