<x-layouts::auth :title="__('Log in')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Log in to your account')" :description="__('Enter your email and password below to log in')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <x-passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-6">
            @csrf

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Password -->
            <div class="relative">
                <flux:input
                    name="password"
                    :label="__('Password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Password')"
                    viewable
                />

                @if (Route::has('password.request'))
                    <flux:link class="absolute top-0 text-sm end-0" :href="route('password.request')" wire:navigate>
                        {{ __('Forgot your password?') }}
                    </flux:link>
                @endif
            </div>

            <!-- Remember Me -->
            <flux:checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

            <div class="flex items-center justify-end">
                <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">
                    {{ __('Log in') }}
                </flux:button>
            </div>
        </form>

        @if (Route::has('register'))
            <div class="space-x-1 text-sm text-center rtl:space-x-reverse text-zinc-600 dark:text-zinc-400">
                <span>{{ __('Don\'t have an account?') }}</span>
                <flux:link :href="route('register')" wire:navigate>{{ __('Sign up') }}</flux:link>
            </div>
        @else
            <div class="text-sm text-center text-zinc-600 dark:text-zinc-400">
                {{ __('No account? Ask your HR administrator.') }}
            </div>
        @endif

        @if (config('hris.demo'))
            <div class="rounded-lg border border-zinc-200 p-3 text-center text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400" data-test="demo-logins">
                Demo: <span class="font-mono">admin@mini-hris.test</span> (HR) or
                <span class="font-mono">viewer@mini-hris.test</span> (read-only), password <span class="font-mono">password</span>
                <div class="mt-1 text-xs">Everyone shares these logins, so they can't be changed, and the data goes back to the demo company every night.</div>
            </div>
        @endif
    </div>
</x-layouts::auth>
