@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-foreground">Media</h1>
            <p class="text-sm text-muted-foreground">Stored files are private — previews and downloads are served only through authorised routes.</p>
        </div>
    </div>

    @if (session('success'))
        <div role="status" class="p-4 rounded-xl border border-success/30 bg-success/10 text-success text-sm font-medium">{{ session('success') }}</div>
    @endif

    {{-- Fidelity pass D4 (Drive pattern): ONE compact toolbar row —
        owner filter + upload disclosure — instead of a panel that
        ate 40% of the viewport. Drag-drop survives as a slim drop
        strip inside the disclosure. --}}
    <div class="flex flex-wrap items-center gap-2" x-data="{ uploadOpen: false }">
        <form method="GET" action="{{ route('media.index') }}" class="flex items-center gap-2">
            <x-ui.label for="owner-filter" class="sr-only">Owner</x-ui.label>
            <x-ui.input id="owner-filter" type="number" name="owner" :value="$ownerFilter" placeholder="Owner id — all owners" class="w-48" />
            <x-ui.button type="submit" variant="outline" size="sm">Filter</x-ui.button>
        </form>
        <div class="ms-auto">
            <x-ui.button type="button" size="sm" x-on:click="uploadOpen = !uploadOpen">
                <x-ui.icon name="upload-file" /> Upload
            </x-ui.button>
        </div>
        <form method="POST" action="{{ route('media.store') }}" enctype="multipart/form-data" class="w-full" x-show="uploadOpen" x-cloak>
            @csrf
            <div class="flex flex-wrap items-end gap-2 rounded-xl border border-dashed p-3">
                <div class="min-w-64 flex-1 space-y-1.5">
                    <x-ui.label for="media-file">Upload a file</x-ui.label>
                    <x-ui.file-upload id="media-file" name="file" />
                    @error('file')<p class="text-sm text-destructive">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <x-ui.label for="context-ref">Context reference</x-ui.label>
                    <x-ui.input id="context-ref" type="text" name="context_ref" placeholder="Optional" />
                </div>
                <x-ui.button type="submit" size="sm">Upload</x-ui.button>
            </div>
        </form>
    </div>

    @if ($records->isNotEmpty())
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
            @foreach ($records as $record)
                {{-- Fidelity pass D3: every card is a fixed-height flex
                    column — one-line ellipsis filename with tooltip,
                    meta clamped to two lines — so the grid rows align
                    regardless of filename length. --}}
                <x-ui.card class="flex h-full flex-col overflow-hidden">
                    <x-ui.media-thumb
                        :src="$record->isPreviewable() ? route('media.preview', $thumbIds[$record->id] ?? $record->id) : null"
                        :alt="$record->original_filename"
                        :ratio="$record->aspectRatio()"
                        :label="$record->extension"
                    />
                    <x-ui.card-content class="flex flex-1 flex-col gap-2 pt-4">
                        <div class="flex items-center gap-2">
                            <x-ui.checkbox data-bulk-item value="{{ $record->id }}" aria-label="Select {{ $record->original_filename }}" />
                            <a href="{{ route('media.show', $record->id) }}" title="{{ $record->original_filename }}" class="min-w-0 flex-1 truncate text-sm font-medium underline">{{ $record->original_filename }}</a>
                        </div>
                        <p class="line-clamp-2 min-h-8 text-xs text-muted-foreground">{{ $ownerLabels[$record->owner_id] ?? 'Unknown' }} · {{ $record->mime_type }} · {{ \Illuminate\Support\Number::fileSize($record->size_bytes) }}@if ($record->width) · {{ $record->width }}×{{ $record->height }}@endif</p>
                        <div class="mt-auto flex items-center gap-2 pt-1">
                            <x-ui.button href="{{ route('media.download', $record->id) }}" variant="outline" size="sm">Download</x-ui.button>
                            <x-ui.alert-dialog>
                                <x-ui.alert-dialog-trigger>
                                    <x-ui.button variant="ghost" size="sm" class="text-destructive">Delete</x-ui.button>
                                </x-ui.alert-dialog-trigger>
                                <x-ui.alert-dialog-content>
                                    <form method="POST" action="{{ route('media.destroy', $record->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.alert-dialog-header>
                                            <x-ui.alert-dialog-title>Delete this media?</x-ui.alert-dialog-title>
                                            <x-ui.alert-dialog-description>“{{ $record->original_filename }}” and its stored file will be permanently removed. This cannot be undone.</x-ui.alert-dialog-description>
                                        </x-ui.alert-dialog-header>
                                        <x-ui.alert-dialog-footer>
                                            <x-ui.alert-dialog-cancel>Cancel</x-ui.alert-dialog-cancel>
                                            <x-ui.button type="submit" variant="destructive">Delete</x-ui.button>
                                        </x-ui.alert-dialog-footer>
                                    </form>
                                </x-ui.alert-dialog-content>
                            </x-ui.alert-dialog>
                        </div>
                    </x-ui.card-content>
                </x-ui.card>
            @endforeach
        </div>
    @else
        <x-ui.empty class="border">
            <x-ui.empty-header>
                <x-ui.empty-title>No media yet</x-ui.empty-title>
                <x-ui.empty-description>Upload the first file using the Upload button above. Images get an automatic thumbnail; everything stays on a private disk.</x-ui.empty-description>
            </x-ui.empty-header>
        </x-ui.empty>
    @endif

    <form method="POST" action="{{ route('media.bulk-destroy') }}">
        @csrf
        <x-ui.bulk-action-bar>
            <x-ui.button type="submit" variant="destructive" size="sm">Delete selected</x-ui.button>
        </x-ui.bulk-action-bar>
    </form>

    <div>{{ $records->links() }}</div>
</div>
@endsection
