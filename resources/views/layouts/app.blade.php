<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        @cannot('manage-hr')
            <flux:callout icon="eye" class="mb-6" data-test="read-only-banner">
                <flux:callout.text>You're signed in as a viewer: you can look around, but not change anything. Salaries are hidden.</flux:callout.text>
            </flux:callout>
        @endcannot

        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
