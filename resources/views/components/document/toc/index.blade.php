@props(['categories'])
@php($canViewRestricted = (bool) \Illuminate\Support\Facades\Auth::user()?->can(\App\Enums\Permission::DocumentViewRestricted))

<div class="flex flex-col space-y-2">
    @forelse($categories as $category)
        @php($documents = $canViewRestricted ? $category->published_documents : $category->published_documents->where('restricted', false))
        @continue($documents->isEmpty())
        @php($hasDrafts = $documents->contains('draft', true))
        <h1 class="font-bold text-xl">{{$category->title}}</h1>
        @if($hasDrafts)
            <h2 class="font-bold text-lg pl-6">Active</h2>
        @endif
        <x-document.toc.doc-list class="pl-8" :$documents />
        <x-document.toc.doc-list class="pl-8" :$documents restricted />
        @if($hasDrafts)
            <h2 class="font-bold text-lg pl-6">Drafts</h2>
            <x-document.toc.doc-list class="pl-8" :$documents draft />
            <x-document.toc.doc-list class="pl-8" :$documents draft restricted />
        @endif
    @empty
        <div>No published documents</div>
    @endforelse
</div>
