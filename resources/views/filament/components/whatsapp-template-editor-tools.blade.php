@php
    $target = is_string($target ?? null) ? $target : 'body';
    $emojis = ['💪', '🏋️', '🔥', '🎉', '✅', '⚠️', '💳', '📅', '🗓️', '🎁', '🙌', '👋', '💬', '📲', '⭐', '🥇', '🧘', '🏃', '❤️', '👍', '🚀', '✨', '🔔', '📌'];
    $addVariableLabel = $target === 'header' ? 'Add header variable' : 'Add variable';
@endphp

<style>
    .wa-tpl-tools {
        align-items: center;
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.375rem;
        position: relative;
    }
    .wa-tpl-tool {
        background-color: #fff;
        border: 1px solid rgba(var(--gray-300), 1);
        border-radius: 0.375rem;
        color: #374151;
        cursor: pointer;
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1rem;
        padding: 0.25rem 0.5rem;
    }
    .wa-tpl-tool:hover {
        border-color: rgba(var(--primary-600), 1);
        color: rgba(var(--primary-600), 1);
    }
    .dark .wa-tpl-tool {
        background-color: rgba(255, 255, 255, 0.05);
        border-color: rgba(255, 255, 255, 0.15);
        color: #d1d5db;
    }
    .dark .wa-tpl-tool:hover {
        border-color: rgba(var(--primary-400), 1);
        color: rgba(var(--primary-400), 1);
    }
    .wa-tpl-tool--primary {
        background-color: rgba(var(--primary-50), 1);
        border-color: rgba(var(--primary-300), 1);
        color: rgba(var(--primary-700), 1);
        font-weight: 600;
    }
    .dark .wa-tpl-tool--primary {
        background-color: rgba(var(--primary-950), 0.5);
        border-color: rgba(var(--primary-500), 0.4);
        color: rgba(var(--primary-300), 1);
    }
    .wa-tpl-emoji-pop {
        background-color: #fff;
        border: 1px solid rgba(var(--gray-200), 1);
        border-radius: 0.5rem;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        padding: 0.5rem;
        position: absolute;
        right: 0;
        top: calc(100% + 0.375rem);
        width: 15rem;
        z-index: 40;
    }
    .dark .wa-tpl-emoji-pop {
        background-color: #1f2937;
        border-color: rgba(255, 255, 255, 0.1);
    }
    .wa-tpl-emoji-pop[x-cloak] {
        display: none;
    }
    .wa-tpl-emoji {
        background-color: transparent;
        border: 0;
        border-radius: 0.25rem;
        cursor: pointer;
        font-size: 1.125rem;
        line-height: 1.5rem;
        padding: 0.125rem 0.25rem;
    }
    .wa-tpl-emoji:hover {
        background-color: rgba(var(--primary-50), 1);
    }
    .dark .wa-tpl-emoji:hover {
        background-color: rgba(var(--primary-900), 0.5);
    }
</style>

<div
    class="wa-tpl-tools"
    data-wa-tools-target="{{ $target }}"
    x-data="{
        open: false,
        target: '{{ $target }}',
        nextToken(text) {
            const matches = text.match(/\{\{(\d+)\}\}/g) || [];
            const numbers = matches.map((token) => parseInt(token.replace(/[^0-9]/g, ''), 10));
            const next = numbers.length ? Math.max(...numbers) + 1 : 1;
            return '{' + '{' + next + '}' + '}';
        },
        insertBodyText(text) {
            const editorElement = document.querySelector('trix-editor[data-wa-template-body-editor]');
            const editor = editorElement ? editorElement.editor : null;
            if (! editor) {
                return;
            }
            editorElement.focus();
            editor.insertString(text);
        },
        insertHeaderText(text) {
            const input = document.querySelector('input[data-wa-template-header-input]');
            if (! input || input.readOnly || input.disabled) {
                return;
            }
            const start = input.selectionStart ?? input.value.length;
            const end = input.selectionEnd ?? start;
            input.value = input.value.slice(0, start) + text + input.value.slice(end);
            const caret = start + text.length;
            input.setSelectionRange(caret, caret);
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.focus();
        },
        insertAtCaret(text) {
            if (this.target === 'header') {
                this.insertHeaderText(text);
                return;
            }
            this.insertBodyText(text);
        },
        insertEmoji(emoji) {
            this.insertAtCaret(emoji);
            this.open = false;
        },
        addVariable() {
            if (this.target === 'header') {
                const input = document.querySelector('input[data-wa-template-header-input]');
                if (! input || input.readOnly || input.disabled) {
                    return;
                }
                this.insertHeaderText(this.nextToken(input.value));
                return;
            }
            const editorElement = document.querySelector('trix-editor[data-wa-template-body-editor]');
            const editor = editorElement ? editorElement.editor : null;
            if (! editor) {
                return;
            }
            this.insertBodyText(this.nextToken(editor.getDocument().toString()));
        },
    }"
>
    <button
        type="button"
        class="wa-tpl-tool"
        data-wa-emoji-picker
        x-on:mousedown.prevent
        x-on:click="open = ! open"
        aria-label="Insert emoji"
        title="Insert emoji"
    >
        😊 Emoji
    </button>
    <button
        type="button"
        class="wa-tpl-tool wa-tpl-tool--primary"
        data-wa-add-variable
        x-on:mousedown.prevent
        x-on:click="addVariable()"
        aria-label="{{ $addVariableLabel }}"
        title="{{ $addVariableLabel }}"
    >
        + {{ $addVariableLabel }}
    </button>

    <div
        class="wa-tpl-emoji-pop"
        x-show="open"
        x-cloak
        x-on:click.outside="open = false"
    >
        @foreach ($emojis as $emoji)
            <button
                type="button"
                class="wa-tpl-emoji"
                data-wa-emoji="{{ $emoji }}"
                x-on:mousedown.prevent
                x-on:click="insertEmoji('{{ $emoji }}')"
            >{{ $emoji }}</button>
        @endforeach
    </div>
</div>
