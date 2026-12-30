<div>
    <x-slot:title>LDraw.org Official Model Repository - {{$set->name}}</x-slot>
    <div class="flex flex-col space-y-2">
        <div class="rounded border-gray-200 text-xl font-bold bg-gray-200 p-2">{{$set->number}} - {{$set->name}}</div>
        <div class="grid grid-cols-12 gap-2">
            <div class="col-span-8">
                @if($set->models->isNotEmpty())
                    <div @class(['grid gap-2', 'sm:grid-cols-2' => $set->models->count() > 1])>
                        @foreach($set->models->sortBy('alt_model') as $model)
                            <button type="button" class="flex flex-col rounded border border-gray-200 overflow-hidden cursor-pointer hover:border-gray-400"
                                wire:click="openModal({{$model->id}})" wire:key="model-tile-{{$model->id}}">
                                <div class="font-bold bg-gray-200 p-2 text-left">
                                    {{$model->alt_model_name ?? 'Main Model'}}
                                </div>
                                <img class="object-scale-down w-full p-2" src="{{$model->getFirstMediaUrl('image')}}"
                                    alt="{{$set->number}} - {{$set->name}} - {{$model->alt_model_name ?? 'Main Model'}}"
                                    title="{{$set->number}} - {{$set->name}} - {{$model->alt_model_name ?? 'Main Model'}}">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="flex flex-col col-span-4 space-y-2">
                <div class="rounded border border-gray-200 text-lg font-bold bg-gray-200 p-2">Models</div>
                @forelse($set->models->sortBy('alt_model') as $model)
                    <div class="flex flex-col rounded border">
                        <div class="font-bold bg-gray-200 p-2">
                            {{$model->alt_model_name ?? 'Main Model'}}
                        </div>
                        <div class="p-2">
                            <span class="font-bold pr-2">Author:</span>{{$model->user->author_string}}
                        </div>
                        <div class="grid grid-cols-3 p-2">
                            <div>
                                <span class="font-bold">Missing Parts</span><br>
                                {{$model->missing_parts ? 'Yes' : 'No'}}
                            </div>
                            <div>
                                <span class="font-bold">Missing Patterns</span><br>
                                {{$model->missing_patterns ? 'Yes' : 'No'}}
                            </div>
                            <div>
                                <span class="font-bold">Missing Stickers</span><br>
                                {{$model->missing_stickers ? 'Yes' : 'No'}}
                            </div>
                        </div>
                        @if ($model->notes['notes'] != '')
                            <div class="p-2">
                                <span class="font-bold pr-2">Notes:</span><br>
                                {{$model->notes['notes']}}
                            </div>
                        @endif
                        <div class="p-2 flex flex-row space-x-2">
                            <x-filament-action :action="($this->viewModelAction)(['model' => $model->id])" />
                            <x-filament-action :action="($this->downloadModelAction)(['model' => $model->id])" />
                            <x-filament-action :action="($this->editModelAction)(['model' => $model->id])" />
                        </div>
                    </div>
                @empty
                    <div class="rounded border border-gray-200 text-lg font-bold bg-gray-200 p-2">No Models Yet</div>
                @endforelse
            </div>
        </div>
    </div>
    <x-filament-actions::modals />
    @if($set->models->isNotEmpty())
        <x-filament::modal id="3d-viewer" alignment="center" width="7xl" lazy>
            <x-slot name="heading">
                3D View
            </x-slot>
            <x-3d-viewer class="border border-gray-200 rounded-lg overflow-hidden w-full h-[calc(100dvh-12rem)] max-sm:h-[calc(100dvh-14rem)]" model-type="omr" />
        </x-filament::modal>
    @endif
    </div>
