@props(['categories', 'compact' => false])
@php($canViewRestricted = (bool) \Illuminate\Support\Facades\Auth::user()?->can(\App\Enums\Permission::DocumentViewRestricted))
@php($categoryClass = $compact ? 'font-bold text-base' : 'font-bold text-xl')
@php($statusClass = $compact ? 'font-bold text-sm pl-2' : 'font-bold text-lg pl-6')
@php($listClass = $compact ? 'pl-4 text-sm' : 'pl-8')

<div class="flex flex-col {{ $compact ? 'space-y-1' : 'space-y-2' }}">
    @forelse($categories as $category)
        @php($documents = $canViewRestricted ? $category->published_documents : $category->published_documents->where('restricted', false))
        @continue($documents->isEmpty())
        @php($hasDrafts = $documents->contains('draft', true))
        <h1 class="{{ $categoryClass }}">{{$category->title}}</h1>
        @if($hasDrafts)
            <h2 class="{{ $statusClass }}">Active</h2>
        @endif
        <x-document.toc.doc-list :class="$listClass" :$documents />
        <x-document.toc.doc-list :class="$listClass" :$documents restricted />
        @if($hasDrafts)
            <h2 class="{{ $statusClass }}">Drafts</h2>
            <x-document.toc.doc-list :class="$listClass" :$documents draft />
            <x-document.toc.doc-list :class="$listClass" :$documents draft restricted />
        @endif
    @empty
        <div>No published documents</div>
    @endforelse
</div>
