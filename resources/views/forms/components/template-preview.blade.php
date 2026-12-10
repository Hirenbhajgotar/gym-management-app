@php
    $data = $getPreviewData();
    $isValid = (bool) ($data['is_valid_variables'] ?? true);
    $missingVariables = $data['missing_variables'] ?? [];
@endphp

{{-- Filament pages do not load the app's Vite CSS, so the WhatsApp-specific
    palette lives here instead of relying on arbitrary Tailwind values. --}}
<style>
    .wa-preview-header { border-color: #e5e7eb; background-color: #f9fafb; }
    .dark .wa-preview-header { border-color: rgba(255, 255, 255, 0.1); background-color: rgba(39, 39, 42, 0.7); }

    .wa-preview-surface { background-color: #efeae2; border: 1px solid #e5e7eb; border-radius: 1rem; }
    .dark .wa-preview-surface { background-color: #0b141a; border-color: rgba(255, 255, 255, 0.1); }

    .wa-preview-wallpaper { opacity: 0.16; }
    .dark .wa-preview-wallpaper { opacity: 0.08; }

    .wa-preview-bubble { border-color: rgba(0, 0, 0, 0.05); background-color: #fff; color: #111b21; }
    .dark .wa-preview-bubble { border-color: rgba(255, 255, 255, 0.05); background-color: #202c33; color: #e9edef; }

    .wa-preview-meta { color: #667781; }
    .dark .wa-preview-meta { color: #8696a0; }

    .wa-preview-empty { border-color: rgba(0, 0, 0, 0.05); background-color: rgba(255, 255, 255, 0.9); color: #374151; }
    .dark .wa-preview-empty { border-color: rgba(255, 255, 255, 0.05); background-color: rgba(32, 44, 51, 0.9); color: #e5e7eb; }

    .wa-preview-chip { border-color: rgba(0, 0, 0, 0.08); background-color: rgba(255, 255, 255, 0.9); }
    .dark .wa-preview-chip { border-color: rgba(255, 255, 255, 0.08); background-color: rgba(32, 44, 51, 0.9); }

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
    <div class="wa-preview-card mx-auto w-full max-w-sm overflow-hidden rounded-2xl transition-all duration-200">
        @if (! empty($data['has_template']))
            <div class="wa-preview-header flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="wa-badge-sky rounded-full px-2.5 py-0.5 text-xs font-bold">
                        {{ $data['category_label'] ?? 'General' }}
                    </span>
                    <span class="wa-badge-emerald rounded-full px-2.5 py-0.5 text-xs font-bold">
                        {{ $data['status_label'] ?? 'Approved' }}
                    </span>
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

        <!-- WhatsApp Screen / Wallpaper Area (420px height, justify-start for top-aligned messages) -->
        <div class="wa-preview-surface relative flex min-h-96 flex-col items-start justify-start overflow-hidden p-4 sm:p-5">
            <!-- WhatsApp Doodle Wallpaper Overlay (Local & Network Fallback) -->
            <div class="wa-preview-wallpaper pointer-events-none absolute inset-0 bg-repeat bg-center"
                 style="background-image: url('{{ asset('images/whatsapp-bg.png') }}'), url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png'); background-size: 400px;">
            </div>

            @if (! empty($data['has_template']))
                <!-- WhatsApp Message Bubble (Top Aligned in Mobile Chat Screen) -->
                <div class="wa-preview-bubble relative z-10 w-11/12 self-start rounded-lg rounded-tl-none border px-3.5 py-3 shadow-sm">
                    <!-- Message Body Text -->
                    <div class="whitespace-pre-wrap break-words text-xs font-normal leading-normal sm:text-sm">
                        {{ $data['resolved_body'] }}
                    </div>

                    <!-- Timestamp & Blue Double Tick Icon -->
                    <div class="wa-preview-meta mt-1.5 flex items-center justify-end gap-1 text-xs font-light">
                        <span>{{ now()->format('h:i A') }}</span>
                        <svg class="wa-ticks h-3.5 w-3.5 fill-current" viewBox="0 0 16 15">
                            <path d="M15.01 3.316l-.478-.372a.365.365 0 0 0-.51.063L8.666 9.879a.32.32 0 0 1-.484.033l-.358-.325a.319.319 0 0 0-.484.032l-.378.483a.418.418 0 0 0 .036.541l1.32 1.266c.143.14.361.125.484-.033l6.272-8.048a.366.366 0 0 0-.064-.512zm-4.1 0l-.478-.372a.365.365 0 0 0-.51.063L4.566 9.879a.32.32 0 0 1-.484.033L1.891 7.769a.366.366 0 0 0-.515.006l-.423.433a.364.364 0 0 0 .006.514l3.258 3.185c.143.14.361.125.484-.033l6.272-8.048a.366.366 0 0 0-.063-.51z"/>
                        </svg>
                    </div>
                </div>

                <!-- Variable Mapping Chips -->
                @if (! empty($data['variable_mappings']))
                    <div class="relative z-10 mt-3 flex w-full flex-col gap-2">
                        <p class="text-xs font-bold text-gray-700 dark:text-gray-200">Variable mapping</p>

                        @foreach ($data['variable_mappings'] as $mapping)
                            <div class="wa-preview-chip flex flex-wrap items-center gap-2 rounded-lg px-2.5 py-2 text-xs">
                                <span class="rounded bg-gray-100 px-1.5 py-0.5 font-mono font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-100">{{ '{' . $mapping['key'] . '}' }}</span>
                                <span class="font-medium text-gray-800 dark:text-gray-100">{{ $mapping['label'] }}</span>
                                <span class="text-gray-500 dark:text-gray-400">{{ $mapping['source_label'] }}</span>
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
                <div class="wa-preview-empty relative z-10 mx-auto my-auto w-11/12 self-center rounded-xl p-5 text-center shadow-sm backdrop-blur-xs">
                    <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="mx-auto h-6 w-6 text-gray-500 dark:text-gray-400" aria-hidden="true" />
                    <p class="mt-2 text-sm leading-snug">
                        Select a template to preview how it will look to your members.
                    </p>
                </div>
            @endif
        </div>
    </div>
</x-dynamic-component>
