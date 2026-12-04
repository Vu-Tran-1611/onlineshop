{{-- Confirm and Cancel buttons for a cart change that waits for the shopper --}}
<div class="flex gap-2" aria-label="Confirm this cart change">
    <button type="button" data-bot-confirm="confirm" data-action-id="{{ $actionId }}"
        class="rounded-lg bg-sky-600 px-4 py-1.5 text-sm font-medium text-white transition-colors hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-60">
        Confirm
    </button>
    <button type="button" data-bot-confirm="cancel" data-action-id="{{ $actionId }}"
        class="rounded-lg border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-60">
        Cancel
    </button>
</div>
