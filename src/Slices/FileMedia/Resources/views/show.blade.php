@extends('layouts.app')

@section('content')
<div class="w-full max-w-3xl mx-auto space-y-6">
    <h1 class="text-2xl font-bold tracking-tight text-foreground break-all">{{ $record->original_filename }}</h1>

    <x-ui.card>
        @if ($record->isPreviewable())
            <x-ui.media-thumb
                :src="route('media.preview', $record->id)"
                :alt="$record->original_filename"
                :ratio="$record->aspectRatio()"
                class="rounded-b-none"
            />
        @endif
        <x-ui.card-content class="space-y-2 pt-6 text-sm">
            <div>Owner: {{ $ownerLabel }}</div>
            <div>Context: {{ $record->context_ref ?? '—' }}</div>
            <div>Type: {{ $record->mime_type }} ({{ $record->extension }})</div>
            <div>Size: {{ \Illuminate\Support\Number::fileSize($record->size_bytes) }}</div>
            @if ($record->width)<div>Dimensions: {{ $record->width }}×{{ $record->height }} px</div>@endif
            <div>SHA-256: <span class="font-mono text-xs">{{ $record->checksum }}</span></div>
            <div>Disk: {{ $record->disk }} (non-public)</div>
            @if ($record->parent_id)<div>Variant of record #{{ $record->parent_id }} ({{ $record->kind }})</div>@endif
            <div>Uploaded by {{ $uploaderLabel }}</div>
        </x-ui.card-content>
    </x-ui.card>

    @if ($record->variants->isNotEmpty())
        <x-ui.card>
            <x-ui.card-header>
                <x-ui.card-title>Variants</x-ui.card-title>
                <x-ui.card-description>System-generated derivatives — they never consume the owner's quota.</x-ui.card-description>
            </x-ui.card-header>
            <x-ui.card-content class="grid grid-cols-2 gap-4 md:grid-cols-3">
                @foreach ($record->variants as $variant)
                    <div class="space-y-1">
                        <x-ui.media-thumb
                            :src="$variant->isPreviewable() ? route('media.preview', $variant->id) : null"
                            :alt="$variant->original_filename"
                            :ratio="$variant->aspectRatio()"
                            :label="$variant->extension"
                        />
                        <p class="text-xs text-muted-foreground">{{ $variant->kind }} · {{ $variant->width }}×{{ $variant->height }} · {{ \Illuminate\Support\Number::fileSize($variant->size_bytes) }}</p>
                    </div>
                @endforeach
            </x-ui.card-content>
        </x-ui.card>
    @endif

    <div class="flex gap-3">
        <x-ui.button href="{{ route('media.download', $record->id) }}">Download</x-ui.button>
        <x-ui.alert-dialog>
            <x-ui.alert-dialog-trigger>
                <x-ui.button variant="outline" class="text-destructive">Delete</x-ui.button>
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
        <x-ui.button href="{{ route('media.index') }}" variant="outline">Back to media list</x-ui.button>
    </div>
</div>
@endsection
