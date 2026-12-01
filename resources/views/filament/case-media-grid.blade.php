@php
    $items = $getState() ?? [];
    $grouped = collect($items)
        ->filter(fn ($item) => $item->isRemoved() || $item->hasActiveFiles())
        ->groupBy(fn ($item) => $item->title ?? 'Untitled Media');
@endphp

<div class="grid gap-5">
    @forelse($grouped as $title => $mediaGroup)
        <div class="grid gap-3 rounded-2xl border border-slate-200/70 bg-slate-50/60 p-4 shadow-inner dark:border-slate-700 dark:bg-slate-900/30">
            <div class="text-xs font-bold uppercase tracking-widest text-slate-500 dark:text-slate-400">{{ $title }}</div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($mediaGroup as $media)
                    @if($media->isRemoved())
                        <div class="flex min-h-48 flex-col justify-center rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-sm text-slate-700 dark:border-amber-800 dark:bg-amber-950/30 dark:text-slate-200">
                            Removed {{ $media->removed_at?->format('d M Y H:i') }}
                            @if($media->removal_reason) &mdash; {{ $media->removal_reason }} @endif
                            <br>The file and record are retained for the audit trail.
                        </div>
                        @continue
                    @endif

                    @foreach($media->getFilePaths() as $index => $path)
                        @if($media->isFileRemoved($path))
                            @continue
                        @endif

                        @php
                            $url = \App\Services\EvidenceStorage::urlFor($media, $index);
                            $isVideo = str_contains((string) ($media->file_type ?? ''), 'video')
                                || preg_match('/\.(mp4|mov|avi|m4v|webm|mkv)$/i', (string) $path);
                        @endphp

                        <div class="min-h-48 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                            @if($isVideo)
                                <video class="block h-48 min-h-48 w-full bg-slate-950 object-cover" controls preload="metadata" src="{{ $url }}"></video>
                            @else
                                <a
                                    class="block focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-amber-400"
                                    href="{{ $url }}"
                                    target="_blank"
                                    rel="noopener"
                                    aria-label="Open full-size preview of {{ $title }}"
                                >
                                    <img class="block h-48 min-h-48 w-full bg-slate-950 object-cover" src="{{ $url }}" alt="{{ $title }}" loading="lazy" />
                                </a>
                            @endif
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>
    @empty
        <div class="flex min-h-48 items-center justify-center rounded-xl bg-slate-100 px-4 text-center text-xs font-medium uppercase tracking-wide text-slate-600 dark:bg-slate-800 dark:text-slate-300">
            No media uploaded.
        </div>
    @endforelse
</div>
