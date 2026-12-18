@php
    $isOverLimit = $charCount > $maxLength;
@endphp

<div @class(['wa-tpl-counter', 'wa-tpl-counter--danger' => $isOverLimit])>
    <span>Characters <strong>{{ number_format($charCount) }}</strong> / {{ number_format($maxLength) }}</span>
    <span aria-hidden="true">·</span>
    <span>Variables detected <strong>{{ $variableCount }}</strong></span>
</div>
