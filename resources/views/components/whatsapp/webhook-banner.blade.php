@props([
    'account' => null,
    'supportEmail' => null,
    'supportUrl' => null,
])

@php
    $shouldRender = $account instanceof \App\Models\WhatsAppAccount
        && $account->isWabaProvider()
        && filled($account->waba_id)
        && ! $account->isWebhookSubscribed();

    $resolvedEmail = filled($supportEmail) ? (string) $supportEmail : (string) config('mail.from.address', '');
    $ctaHref = filled($supportUrl)
        ? (string) $supportUrl
        : ($resolvedEmail !== '' ? 'mailto:' . $resolvedEmail . '?subject=' . rawurlencode('WhatsApp Delivery Webhook Setup') : null);
@endphp

@if ($shouldRender)
    <style>
        .wa-webhook-banner {
            align-items: center;
            background-color: rgba(var(--warning-50), 1);
            border: 1px solid rgba(var(--warning-200), 1);
            border-radius: 0.75rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
            box-sizing: border-box;
            color: rgba(var(--warning-900), 1);
            display: flex;
            flex-wrap: wrap;
            gap: 0.875rem 1.25rem;
            justify-content: space-between;
            margin-bottom: 1.25rem;
            padding: 1rem 1.25rem;
        }
        .dark .wa-webhook-banner {
            background-color: rgba(var(--warning-950), 0.4);
            border-color: rgba(var(--warning-500), 0.35);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.25);
            color: rgba(var(--warning-100), 1);
        }
        .wa-webhook-banner-content {
            align-items: flex-start;
            display: flex;
            flex: 1 1 20rem;
            gap: 0.875rem;
            min-width: 0;
        }
        .wa-webhook-banner-icon {
            align-items: center;
            background-color: rgba(var(--warning-100), 1);
            border: 1px solid rgba(var(--warning-200), 0.9);
            border-radius: 0.625rem;
            color: rgba(var(--warning-700), 1);
            display: inline-flex;
            flex: 0 0 auto;
            height: 2.5rem;
            justify-content: center;
            width: 2.5rem;
        }
        .wa-webhook-banner-icon svg {
            height: 1.25rem;
            width: 1.25rem;
        }
        .dark .wa-webhook-banner-icon {
            background-color: rgba(var(--warning-700), 0.35);
            border-color: rgba(var(--warning-500), 0.3);
            color: rgba(var(--warning-300), 1);
        }
        .wa-webhook-banner-copy {
            min-width: 0;
        }
        .wa-webhook-banner-title {
            color: rgba(var(--warning-900), 1);
            font-size: 0.9375rem;
            font-weight: 600;
            letter-spacing: -0.01em;
            line-height: 1.35;
            margin: 0;
        }
        .dark .wa-webhook-banner-title {
            color: rgba(var(--warning-100), 1);
        }
        .wa-webhook-banner-body {
            color: rgba(var(--warning-800), 1);
            font-size: 0.8125rem;
            line-height: 1.5;
            margin: 0.25rem 0 0;
            max-width: 68ch;
        }
        .dark .wa-webhook-banner-body {
            color: rgba(var(--warning-200), 1);
        }
        .wa-webhook-banner-cta {
            align-items: center;
            background-color: rgba(var(--warning-600), 1);
            border: 1px solid rgba(var(--warning-700), 0.9);
            border-radius: 0.5rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.12), 0 6px 14px -10px rgba(var(--warning-700), 0.65);
            box-sizing: border-box;
            color: #ffffff;
            display: inline-flex;
            flex: 0 0 auto;
            font-size: 0.8125rem;
            font-weight: 600;
            gap: 0.4375rem;
            justify-content: center;
            line-height: 1.2;
            min-height: 2.375rem;
            padding: 0.5rem 0.9375rem;
            text-decoration: none;
            transition: background-color 150ms ease, border-color 150ms ease, box-shadow 150ms ease, transform 150ms ease;
            white-space: nowrap;
        }
        .wa-webhook-banner-cta svg {
            flex: 0 0 auto;
            height: 1rem;
            width: 1rem;
        }
        .wa-webhook-banner-cta:hover {
            background-color: rgba(var(--warning-700), 1);
            border-color: rgba(var(--warning-800), 1);
            box-shadow: 0 2px 4px rgba(15, 23, 42, 0.14), 0 10px 18px -12px rgba(var(--warning-800), 0.75);
            transform: translateY(-1px);
        }
        .wa-webhook-banner-cta:active {
            transform: translateY(0);
        }
        .wa-webhook-banner-cta:focus-visible {
            outline: 2px solid rgba(var(--warning-500), 1);
            outline-offset: 2px;
        }
        .dark .wa-webhook-banner-cta {
            background-color: rgba(var(--warning-500), 1);
            border-color: rgba(var(--warning-400), 0.8);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
            color: rgba(var(--warning-950), 1);
        }
        .dark .wa-webhook-banner-cta:hover {
            background-color: rgba(var(--warning-400), 1);
            border-color: rgba(var(--warning-300), 1);
        }
        .dark .wa-webhook-banner-cta:focus-visible {
            outline-color: rgba(var(--warning-300), 1);
        }
        .wa-webhook-banner ::selection {
            background-color: rgba(var(--warning-500), 0.25);
        }
        @media (max-width: 639px) {
            .wa-webhook-banner {
                align-items: stretch;
                padding: 0.9375rem 1rem;
            }
            .wa-webhook-banner-cta {
                width: 100%;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .wa-webhook-banner-cta {
                transition: none;
            }
            .wa-webhook-banner-cta:hover,
            .wa-webhook-banner-cta:active {
                transform: none;
            }
        }
    </style>

    <div class="wa-webhook-banner" role="status" aria-atomic="true">
        <div class="wa-webhook-banner-content">
            <span class="wa-webhook-banner-icon" aria-hidden="true">
                <x-heroicon-o-exclamation-triangle class="h-5 w-5" />
            </span>
            <div class="wa-webhook-banner-copy">
                <p class="wa-webhook-banner-title">Delivery tracking isn't turned on yet</p>
                <p class="wa-webhook-banner-body">
                    Your messages still go through, but they'll stay marked as &ldquo;Sent&rdquo; until support turns on delivery and read updates for your account.
                </p>
            </div>
        </div>

        @if ($ctaHref !== null)
            <a href="{{ $ctaHref }}" class="wa-webhook-banner-cta">
                <x-heroicon-m-envelope class="h-4 w-4" aria-hidden="true" />
                <span>Contact Support</span>
            </a>
        @endif
    </div>
@endif
