@include('filament.admin.resources.whatsapp-template-resource.form-styles')

<div class="wa-tpl-varguide">
    <span class="wa-tpl-varguide-icon" aria-hidden="true">
        <x-filament::icon icon="heroicon-o-light-bulb" />
    </span>

    <div class="wa-tpl-varguide-content">
        <p class="wa-tpl-varguide-title">How variables work</p>
        <p class="wa-tpl-varguide-text">
            Use <code class="wa-tpl-code">@{{1}}</code>, <code class="wa-tpl-code">@{{2}}</code>, etc. for dynamic values like member name, gym name, dates, and amounts. Each token is replaced with its sample value in the preview, and with live data when the message is sent.
        </p>
        <p class="wa-tpl-varguide-text">
            Variables must be sequential — <code class="wa-tpl-code">@{{1}}</code>, <code class="wa-tpl-code">@{{2}}</code>, <code class="wa-tpl-code">@{{3}}</code> — without skipping numbers.
        </p>
    </div>
</div>
