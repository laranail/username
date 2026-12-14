@props([
    'name' => 'username',
    'url' => null,
    'debounce' => 400,
    'suggest' => 3,
    'label' => null,
])
@php
    $endpoint = $url ?? (\Illuminate\Support\Facades\Route::has('laranail-username.availability') ? route('laranail-username.availability') : null);
    $id = $attributes->get('id', 'laranail-username-' . $name);
@endphp
{{-- A text input that asks the availability endpoint as the visitor types. No framework: one fetch,
     debounced, and an aria-live line for the answer, so it works in Blade, Livewire and Inertia
     views alike. Without `url` and with the API off it renders as a plain input. --}}
<div data-laranail-username style="display:contents">
    @if ($label)
        <label for="{{ $id }}">{{ $label }}</label>
    @endif
    <input type="text" name="{{ $name }}" id="{{ $id }}" autocomplete="username" autocapitalize="none" spellcheck="false"
        {{ $attributes->except('id') }}>
    <p data-laranail-username-status aria-live="polite"></p>
    @if ($endpoint)
        <script>
            (() => {
                const input = document.getElementById(@json($id, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
                const status = input.parentElement.querySelector('[data-laranail-username-status]');
                let timer = null;
                let latest = 0;

                input.addEventListener('input', () => {
                    clearTimeout(timer);
                    const value = input.value.trim();

                    if (value === '') {
                        status.textContent = '';
                        return;
                    }

                    timer = setTimeout(async () => {
                        const ticket = ++latest;
                        const query = new URLSearchParams({ username: value, suggest: @json((int) $suggest, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) });

                        try {
                            const response = await fetch(@json($endpoint, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) + '?' + query, { headers: { Accept: 'application/json' } });

                            if (ticket !== latest) {
                                return;
                            }

                            if (!response.ok) {
                                status.textContent = '';
                                return;
                            }

                            const body = await response.json();
                            const data = body.data ?? body;
                            const reasons = (data.violations ?? []).map((violation) => violation.message);
                            const alternatives = data.suggestions ?? [];

                            status.textContent = data.available
                                ? @json(__('laranail/username::messages.available'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
                                : [...(reasons.length ? reasons : [@json(__('laranail/username::messages.not_available'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)]), alternatives.length ? @json(__('laranail/username::messages.try'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) + ' ' + alternatives.join(', ') : ''].filter(Boolean).join(' ');
                            input.setAttribute('aria-invalid', data.available ? 'false' : 'true');
                        } catch (error) {
                            status.textContent = '';
                        }
                    }, @json((int) $debounce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
                });
            })();
        </script>
    @endif
</div>
