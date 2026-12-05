{{-- Confirm and Cancel buttons for a cart change that waits for the shopper; same size as View details --}}
<button type="button" data-bot-confirm="confirm" data-action-id="{{ $actionId }}"
    @if ($waitingVariants ?? false) data-waiting-variants disabled title="Pick the options above first" @endif
    class="inline-flex min-w-[7.5rem] items-center justify-center gap-1.5 rounded-lg border border-transparent bg-emerald-700 px-4 py-1.5 font-medium text-white transition-colors hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">
    <i class="fa-solid fa-check" aria-hidden="true"></i> Confirm
</button>
<button type="button" data-bot-confirm="cancel" data-action-id="{{ $actionId }}"
    class="inline-flex min-w-[7.5rem] items-center justify-center gap-1.5 rounded-lg border border-transparent bg-rose-700 px-4 py-1.5 font-medium text-white transition-colors hover:bg-rose-800 disabled:cursor-not-allowed disabled:opacity-50">
    <i class="fa-solid fa-xmark" aria-hidden="true"></i> Cancel
</button>
