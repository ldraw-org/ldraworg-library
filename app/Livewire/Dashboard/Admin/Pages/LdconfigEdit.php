<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use App\Enums\Permission;
use App\Services\BackupFile;
use App\Services\LDConfig\AvatarImporter;
use App\Services\LDConfig\ColourImporter;
use App\Services\LDConfig\LDConfigChanges;
use App\Services\LDConfig\LDConfigChecker;
use App\Services\LDConfig\LDConfigFile;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

class LdconfigEdit extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public ?array $data = [];

    public bool $reviewing = false;

    public bool $acknowledgeWarnings = false;

    public function mount(): void
    {
        $this->authorize(Permission::LdconfigEdit);
        $this->form->fill(['ldconfig-text' => $this->stored()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('ldconfig-text')
                    ->label('LDConfig.ldr, last edited ' . (new Carbon(Storage::lastModified(LDConfigFile::PATH)))->format('Y-m-d'))
                    ->helperText(new HtmlString('LDCfgalt.ldr is generated from this file, with its edge colours worked out from each colour definition or taken from the <a class="underline" href="' . route('admin.alt-edge-overrides.index') . '">approved edge exceptions</a>.'))
                    ->rows(20)
                    ->extraAttributes(['class' => 'font-mono'])
                    ->required()
                    ->showAllValidationMessages()
                    ->rules([
                        fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) {
                            foreach (app(LDConfigChecker::class)->errors($value) as $error) {
                                $fail($error);
                            }
                        }
                    ]),
            ])
            ->statePath('data');
    }

    protected function stored(): string
    {
        return Storage::get(LDConfigFile::PATH) ?? '';
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function changes(): array
    {
        return app(LDConfigChanges::class)->describe($this->stored(), $this->data['ldconfig-text'] ?? '');
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function warnings(): array
    {
        return app(LDConfigChecker::class)->warnings($this->data['ldconfig-text'] ?? '', $this->stored());
    }

    public function review(): void
    {
        $this->authorize(Permission::LdconfigEdit);
        $data = $this->form->getState();
        if ($data['ldconfig-text'] === $this->stored()) {
            Notification::make()->title('Nothing has changed')->info()->send();

            return;
        }
        $this->acknowledgeWarnings = false;
        $this->reviewing = true;
    }

    public function edit(): void
    {
        $this->reviewing = false;
    }

    public function updateFiles(): void
    {
        $this->authorize(Permission::LdconfigEdit);
        $data = $this->form->getState();
        if ($this->warnings() !== [] && ! $this->acknowledgeWarnings) {
            throw ValidationException::withMessages(['acknowledgeWarnings' => 'Confirm that the warnings have been checked before saving.']);
        }

        $old = $this->stored();
        if ($data['ldconfig-text'] !== $old) {
            app(BackupFile::class)->handle('LDConfig.ldr', $old);
            Storage::put(LDConfigFile::PATH, $data['ldconfig-text']);
            app(ColourImporter::class)->import();
            app(AvatarImporter::class)->import();
            app(LDConfigFile::class)->writeLdcfgalt();
        }
        $this->reviewing = false;
        Notification::make()->title('LDConfig.ldr saved')->success()->send();
    }

    #[Layout('components.layout.tracker')]
    public function render()
    {
        return view('livewire.dashboard.admin.pages.ldconfig-edit');
    }
}
