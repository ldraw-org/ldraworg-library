<?php

namespace App\Livewire;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Components\Html;
use App\Enums\Permission;
use App\Jobs\SyncForumAccounts;
use App\Models\Document\Document;
use App\Services\Markdown\MarkdownService;
use App\Settings\LibrarySettings;
use Filament\Forms\Components\Checkbox;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Lets a signed-in user whose account is linked to a forum account become an LDraw.org member.
 */
class JoinLdraw extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    #[Locked]
    public bool $meetsId = false;
    public ?array $data = [];

    public function mount()
    {
        if (!Auth::check()) {
            $this->redirect('/login');
            return;
        }

        if (Auth::user()->can(Permission::LdrawMemberAccess)) {
            $this->redirectIntended();
        }

        $this->meetsId = !is_null(Auth::user()->forum_user_id);
    }

    public function form(Schema $schema): Schema
    {
        $document = app(LibrarySettings::class)->joinDocument();

        return $schema
            ->components([
                Wizard::make([
                    ...$this->documentSteps($document),
                    Step::make('Acknowledge and Join')
                        ->schema([
                            Checkbox::make('age-check')
                                ->label("I affirm that I am at the age of majority for my country (typically 18 but local laws may vary)")
                                ->accepted(),
                            Checkbox::make('person-check')
                                ->label("I affirm that I am natural person (i.e. an individual human and not a proxy for a corporation or other entity")
                                ->accepted(),
                            Checkbox::make('bylaw-accept')
                                ->label("I affirm the goals of {$document?->title} and will abide by its requirements")
                                ->accepted()
                                ->hidden(is_null($document)),
                        ]),
                ])
                ->submitAction(new HtmlString(Blade::render("<x-filament::button type=\"submit\">\n<x-filament::loading-indicator wire:loading wire:target=\"joinOrg\" class=\"h-5 w-5\" />\nSubmit\n</x-filament::button>")))
            ])
            ->statePath('data');
    }

    /**
     * The step showing the document chosen in the library settings, if any.
     *
     * @return array<int, Step>
     */
    protected function documentSteps(?Document $document): array
    {
        if (is_null($document)) {
            return [];
        }

        $content = app(MarkdownService::class)->parse($document->content, false, $document->imageUrls())->content;

        return [
            Step::make('Read ' . $document->title)
                ->schema([
                    Html::make(new HtmlString(Blade::render('<x-document.body :$document :$content />', compact('document', 'content')))),
                ]),
        ];
    }

    public function joinOrg()
    {
        abort_unless($this->meetsId, 403);
        $this->form->getState();

        Auth::user()->assignRole('LDraw Member');
        // Adds them to the forum group mapped to the LDraw Member role, if any
        SyncForumAccounts::dispatch();

        Notification::make()
            ->title('Membership Successful')
            ->success()
            ->send();
        return $this->redirectIntended();
    }

    #[Layout('components.layout.base')]
    public function render()
    {
        return view('livewire.join-ldraw');
    }
}
