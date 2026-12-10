@php
    $data = $getPreviewData();
    $isValid = (bool) ($data['is_valid_variables'] ?? true);
    $missingVariables = $data['missing_variables'] ?? [];
    $hasTemplate = ! empty($data['has_template']);
@endphp

{{-- Filament pages do not load the app's Vite CSS, so the WhatsApp-specific
    palette lives here instead of relying on arbitrary Tailwind values. --}}
<style>
    .wa-preview-card {
        border: 1px solid rgba(0, 0, 0, 0.07);
        background-color: rgba(255, 255, 255, 0.75);
        box-shadow: 0 18px 40px -28px rgba(15, 23, 42, 0.35);
        line-height: 1.5;
    }
    .dark .wa-preview-card {
        border-color: rgba(255, 255, 255, 0.08);
        background-color: rgba(24, 24, 27, 0.6);
        box-shadow: 0 18px 40px -28px rgba(0, 0, 0, 0.85);
    }

    .wa-preview-header { border-color: #e5e7eb; background-color: #f9fafb; }
    .dark .wa-preview-header { border-color: rgba(255, 255, 255, 0.1); background-color: rgba(39, 39, 42, 0.7); }

    .wa-template-mark { background-color: #d1fae5; color: #047857; }
    .dark .wa-template-mark { background-color: rgba(16, 185, 129, 0.2); color: #a7f3d0; }

    .wa-preview-template-name { color: #111827; }
    .dark .wa-preview-template-name { color: #f4f4f5; }

    .wa-preview-template-meta { color: #6b7280; }
    .dark .wa-preview-template-meta { color: #a1a1aa; }

    .wa-preview-surface {
        background-color: #efeae2;
        border: 1px solid #e5e7eb;
        border-radius: 1rem;
        min-height: 16rem;
        padding: 1rem;
    }
    .dark .wa-preview-surface { background-color: #0b141a; border-color: rgba(255, 255, 255, 0.1); }

    @media (min-width: 640px) {
        .wa-preview-surface { padding: 1.25rem; }
    }

    .wa-preview-wallpaper {
        position: absolute;
        inset: 0;
        background-repeat: repeat;
        background-position: center;
        background-size: 380px;
        opacity: 0.16;
    }
    .dark .wa-preview-wallpaper { opacity: 0.08; }

    .wa-preview-chat-bar {
        border-bottom: 1px solid rgba(0, 0, 0, 0.06);
        padding-bottom: 0.625rem;
    }
    .dark .wa-preview-chat-bar { border-bottom-color: rgba(255, 255, 255, 0.08); }

    .wa-preview-chat-avatar { background-color: #d1fae5; color: #047857; }
    .dark .wa-preview-chat-avatar { background-color: rgba(16, 185, 129, 0.2); color: #a7f3d0; }

    .wa-preview-chat-title { color: #1f2937; font-size: 0.75rem; font-weight: 600; }
    .dark .wa-preview-chat-title { color: #f4f4f5; }

    .wa-preview-chat-sub { color: #6b7280; font-size: 0.6875rem; }
    .dark .wa-preview-chat-sub { color: #a1a1aa; }

    .wa-preview-tag {
        border: 1px solid rgba(4, 120, 87, 0.25);
        color: #047857;
        font-size: 0.625rem;
        font-weight: 600;
        padding: 0.125rem 0.5rem;
        border-radius: 999px;
    }
    .dark .wa-preview-tag { border-color: rgba(52, 211, 153, 0.3); color: #6ee7b7; }

    .wa-preview-date {
        background-color: rgba(255, 255, 255, 0.72);
        border-radius: 999px;
        color: #6b7280;
        font-size: 0.625rem;
        font-weight: 600;
        letter-spacing: 0.02em;
        padding: 0.125rem 0.625rem;
    }
    .dark .wa-preview-date { background-color: rgba(32, 44, 51, 0.85); color: #c3cbd0; }

    .wa-preview-bubble {
        width: 92%;
        align-self: flex-start;
        border-color: rgba(0, 0, 0, 0.05);
        background-color: #fff;
        color: #111b21;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.06);
        padding: 0.625rem 0.875rem;
        border-radius: 0.5rem;
        border-top-left-radius: 0;
    }
    .dark .wa-preview-bubble {
        border-color: rgba(255, 255, 255, 0.05);
        background-color: #202c33;
        color: #e9edef;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.35);
    }

    .wa-preview-body {
        font-size: 0.75rem;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        line-height: 1.5;
    }
    @media (min-width: 640px) {
        .wa-preview-body { font-size: 0.8125rem; }
    }

    .wa-preview-meta { color: #667781; font-size: 0.6875rem; justify-content: flex-end; }
    .dark .wa-preview-meta { color: #8696a0; }

    .wa-preview-empty {
        width: 90%;
        max-width: 18rem;
        align-self: center;
        margin-top: auto;
        margin-bottom: auto;
        border: 1px dashed rgba(0, 0, 0, 0.12);
        background-color: rgba(255, 255, 255, 0.94);
        color: #374151;
        border-radius: 0.75rem;
        padding: 1.25rem;
        text-align: center;
    }
    .dark .wa-preview-empty {
        border-color: rgba(255, 255, 255, 0.12);
        background-color: rgba(32, 44, 51, 0.94);
        color: #e5e7eb;
    }

    .wa-preview-empty-icon { background-color: #e0f2fe; color: #075985; }
    .dark .wa-preview-empty-icon { background-color: rgba(14, 165, 233, 0.2); color: #bae6fd; }

    .wa-preview-empty-title { color: #111827; font-size: 0.8125rem; font-weight: 600; }
    .dark .wa-preview-empty-title { color: #f4f4f5; }

    .wa-preview-empty-copy { color: #4b5563; font-size: 0.75rem; line-height: 1.5; }
    .dark .wa-preview-empty-copy { color: #d4d4d8; }

    .wa-preview-footer { border-top: 1px solid rgba(0, 0, 0, 0.06); padding: 0.625rem 1rem 0.875rem; }
    .dark .wa-preview-footer { border-top-color: rgba(255, 255, 255, 0.08); }

    .wa-preview-footer-title { color: #374151; font-size: 0.75rem; font-weight: 600; }
    .dark .wa-preview-footer-title { color: #e5e7eb; }

    .wa-preview-chip {
        border-color: rgba(0, 0, 0, 0.08);
        background-color: rgba(255, 255, 255, 0.9);
        border-radius: 0.5rem;
        padding: 0.5rem 0.625rem;
        font-size: 0.6875rem;
    }
    .dark .wa-preview-chip { border-color: rgba(255, 255, 255, 0.08); background-color: rgba(32, 44, 51, 0.9); }

    .wa-preview-key {
        background-color: rgba(0, 0, 0, 0.05);
        border-radius: 0.25rem;
        color: #374151;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 0.6875rem;
        font-weight: 600;
        padding: 0.0625rem 0.375rem;
    }
    .dark .wa-preview-key { background-color: rgba(255, 255, 255, 0.1); color: #e4e4e7; }

    .wa-badge-sky { background-color: #e0f2fe; color: #075985; }
    .dark .wa-badge-sky { background-color: rgba(14, 165, 233, 0.2); color: #bae6fd; }

    .wa-badge-emerald { background-color: #d1fae5; color: #065f46; }
    .dark .wa-badge-emerald { background-color: rgba(16, 185, 129, 0.2); color: #a7f3d0; }

    .wa-badge-amber { background-color: #fef3c7; color: #92400e; }
    .dark .wa-badge-amber { background-color: rgba(245, 158, 11, 0.2); color: #fde68a; }

    .wa-accent { color: #047857; }
    .dark .wa-accent { color: #6ee7b7; }

    .wa-ticks { color: #53bdeb; }
</style>

<x-dynamic-component
    :component="$getFieldWrapperView()"
    :field="$field"
>
    <div class="wa-preview-card mx-auto w-full max-w-sm overflow-hidden rounded-xl transition-all duration-200">
        @if ($hasTemplate)
            <div class="wa-preview-header flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="wa-template-mark flex h-7 w-7 shrink-0 items-center justify-center rounded-lg">
                        <x-filament::icon icon="heroicon-o-document-text" class="h-4 w-4" aria-hidden="true" />
                    </span>

                    <div class="min-w-0">
                        <p class="wa-preview-template-name truncate text-sm font-semibold">
                            {{ $data['display_name'] ?? $data['name'] ?? 'Template' }}
                        </p>
                        <p class="wa-preview-template-meta text-xs">
                            {{ $data['category_label'] ?? 'General' }} · {{ $data['variable_count'] ?? 0 }} {{ ($data['variable_count'] ?? 0) === 1 ? 'variable' : 'variables' }}
                        </p>
                    </div>
                </div>

                @if ($isValid)
                    <span class="wa-badge-emerald inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold">
                        <x-filament::icon icon="heroicon-s-check-circle" class="h-3.5 w-3.5" aria-hidden="true" />
                        Variables ready
                    </span>
                @else
                    <span class="wa-badge-amber inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-3.5 w-3.5" aria-hidden="true" />
                        Needs attention
                    </span>
                @endif
            </div>
        @endif

        <div class="wa-preview-surface relative flex flex-col items-start justify-start overflow-hidden">
            <!-- WhatsApp Doodle Wallpaper Overlay (Local & Network Fallback) -->
            <div class="wa-preview-wallpaper pointer-events-none"
                 style="background-image: url('{{ asset('images/whatsapp-bg.png') }}'), url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png');">
            </div>

            <!-- Chat chrome gives the preview its WhatsApp context, even when empty. -->
            <div class="wa-preview-chat-bar relative z-10 flex w-full items-center gap-2">
                <span class="wa-preview-chat-avatar flex h-7 w-7 shrink-0 items-center justify-center rounded-full">
                    <x-filament::icon icon="heroicon-o-user" class="h-4 w-4" aria-hidden="true" />
                </span>

                <div class="min-w-0 flex-1">
                    <p class="wa-preview-chat-title truncate">Member preview</p>
                    <p class="wa-preview-chat-sub truncate">Example chat · {{ $data['status_label'] ?? 'Approved' }}</p>
                </div>

                <span class="wa-preview-tag shrink-0">Preview only</span>
            </div>

            @if ($hasTemplate)
                <div class="relative z-10 flex w-full flex-col items-start gap-2 pt-3">
                    <div class="wa-preview-date mx-auto">TODAY</div>

                    <!-- WhatsApp Message Bubble (Top Aligned in Mobile Chat Screen) -->
                    <div class="wa-preview-bubble relative">
                        <div class="wa-preview-body">{{ $data['resolved_body'] }}</div>

                        <div class="wa-preview-meta mt-1.5 flex items-center gap-1">
                            <span>{{ now()->format('h:i A') }}</span>
                            <svg class="wa-ticks h-3.5 w-3.5 fill-current" viewBox="0 0 16 15">
                                <path d="M15.01 3.316l-.478-.372a.365.365 0 0 0-.51.063L8.666 9.879a.32.32 0 0 1-.484.033l-.358-.325a.319.319 0 0 0-.484.032l-.378.483a.418.418 0 0 0 .036.541l1.32 1.266c.143.14.361.125.484-.033l6.272-8.048a.366.366 0 0 0-.064-.512zm-4.1 0l-.478-.372a.365.365 0 0 0-.51.063L4.566 9.879a.32.32 0 0 1-.484.033L1.891 7.769a.366.366 0 0 0-.515.006l-.423.433a.364.364 0 0 0 .006.514l3.258 3.185c.143.14.361.125.484-.033l6.272-8.048a.366.366 0 0 0-.063-.51z"/>
                            </svg>
                        </div>
                    </div>
                </div>

                @if (! empty($data['variable_mappings']))
                    <div class="wa-preview-footer relative z-10 mt-3 flex w-full flex-col gap-2">
                        <p class="wa-preview-footer-title">Variable mapping</p>

                        @foreach ($data['variable_mappings'] as $mapping)
                            <div class="wa-preview-chip flex flex-wrap items-center gap-2">
                                <span class="wa-preview-key">{{ '{' . $mapping['key'] . '}' }}</span>
                                <span class="font-medium">{{ $mapping['label'] }}</span>
                                <span class="wa-preview-template-meta">{{ $mapping['source_label'] }}</span>
                                <span class="wa-accent ml-auto max-w-full break-words font-semibold">{{ $mapping['resolved_value'] }}</span>
                            </div>
                        @endforeach

                        @if (! $isValid)
                            <p class="wa-badge-amber rounded-lg px-2 py-1 text-xs font-medium">
                                Fill in all template variables before sending{{ $missingVariables !== [] ? ': ' . implode(', ', $missingVariables) : '.' }}.
                            </p>
                        @endif
                    </div>
                @endif
            @else
                <!-- Empty State Card (Vertically & Horizontally Centered inside Chat Screen) -->
                <div class="wa-preview-empty relative z-10">
                    <span class="wa-preview-empty-icon mx-auto flex h-10 w-10 items-center justify-center rounded-xl">
                        <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-5 w-5" aria-hidden="true" />
                    </span>

                    <p class="wa-preview-empty-title mt-3">No template selected</p>
                    <p class="wa-preview-empty-copy mt-1">
                        Select a template to preview how it will look to your members.
                    </p>
                </div>
            @endif
        </div>
    </div>
</x-dynamic-component>
