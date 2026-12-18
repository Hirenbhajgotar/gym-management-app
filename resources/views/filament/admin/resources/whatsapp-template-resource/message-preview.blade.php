@php
    $body = is_string($resolvedBody ?? null) ? $resolvedBody : '';
    $hasBody = trim($body) !== '';
    $previewHeading = is_string($heading ?? null) ? $heading : 'Message preview';
    $previewStatus = is_string($statusLabel ?? null) ? $statusLabel : 'Draft';
@endphp

<div class="wa-tpl-preview">
    <div class="wa-tpl-preview-label">
        <x-filament::icon icon="heroicon-o-device-phone-mobile" aria-hidden="true" />
        <span>{{ $previewHeading }}</span>
    </div>

    <div class="wa-tpl-preview-surface">
        <div class="wa-tpl-preview-wallpaper" style="background-image: url('{{ asset('images/whatsapp-bg.png') }}');"></div>

        <div class="wa-tpl-preview-chatbar">
            <span class="wa-tpl-preview-avatar" aria-hidden="true">
                <x-filament::icon icon="heroicon-o-user" />
            </span>

            <div class="wa-tpl-preview-chatmeta">
                <p class="wa-tpl-preview-chattitle">Member preview</p>
                <p class="wa-tpl-preview-chatsub">Example chat · {{ $previewStatus }}</p>
            </div>

            <span class="wa-tpl-preview-tag">Preview only</span>
        </div>

        @if ($hasBody)
            <div class="wa-tpl-preview-bodywrap">
                <div class="wa-tpl-preview-date">TODAY</div>

                <div class="wa-tpl-preview-bubble">
                    <div class="wa-tpl-preview-body">{{ $body }}</div>

                    <div class="wa-tpl-preview-meta">
                        <span>{{ now()->format('h:i A') }}</span>
                        <svg class="wa-tpl-preview-ticks" viewBox="0 0 16 15" aria-hidden="true">
                            <path d="M15.01 3.316l-.478-.372a.365.365 0 0 0-.51.063L8.666 9.879a.32.32 0 0 1-.484.033l-.358-.325a.319.319 0 0 0-.484.032l-.378.483a.418.418 0 0 0 .036.541l1.32 1.266c.143.14.361.125.484-.033l6.272-8.048a.366.366 0 0 0-.064-.512zm-4.1 0l-.478-.372a.365.365 0 0 0-.51.063L4.566 9.879a.32.32 0 0 1-.484.033L1.891 7.769a.366.366 0 0 0-.515.006l-.423.433a.364.364 0 0 0 .006.514l3.258 3.185c.143.14.361.125.484-.033l6.272-8.048a.365.365 0 0 0-.063-.51z" />
                        </svg>
                    </div>
                </div>
            </div>
        @else
            <div class="wa-tpl-preview-empty">
                <span class="wa-tpl-preview-empty-icon" aria-hidden="true">
                    <x-filament::icon icon="heroicon-o-chat-bubble-left-right" />
                </span>
                <p class="wa-tpl-preview-empty-title">Nothing to preview yet</p>
                <p class="wa-tpl-preview-empty-copy">
                    Start typing a message body and it will appear here, filled with the sample values from your variable mapping.
                </p>
            </div>
        @endif
    </div>
</div>
