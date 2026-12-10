<div class="mx-auto w-full max-w-[720px] px-4 py-10">
    <div class="rounded-xl border border-border bg-card p-6 shadow-sm">
        <h2 class="text-lg font-bold text-foreground">Slice not found</h2>
        <p class="mt-2 text-sm text-muted-foreground">
            No installed slice named <strong class="text-foreground">{{ $requestedSlice }}</strong> exists.
            Nothing was loaded in its place — check the name and try again.
        </p>
        @if (! empty($suggestions))
            <p class="mt-4 text-sm font-semibold text-foreground">Did you mean:</p>
            <ul class="mt-2 space-y-1.5">
                @foreach ($suggestions as $suggestion)
                    <li>
                        <a class="text-sm text-primary hover:underline"
                           href="{{ route('laraslice.studio') }}?mode=design&amp;slice={{ urlencode($suggestion) }}">{{ $suggestion }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
