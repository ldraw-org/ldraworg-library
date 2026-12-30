<div>
    <x-slot:title>LDraw.org Official Model Repository - {{$set->name}}</x-slot>
    <div class="flex flex-col space-y-2">
        <div class="rounded border-gray-200 text-xl font-bold bg-gray-200 p-2">{{$set->number}} - {{$set->name}}</div>
        {{-- A card for each model. One model alone has its picture and details side by side where there is room --}}
        <div @class(['grid gap-2', 'md:grid-cols-2 xl:grid-cols-3' => $set->models->count() > 1])>
            @forelse($set->models->sortBy('alt_model') as $model)
                <div class="flex flex-col rounded border border-gray-300 overflow-hidden" wire:key="model-card-{{$model->id}}">
                    <div class="font-bold bg-gray-200 p-2">
                        {{$model->alt_model_name ?? 'Main Model'}}
                    </div>
                    <div @class(['flex flex-col grow', 'lg:flex-row' => $set->models->count() === 1])>
                        <button type="button" class="flex grow items-center justify-center p-2 cursor-pointer hover:bg-gray-50"
                            wire:click="openModal({{$model->id}})">
                            <img class="object-scale-down w-full" src="{{$model->getFirstMediaUrl('image')}}"
                                alt="{{$set->number}} - {{$set->name}} - {{$model->alt_model_name ?? 'Main Model'}}"
                                title="{{$set->number}} - {{$set->name}} - {{$model->alt_model_name ?? 'Main Model'}}">
                        </button>
                        <div @class(['border-t border-gray-300', 'lg:w-1/3 lg:shrink-0 lg:border-t-0 lg:border-l' => $set->models->count() === 1])>
                            <div class="p-2">
                                <span class="font-bold pr-2">Author:</span>{{$model->user->author_string}}
                            </div>
                            <div class="grid grid-cols-3 items-end gap-2 p-2">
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
                            <div class="p-2 flex flex-row flex-wrap gap-2">
                                <x-filament-action :action="($this->viewModelAction)(['model' => $model->id])" />
                                <x-filament-action :action="($this->downloadModelAction)(['model' => $model->id])" />
                                <x-filament-action :action="($this->editModelAction)(['model' => $model->id])" />
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="rounded border border-gray-200 text-lg font-bold bg-gray-200 p-2">No Models Yet</div>
            @endforelse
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
