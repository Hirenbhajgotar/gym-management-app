<!-- Payment Invoices & History -->
<section id="invoices-history" aria-labelledby="invoices-heading" class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-1">
        <h2 id="invoices-heading" class="font-headline font-bold text-lg text-primary">Invoices &amp; payments</h2>
        <p class="text-xs text-on-surface-variant">Recent GST tax invoices and payment receipts.</p>
    </div>

    <div class="paper-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[560px]">
                <thead>
                    <tr class="text-on-surface-variant text-xs font-semibold border-b border-outline bg-surface-container-low/70">
                        <th scope="col" class="py-3 px-5">Date</th>
                        <th scope="col" class="py-3 px-4">Description</th>
                        <th scope="col" class="py-3 px-4">Type</th>
                        <th scope="col" class="py-3 px-4">Amount</th>
                        <th scope="col" class="py-3 px-4">Status</th>
                        <th scope="col" class="py-3 px-5 text-right">Invoice</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant text-sm">
                    @forelse ($this->latestPayments as $payment)
                        <tr wire:key="payment-{{ $payment->id }}" class="hover:bg-surface-container-low/50 transition-colors">
                            <td class="py-3.5 px-5 text-on-surface-variant text-xs whitespace-nowrap tabular-nums">
                                {{ $payment->created_at->format('M d, Y') }}
                            </td>
                            <td class="py-3.5 px-4 text-primary font-semibold text-sm">
                                {{ $payment->metadata['plan_name'] ?? 'Gym Subscription' }}
                            </td>
                            <td class="py-3.5 px-4 text-on-surface-variant text-xs whitespace-nowrap">
                                @if($payment->payment_type === 'whatsapp_package')
                                    WhatsApp package
                                @else
                                    {{ ucfirst(str_replace('_', ' ', $payment->payment_type ?? 'Subscription')) }}
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-primary font-semibold text-sm whitespace-nowrap tabular-nums">
                                {{ $payment->formatted_amount }}
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if ($payment->status->value === 'completed')
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-success-container text-on-success-container">Paid</span>
                                @elseif($payment->status->value === 'pending')
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-warning-container text-on-warning-container">Pending</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-danger-container text-on-danger-container">Failed</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                @if($payment->isCompleted())
                                    <button wire:click="downloadInvoice({{ $payment->id }})"
                                        wire:loading.attr="disabled"
                                        aria-label="Download PDF invoice"
                                        class="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:underline">
                                        <span wire:loading.remove wire:target="downloadInvoice({{ $payment->id }})" class="inline-flex items-center gap-1">
                                            <span class="material-symbols-outlined text-base" aria-hidden="true">download</span>
                                            <span>PDF</span>
                                        </span>
                                        <span wire:loading.flex wire:target="downloadInvoice({{ $payment->id }})" class="items-center gap-1">
                                            <svg class="w-3.5 h-3.5 animate-spin text-primary" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </span>
                                    </button>
                                @else
                                    <span class="text-on-surface-variant/60">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 px-5 text-center text-sm text-on-surface-variant">
                                No invoices recorded yet. Payments will appear here after you subscribe.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
