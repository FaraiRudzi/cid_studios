@php
    $items = $getState() ?? [];
    $grouped = collect($items)
        ->filter(fn ($item) => $item->isRemoved() || $item->hasActiveFiles())
        ->groupBy(fn ($item) => $item->title ?? 'Untitled Media');
@endphp

<div class="case-media-grid">
    @forelse($grouped as $title => $mediaGroup)
        <div class="case-media-group">
            <div class="case-media-header">{{ $title }}</div>
            <div class="case-media-items">
                @foreach($mediaGroup as $media)
                    @if($media->isRemoved())
                        <div class="case-media-item" style="padding:.75rem;font-size:.8rem;opacity:.8;">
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

                        <div class="case-media-item">
                            @if($isVideo)
                                <video controls preload="metadata" src="{{ $url }}"></video>
                            @else
                                <a
                                    class="case-media-preview-link"
                                    href="{{ $url }}"
                                    target="_blank"
                                    rel="noopener"
                                    aria-label="Open full-size preview of {{ $title }}"
                                >
                                    <img src="{{ $url }}" alt="{{ $title }}" loading="lazy" />
                                </a>
                            @endif
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>
    @empty
        <div class="case-media-fallback">No media uploaded.</div>
    @endforelse
</div>
