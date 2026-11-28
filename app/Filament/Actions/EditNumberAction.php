<?php

namespace App\Filament\Actions;

use App\Events\PartSubmitted;
use App\Jobs\UpdateZip;
use App\Services\Part\PartMover;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use App\Enums\PartType;
use App\Events\PartRenamed;
use App\Models\Part\Part;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Auth;

class EditNumberAction extends EditAction
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Renumber/Move')
            ->modalHeading('Move/Renumber Part')
            ->successNotificationTitle('Renumber/Move Successful')
            ->failureNotificationTitle('No rename specified')
            ->visible(fn (?Part $record) => Auth::user()?->can('move', $record))
            ->schema(fn (?Part $record) => $this->getRenumberFormSchema($record))
            ->using(fn (array $data, PartMover $mover) => $this->handleMove($data, $mover));
    }

    protected function getRenumberFormSchema(Part $part): array
    {
        return [
            TextInput::make('folder')
                ->label('Current Location')
                ->placeholder($part->type->folder())
                ->disabled()
                ->dehydrated(false)
                ->visible($part->isUnofficial()),
            TextInput::make('name')
                ->label('Current Name')
                ->placeholder(basename($part->filename))
                ->disabled()
                ->dehydrated(false),
            Select::make('newfolder')
                ->label('New Folder:')
                ->required()
                ->placeholder(false)
                ->live()
                ->options($this->folderOptions($part))
                ->formatStateUsing(fn (): string => $part->type->folder())
                ->visible($part->isUnofficial()),
            TextInput::make('newname')
                ->label($part->isUnofficial() ? 'New Name' : 'Move to')
                ->helperText($part->isUnofficial() ? 'Exclude the folder from the name' : '')
                ->rules([
                    fn (Get $get, PartMover $mover): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $part, $mover) {
                        $type = $this->typeForFolder($part, $get('newfolder'));
                        $targetFilename = $this->targetFilename($mover, $part, $type, $value);

                        if ($targetFilename === $part->filename) {
                            $fail('No change detected.');
                            return;
                        }

                        $error = $mover->moveError($part, $targetFilename);
                        if ($error !== null) {
                            $fail($error);
                        }
                    }
                ]),
            ];
    }

    /**
     * The folders a part can move to, which are those holding files of its format.
     *
     * @return array<string, string>
     */
    protected function folderOptions(Part $part): array
    {
        $folders = array_map(
            fn (PartType $type): string => $type->folder(),
            $part->type->isDatFormat() ? PartType::datFormat() : PartType::imageFormat()
        );

        return array_combine($folders, $folders);
    }

    /**
     * The part keeps its type in its own folder, so a Shortcut stays a Shortcut; other folders give their type.
     */
    protected function typeForFolder(Part $part, ?string $folder): PartType
    {
        if (blank($folder) || $folder === $part->type->folder()) {
            return $part->type;
        }

        return PartType::fromFolder($folder) ?? $part->type;
    }

    /**
     * The full filename the part moves to; a blank new name keeps the current name.
     */
    protected function targetFilename(PartMover $mover, Part $part, PartType $type, mixed $newName): string
    {
        $name = pathinfo(basename((string) $newName), PATHINFO_FILENAME);

        return $mover->targetFilename($type, blank($name) ? $part->filename : $name);
    }

    protected function handleMove(array $data, PartMover $mover): void
    {
        /** @var Part $part */
        $part = $this->getRecord();
        $type = $this->typeForFolder($part, $data['newfolder'] ?? null);
        $targetFilename = $this->targetFilename($mover, $part, $type, $data['newname'] ?? null);

        if ($part->isUnofficial()) {
            $oldname = $part->filename;
            $mover->moveUnofficialPart($part, $type, $targetFilename);
            PartRenamed::dispatch($part, Auth::user(), $oldname, $part->filename);
            UpdateZip::dispatch($part, $oldname);
        } else {
            $mover->moveOfficialPart($part, $targetFilename, Auth::user())
                ->each(function (Part $newPart): void {
                    PartSubmitted::dispatch($newPart, Auth::user());
                    UpdateZip::dispatch($newPart);
                });
        }
    }
}
