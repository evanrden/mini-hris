<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => 'HR system for Indonesian companies'])
        <meta name="description" content="Mini HRIS: employees, attendance and fingerprint-machine import for Indonesian companies. A Laravel portfolio project by Evan Arden Goenawan.">
    </head>
    <body class="min-h-screen bg-white text-zinc-800 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <header class="mx-auto flex max-w-5xl items-center justify-between px-6 py-5">
            <a href="{{ route('home') }}" class="flex items-center gap-2 font-semibold">
                <span class="flex size-8 items-center justify-center rounded-md bg-accent text-accent-foreground">
                    <x-app-logo-icon class="size-5 fill-current" />
                </span>
                {{ config('app.name') }}
            </a>
            @auth
                <a href="{{ route('dashboard') }}" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-accent-foreground hover:opacity-90">Open dashboard</a>
            @else
                <a href="{{ route('login') }}" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-accent-foreground hover:opacity-90">Log in</a>
            @endauth
        </header>

        <main class="mx-auto max-w-5xl px-6 pb-20">
            <section class="py-12 md:py-20">
                <p class="text-sm font-medium text-accent-content">Laravel 13 &middot; Livewire 4 &middot; portfolio project</p>
                <h1 class="mt-3 max-w-3xl text-4xl font-semibold tracking-tight md:text-5xl">An HR system for Indonesian companies</h1>
                <p class="mt-5 max-w-2xl text-lg text-zinc-600 dark:text-zinc-400">
                    Employees, daily attendance and imports straight from fingerprint machines, with the rules
                    Indonesian HR teams work with: late tolerance, 5- or 6-day weeks, people who join and leave,
                    and semicolon CSV files from Indonesian Excel.
                </p>

                @if (config('hris.demo'))
                    <div class="mt-8 max-w-xl rounded-xl border border-zinc-200 p-5 dark:border-zinc-800">
                        <div class="text-sm font-medium">Try the demo (all data is fake)</div>
                        <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-zinc-500">HR admin</dt>
                                <dd class="font-mono">admin@mini-hris.test</dd>
                            </div>
                            <div>
                                <dt class="text-zinc-500">Read-only viewer</dt>
                                <dd class="font-mono">viewer@mini-hris.test</dd>
                            </div>
                        </dl>
                        <p class="mt-3 text-sm text-zinc-500">Password for both: <span class="font-mono">password</span></p>
                    </div>
                @endif
            </section>

            <section aria-labelledby="features" class="border-t border-zinc-200 py-12 dark:border-zinc-800">
                <h2 id="features" class="text-xl font-semibold">What it does</h2>
                <div class="mt-6 grid gap-4 md:grid-cols-3">
                    @foreach ([
                        ['Employees', 'Departments, positions, PTKP tax status and employment status. Leavers get a last working day instead of being deleted, so their history stays for payroll and audits.'],
                        ['Attendance', 'Clock in and out, late after '.config('hris.work_start').' plus a set tolerance, days off never counted as absent or late, and a dashboard with who is late most often.'],
                        ['Fingerprint machines', 'Reads ZKTeco attlog.dat, BioTime and Fingerspot exports. First scan is the clock in, last scan the clock out; double taps and raw scans are kept.'],
                        ['Excel import and export', 'A preview before anything is saved, a keep-existing option, Excel and CSV (also with ; and old ANSI files), and exports that can never contain spreadsheet formulas.'],
                        ['Roles', 'Admin, HR and a read-only viewer. Salaries are hidden from viewers, and every change is checked on the server, not just by hiding buttons.'],
                        ['Tested', 'About 190 automated tests, static analysis with PHPStan, and three code reviews with their findings fixed. The reviews are in the repository.'],
                    ] as [$title, $text])
                        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-800">
                            <h3 class="font-medium">{{ $title }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            <section aria-labelledby="next" class="border-t border-zinc-200 py-12 dark:border-zinc-800">
                <h2 id="next" class="text-xl font-semibold">Coming next</h2>
                <p class="mt-3 max-w-2xl text-zinc-600 dark:text-zinc-400">
                    National holidays and cuti bersama, a monthly attendance recap, leave requests with approval,
                    and a basic payslip with PPh 21 (TER) and BPJS.
                </p>
            </section>
        </main>

        <footer class="border-t border-zinc-200 py-6 text-center text-sm text-zinc-500 dark:border-zinc-800">
            Built by Evan Arden Goenawan &middot; Jakarta
        </footer>
    </body>
</html>
