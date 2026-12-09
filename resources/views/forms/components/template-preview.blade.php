@php
    $data = $getPreviewData();
    $isValid = (bool) ($data['is_valid_variables'] ?? true);
    $missingVariables = $data['missing_variables'] ?? [];
@endphp

<x-dynamic-component
    :component="$getFieldWrapperView()"
    :field="$field"
>
    <div class="mx-auto w-full max-w-sm overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm transition-all duration-200 dark:border-white/10 dark:bg-gray-900">
        @if (! empty($data['has_template']))
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 bg-gray-50 px-4 py-3 dark:border-white/10 dark:bg-gray-800/70">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-bold text-sky-800 dark:bg-sky-900/70 dark:text-sky-200">
                        {{ $data['category_label'] ?? 'General' }}
                    </span>
                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800 dark:bg-emerald-900/70 dark:text-emerald-200">
                        {{ $data['status_label'] ?? 'Approved' }}
                    </span>
                </div>

                @if ($isValid)
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800 dark:bg-emerald-900/70 dark:text-emerald-200">
                        <x-filament::icon icon="heroicon-s-check-circle" class="h-3.5 w-3.5" aria-hidden="true" />
                        Variables ready
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800 dark:bg-amber-900/70 dark:text-amber-200">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-3.5 w-3.5" aria-hidden="true" />
                        Needs attention
                    </span>
                @endif
            </div>
        @endif

        <!-- WhatsApp Screen / Wallpaper Area (420px height, justify-start for top-aligned messages) -->
        <div class="relative flex min-h-[420px] flex-col items-start justify-start overflow-hidden bg-[#efeae2] p-4 dark:bg-[#0b141a] sm:p-4.5">
            <!-- WhatsApp Doodle Wallpaper Overlay (Local & Network Fallback) -->
            <div class="pointer-events-none absolute inset-0 bg-repeat bg-center opacity-[0.16] dark:opacity-[0.08]"
                 style="background-image: url('{{ asset('images/whatsapp-bg.png') }}'), url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png'); background-size: 400px;">
            </div>

            @if (! empty($data['has_template']))
                <!-- WhatsApp Message Bubble (Top Aligned in Mobile Chat Screen) -->
                <div class="relative z-10 w-full max-w-[92%] self-start rounded-lg rounded-tl-none border border-black/5 bg-white px-3.5 py-3 shadow-[0_1px_0.5px_rgba(11,20,26,0.13)] dark:border-white/5 dark:bg-[#202c33] sm:max-w-[88%]">
                    <!-- Message Body Text -->
                    <div class="whitespace-pre-wrap break-words text-xs font-normal leading-[1.5] text-[#111b21] dark:text-[#e9edef] sm:text-sm">
                        {{ $data['resolved_body'] }}
                    </div>

                    <!-- Timestamp & Blue Double Tick Icon -->
                    <div class="mt-1.5 flex items-center justify-end gap-1 text-xs font-light text-[#667781] dark:text-[#8696a0]">
                        <span>{{ now()->format('h:i A') }}</span>
                        <svg class="h-3.5 w-3.5 fill-current text-[#53bdeb]" viewBox="0 0 16 15">
                            <path d="M15.01 3.316l-.478-.372a.365.365 0 0 0-.51.063L8.666 9.879a.32.32 0 0 1-.484.033l-.358-.325a.319.319 0 0 0-.484.032l-.378.483a.418.418 0 0 0 .036.541l1.32 1.266c.143.14.361.125.484-.033l6.272-8.048a.366.366 0 0 0-.064-.512zm-4.1 0l-.478-.372a.365.365 0 0 0-.51.063L4.566 9.879a.32.32 0 0 1-.484.033L1.891 7.769a.366.366 0 0 0-.515.006l-.423.433a.364.364 0 0 0 .006.514l3.258 3.185c.143.14.361.125.484-.033l6.272-8.048a.366.366 0 0 0-.063-.51z"/>
                        </svg>
                    </div>
                </div>

                <!-- Variable Mapping Chips -->
                @if (! empty($data['variable_mappings']))
                    <div class="relative z-10 mt-4 w-full space-y-2">
                        <p class="text-xs font-bold text-gray-700 dark:text-gray-200">Variable mapping</p>

                        @foreach ($data['variable_mappings'] as $mapping)
                            <div class="flex flex-wrap items-center gap-2 rounded-lg border border-gray-200/80 bg-white/90 px-2.5 py-2 text-xs dark:border-white/10 dark:bg-gray-800/90">
                                <span class="rounded bg-gray-100 px-1.5 py-0.5 font-mono font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-100">{{ '{' . $mapping['key'] . '}' }}</span>
                                <span class="font-medium text-gray-800 dark:text-gray-100">{{ $mapping['label'] }}</span>
                                <span class="text-gray-500 dark:text-gray-400">{{ $mapping['source_label'] }}</span>
                                <span class="ml-auto max-w-full break-words font-semibold text-emerald-700 dark:text-emerald-300">{{ $mapping['resolved_value'] }}</span>
                            </div>
                        @endforeach

                        @if (! $isValid)
                            <p class="text-xs font-medium text-amber-700 dark:text-amber-300">
                                Fill in all template variables before sending{{ $missingVariables !== [] ? ': ' . implode(', ', $missingVariables) : '.' }}.
                            </p>
                        @endif
                    </div>
                @endif
            @else
                <!-- Empty State Card (Vertically & Horizontally Centered inside Chat Screen) -->
                <div class="relative z-10 mx-auto my-auto w-full max-w-[88%] self-center rounded-xl border border-black/5 bg-white/90 p-5 text-center shadow-sm backdrop-blur-xs dark:border-white/5 dark:bg-[#202c33]/90">
                    <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="mx-auto h-6 w-6 text-gray-500 dark:text-gray-400" aria-hidden="true" />
                    <p class="mt-2 text-sm leading-snug text-gray-700 dark:text-gray-200">
                        Select a template to preview how it will look to your members.
                    </p>
                </div>
            @endif
        </div>
    </div>
</x-dynamic-component>
