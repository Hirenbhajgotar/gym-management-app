<div class="wa-tpl-rejection">
    <div class="wa-tpl-rejection-head">
        <span class="wa-tpl-rejection-icon" aria-hidden="true">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" />
        </span>

        <div>
            <p class="wa-tpl-rejection-title">Meta Rejection Reason</p>
            <p class="wa-tpl-rejection-reason">{{ $reason }}</p>
        </div>
    </div>

    <div class="wa-tpl-rejection-steps">
        <p class="wa-tpl-rejection-steps-title">What to do next</p>
        <ol class="wa-tpl-rejection-list">
            <li>Review and fix the content based on the rejection reason above.</li>
            <li>Make sure utility templates don't contain promotional language.</li>
            <li>Save your changes, then click "Resubmit for Approval".</li>
        </ol>
    </div>
</div>
