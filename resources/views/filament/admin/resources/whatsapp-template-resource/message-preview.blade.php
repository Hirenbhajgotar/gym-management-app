@php
    $previewData = is_array($preview ?? null)
        ? $preview
        : \App\Services\WhatsApp\TemplatePreviewRenderer::forData([
            'body' => is_string($resolvedBody ?? null) ? $resolvedBody : '',
            'header_type' => $headerType ?? null,
            'header_text' => $headerText ?? null,
            'footer' => $footer ?? null,
        ]);

    $header = is_array($previewData['header'] ?? null) ? $previewData['header'] : null;
    $headerMedia = is_array($header['media'] ?? null) ? $header['media'] : null;
    $bodyHtml = is_string($previewData['body_html'] ?? null) ? $previewData['body_html'] : '';
    $footerText = is_string($previewData['footer'] ?? null) ? $previewData['footer'] : null;
    $hasContent = (bool) ($previewData['has_content'] ?? ($bodyHtml !== '' || $header !== null || $footerText !== null));
    $previewHeading = is_string($heading ?? null) ? $heading : 'Message preview';
    $previewStatus = is_string($statusLabel ?? null) ? $statusLabel : 'Draft';
@endphp

@once
    <style>
        /* WhatsApp template preview palette. Filament pages do not load the app Vite CSS,
           so the component declares its own scoped .wa-tpl-preview-* rules with dark variants. */
        .wa-tpl-preview {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        .wa-tpl-preview-label {
            align-items: center;
            color: #374151;
            display: flex;
            font-size: 0.8125rem;
            font-weight: 600;
            gap: 0.375rem;
        }
        .dark .wa-tpl-preview-label {
            color: #e5e7eb;
        }
        .wa-tpl-preview-label svg {
            height: 1rem;
            width: 1rem;
        }
        .wa-tpl-preview-surface {
            background-color: #efeae2;
            border: 1px solid #e5e7eb;
            border-radius: 1rem;
            overflow: hidden;
            position: relative;
        }
        .dark .wa-tpl-preview-surface {
            background-color: #0b141a;
            border-color: rgba(255, 255, 255, 0.1);
        }
        .wa-tpl-preview-wallpaper {
            background-position: center;
            background-repeat: repeat;
            background-size: 380px;
            inset: 0;
            opacity: 0.16;
            pointer-events: none;
            position: absolute;
        }
        .dark .wa-tpl-preview-wallpaper {
            opacity: 0.08;
        }
        .wa-tpl-preview-chatbar {
            align-items: center;
            border-bottom: 1px solid rgba(0, 0, 0, 0.06);
            display: flex;
            gap: 0.5rem;
            padding: 0.625rem 0.875rem;
            position: relative;
            z-index: 1;
        }
        .dark .wa-tpl-preview-chatbar {
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }
        .wa-tpl-preview-avatar {
            align-items: center;
            background-color: #d1fae5;
            border-radius: 999px;
            color: #047857;
            display: flex;
            flex-shrink: 0;
            height: 1.75rem;
            justify-content: center;
            width: 1.75rem;
        }
        .dark .wa-tpl-preview-avatar {
            background-color: rgba(16, 185, 129, 0.2);
            color: #a7f3d0;
        }
        .wa-tpl-preview-avatar svg {
            height: 0.875rem;
            width: 0.875rem;
        }
        .wa-tpl-preview-chatmeta {
            flex: 1 1 0%;
            min-width: 0;
        }
        .wa-tpl-preview-chattitle {
            color: #1f2937;
            font-size: 0.75rem;
            font-weight: 600;
            margin: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .dark .wa-tpl-preview-chattitle {
            color: #f4f4f5;
        }
        .wa-tpl-preview-chatsub {
            color: #6b7280;
            font-size: 0.6875rem;
            margin: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .dark .wa-tpl-preview-chatsub {
            color: #a1a1aa;
        }
        .wa-tpl-preview-tag {
            background-color: rgba(255, 255, 255, 0.75);
            border: 1px solid rgba(4, 120, 87, 0.25);
            border-radius: 999px;
            color: #047857;
            flex-shrink: 0;
            font-size: 0.625rem;
            font-weight: 600;
            padding: 0.125rem 0.5rem;
        }
        .dark .wa-tpl-preview-tag {
            background-color: rgba(32, 44, 51, 0.85);
            border-color: rgba(52, 211, 153, 0.3);
            color: #6ee7b7;
        }
        .wa-tpl-preview-bodywrap {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            padding: 0.875rem;
            position: relative;
            z-index: 1;
        }
        .wa-tpl-preview-date {
            align-self: center;
            background-color: rgba(255, 255, 255, 0.72);
            border-radius: 999px;
            color: #6b7280;
            font-size: 0.625rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            padding: 0.125rem 0.625rem;
        }
        .dark .wa-tpl-preview-date {
            background-color: rgba(32, 44, 51, 0.85);
            color: #c3cbd0;
        }
        .wa-tpl-preview-bubble {
            align-self: flex-start;
            background-color: #fff;
            border: 1px solid rgba(0, 0, 0, 0.05);
            border-radius: 0.5rem;
            border-top-left-radius: 0;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.06);
            color: #111b21;
            max-width: 92%;
            padding: 0.625rem 0.875rem;
        }
        .dark .wa-tpl-preview-bubble {
            background-color: #202c33;
            border-color: rgba(255, 255, 255, 0.05);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.35);
            color: #e9edef;
        }
        .wa-tpl-preview-header {
            margin-bottom: 0.375rem;
        }
        .wa-tpl-preview-header-text {
            color: #111827;
            font-size: 0.8125rem;
            font-weight: 600;
            line-height: 1.4;
            overflow-wrap: anywhere;
        }
        .dark .wa-tpl-preview-header-text {
            color: #f4f4f5;
        }
        .wa-tpl-preview-media {
            border-radius: 0.5rem;
            overflow: hidden;
        }
        .wa-tpl-preview-media-img {
            display: block;
            max-height: 12rem;
            object-fit: cover;
            width: 100%;
        }
        .wa-tpl-preview-media-badge {
            align-items: center;
            background-color: rgba(var(--gray-100), 1);
            border: 1px solid rgba(var(--gray-200), 1);
            border-radius: 0.5rem;
            color: #374151;
            display: flex;
            gap: 0.5rem;
            padding: 0.5rem 0.625rem;
        }
        .dark .wa-tpl-preview-media-badge {
            background-color: rgba(255, 255, 255, 0.06);
            border-color: rgba(255, 255, 255, 0.1);
            color: #e5e7eb;
        }
        .wa-tpl-preview-media-badge svg {
            flex-shrink: 0;
            height: 1.25rem;
            width: 1.25rem;
        }
        .wa-tpl-preview-media-text {
            display: flex;
            flex-direction: column;
            gap: 0.0625rem;
            min-width: 0;
        }
        .wa-tpl-preview-media-name {
            font-size: 0.75rem;
            font-weight: 600;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .wa-tpl-preview-media-meta {
            color: #6b7280;
            font-size: 0.625rem;
            line-height: 1.25;
        }
        .dark .wa-tpl-preview-media-meta {
            color: #a1a1aa;
        }
        .wa-tpl-preview-body {
            font-size: 0.8125rem;
            line-height: 1.5;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }
        .wa-tpl-preview-footer {
            border-top: 1px solid rgba(0, 0, 0, 0.06);
            color: #667781;
            font-size: 0.6875rem;
            line-height: 1.4;
            margin-top: 0.375rem;
            overflow-wrap: anywhere;
            padding-top: 0.375rem;
        }
        .dark .wa-tpl-preview-footer {
            border-top-color: rgba(255, 255, 255, 0.08);
            color: #8696a0;
        }
        .wa-tpl-preview-meta {
            align-items: center;
            color: #667781;
            display: flex;
            font-size: 0.6875rem;
            gap: 0.25rem;
            justify-content: flex-end;
            margin-top: 0.375rem;
        }
        .dark .wa-tpl-preview-meta {
            color: #8696a0;
        }
        .wa-tpl-preview-ticks {
            color: #53bdeb;
            fill: currentColor;
            height: 0.875rem;
            width: 0.875rem;
        }
        .wa-tpl-preview-empty {
            align-items: center;
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            padding: 1.5rem 1rem;
            position: relative;
            text-align: center;
            z-index: 1;
        }
        .wa-tpl-preview-empty-icon {
            align-items: center;
            background-color: #e0f2fe;
            border-radius: 0.75rem;
            color: #075985;
            display: flex;
            height: 2.25rem;
            justify-content: center;
            margin-bottom: 0.25rem;
            width: 2.25rem;
        }
        .dark .wa-tpl-preview-empty-icon {
            background-color: rgba(14, 165, 233, 0.2);
            color: #bae6fd;
        }
        .wa-tpl-preview-empty-icon svg {
            height: 1.125rem;
            width: 1.125rem;
        }
        .wa-tpl-preview-empty-title {
            color: #111827;
            font-size: 0.8125rem;
            font-weight: 600;
            margin: 0;
        }
        .dark .wa-tpl-preview-empty-title {
            color: #f4f4f5;
        }
        .wa-tpl-preview-empty-copy {
            color: #4b5563;
            font-size: 0.75rem;
            line-height: 1.5;
            margin: 0;
            max-width: 24rem;
        }
        .dark .wa-tpl-preview-empty-copy {
            color: #d4d4d8;
        }
    </style>
@endonce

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

        @if ($hasContent)
            <div class="wa-tpl-preview-bodywrap">
                <div class="wa-tpl-preview-date">TODAY</div>

                <div class="wa-tpl-preview-bubble">
                    @if ($header !== null)
                        @if (($header['kind'] ?? null) === 'text')
                            <div class="wa-tpl-preview-header wa-tpl-preview-header-text">{!! $header['text_html'] ?? '' !!}</div>
                        @elseif (($header['kind'] ?? null) === 'image')
                            <div class="wa-tpl-preview-header">
                                <div class="wa-tpl-preview-media">
                                    @if (is_array($headerMedia) && is_string($headerMedia['url'] ?? null) && $headerMedia['url'] !== '')
                                        <img
                                            class="wa-tpl-preview-media-img"
                                            src="{{ $headerMedia['url'] }}"
                                            alt="{{ $headerMedia['filename'] ?? 'Image header' }}"
                                        >
                                    @else
                                        <span class="wa-tpl-preview-media-badge">
                                            <x-filament::icon icon="heroicon-o-photo" aria-hidden="true" />
                                            <span class="wa-tpl-preview-media-text">
                                                <span class="wa-tpl-preview-media-name">{{ $headerMedia['filename'] ?? 'Image header' }}</span>
                                                <span class="wa-tpl-preview-media-meta">Image header</span>
                                            </span>
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @elseif (($header['kind'] ?? null) === 'document')
                            <div class="wa-tpl-preview-header">
                                <div class="wa-tpl-preview-media">
                                    <span class="wa-tpl-preview-media-badge">
                                        <x-filament::icon icon="heroicon-o-document" aria-hidden="true" />
                                        <span class="wa-tpl-preview-media-text">
                                            <span class="wa-tpl-preview-media-name">{{ $headerMedia['filename'] ?? 'Document header' }}</span>
                                            <span class="wa-tpl-preview-media-meta">Document header</span>
                                        </span>
                                    </span>
                                </div>
                            </div>
                        @endif
                    @endif

                    @if ($bodyHtml !== '')
                        <div class="wa-tpl-preview-body">{!! $bodyHtml !!}</div>
                    @endif

                    @if ($footerText !== null)
                        <div class="wa-tpl-preview-footer">{{ $footerText }}</div>
                    @endif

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
