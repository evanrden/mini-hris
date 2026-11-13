<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        {{-- Not on the settings pages: a viewer can change their own name and password there. --}}
        @if (! request()->routeIs('profile.edit', 'security.edit', 'appearance.edit'))
            @cannot('manage-hr')
                <flux:callout icon="eye" class="mb-6" data-test="read-only-banner">
                    <flux:callout.text>You're signed in as a viewer: you can look at the HR data but not change it. Salaries are hidden.</flux:callout.text>
                </flux:callout>
            @endcannot
        @endif

        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
