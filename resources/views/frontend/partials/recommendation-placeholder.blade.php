{{-- Placeholder for a recommendation section: skeleton cards until the browser loads the real section --}}
<div data-recommendation-url="{{ $url }}" class="my-12" aria-busy="true">
    <div class="mb-6 flex items-center gap-3">
        <h1 class="text-3xl font-bold" style="color:rgb(50, 118, 122)">{{ $title }}</h1>
        <span class="h-6 w-6 animate-spin rounded-full border-4 border-slate-200 border-t-sky-700" aria-label="Loading"></span>
    </div>
    <ul class="grid grid-cols-2 gap-5 md:grid-cols-3 xl:grid-cols-5">
        @for ($i = 0; $i < 5; $i++)
            <li class="animate-pulse overflow-hidden rounded-xl border border-slate-100 bg-white shadow">
                <div class="h-64 bg-slate-200"></div>
                <div class="space-y-3 p-4">
                    <div class="h-4 w-3/4 rounded bg-slate-200"></div>
                    <div class="h-4 w-1/2 rounded bg-slate-200"></div>
                    <div class="h-6 w-1/3 rounded bg-slate-200"></div>
                </div>
            </li>
        @endfor
    </ul>
</div>

@once
    @push('scripts')
        <script>
            // Load each recommendation section after the page renders; hide it when it cannot be shown
            $(function () {
                $('[data-recommendation-url]').each(function () {
                    const $placeholder = $(this);
                    $.ajax({ url: $placeholder.data('recommendation-url'), dataType: 'json' })
                        .done(function (data, status, xhr) {
                            if (xhr.status !== 200 || !data || !data.html) {
                                $placeholder.remove();
                                return;
                            }
                            const $section = $('<div>').html(data.html);
                            // Cards added after page load need their own click handler
                            $section.on('click', '.product', function () {
                                window.location.href = $(this).data('url');
                            });
                            $placeholder.replaceWith($section);
                        })
                        .fail(function () {
                            $placeholder.remove();
                        });
                });
            });
        </script>
    @endpush
@endonce
