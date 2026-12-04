{{-- Confirm and Cancel row under cart cards (removing items) --}}
<div class="flex gap-2" aria-label="Confirm this cart change">
    @include('frontend.sections.partials.bot_confirm_buttons', ['actionId' => $actionId])
</div>
