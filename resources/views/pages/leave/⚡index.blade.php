<?php

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveBalances;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Leave')] class extends Component {
    use WithPagination;
    use WithFileUploads {
        _startUpload as private startUploadFromTrait;
        _finishUpload as private finishUploadFromTrait;
    }

    private const PICKER_LIMIT = 50;

    private const STATUS_FILTERS = ['pending', 'approved', 'all'];

    #[Url] public string $tab = 'requests';      // requests | balances
    #[Url] public string $status = 'pending';    // pending | approved | all
    #[Url] public string $search = '';
    #[Url] public string $type = '';

    // New request form (HR files it for the employee)
    public string $pickerSearch = '';
    public string $employee_id = '';
    public string $leave_type_id = '';
    public string $start = '';
    public string $end = '';
    public bool $halfDay = false;
    public string $reason = '';
    public $attachment = null;

    // Reject with a note / add a doctor's letter later / balance correction
    #[Locked] public ?int $rejectingId = null;
    public string $decisionNote = '';
    #[Locked] public ?int $letterForId = null;
    public $letter = null;
    #[Locked] public ?int $adjustEmployeeId = null;
    public string $adjustType = 'annual';
    public string $adjustDays = '';
    public string $adjustNote = '';

    public function mount(LeaveBalances $balances): void
    {
        $this->normaliseFilters();
        $balances->catchUp();   // anniversaries are granted even when no scheduler runs
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'status', 'search', 'type'], true)) {
            $this->normaliseFilters();
            $this->resetPage();
        }
        if (in_array($property, ['employee_id', 'leave_type_id', 'start', 'end', 'halfDay', 'attachment'], true)) {
            $this->dropHiddenHalfDay();
            $this->resetValidation();   // the live preview below the form shows the problems
        }
    }

    /**
     * "Half day" only shows for a single day of a type that allows it. When it disappears it
     * must not stay ticked in the background, or saving fails with an error about a field the
     * user can't see.
     */
    private function dropHiddenHalfDay(): void
    {
        $type = ctype_digit($this->leave_type_id) ? LeaveType::find((int) $this->leave_type_id) : null;
        if (! $type?->half_day || $this->start === '' || $this->start !== $this->end) {
            $this->halfDay = false;
        }
    }

    private function normaliseFilters(): void
    {
        $this->tab = in_array($this->tab, ['requests', 'balances'], true) ? $this->tab : 'requests';
        $this->status = in_array($this->status, self::STATUS_FILTERS, true) ? $this->status : 'pending';
        $this->search = mb_substr($this->search, 0, 100);
        $this->type = ctype_digit($this->type) ? $this->type : '';
    }

    /**
     * Uploads (doctor's letters) are for HR only. Livewire's own upload steps check nothing,
     * so without this a viewer could store files on the server.
     */
    #[Renderless]
    public function _startUpload($name, $fileInfo, $isMultiple)
    {
        $this->authorize('manage-hr');
        $this->startUploadFromTrait($name, $fileInfo, $isMultiple);
    }

    public function _finishUpload($name, $tmpPath, $isMultiple, $append = true)
    {
        $this->authorize('manage-hr');
        $this->finishUploadFromTrait($name, $tmpPath, $isMultiple, $append);
    }

    // ---- Lists -------------------------------------------------------------------------

    #[Computed]
    public function requests()
    {
        return LeaveRequest::with(['employee:id,name,employee_number', 'type:id,name,code,recap_code,requires_attachment,uses_balance', 'decider:id,name', 'canceller:id,name'])
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->when($this->type !== '', fn ($q) => $q->where('leave_type_id', (int) $this->type))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereIn('employee_id', Employee::search(trim($this->search))->select('id')))
            ->orderBy($this->status === 'pending' ? 'start_date' : 'created_at', $this->status === 'pending' ? 'asc' : 'desc')
            ->orderByDesc('id')
            ->paginate(25);
    }

    #[Computed]
    public function pendingCount(): int
    {
        return LeaveRequest::where('status', LeaveRequest::PENDING)->count();
    }

    #[Computed]
    public function types()
    {
        return LeaveType::where('active', true)->orderBy('sort')->get();
    }

    #[Computed]
    public function balances()
    {
        $page = Employee::current()->search(trim($this->search))->orderBy('name')
            ->paginate(25, ['id', 'name', 'employee_number', 'join_date', 'end_date', 'gender']);
        $overview = app(LeaveBalances::class)->overview($page->pluck('id')->all(), today()->toDateString());
        $page->getCollection()->each(fn (Employee $e) => $e->setAttribute('leave', $overview[$e->id]));

        return $page;
    }

    // ---- New request -------------------------------------------------------------------

    public function openNew(): void
    {
        $this->authorize('manage-hr');
        $this->reset('pickerSearch', 'employee_id', 'leave_type_id', 'start', 'end', 'halfDay', 'reason', 'attachment');
        $this->resetValidation();
        $this->start = $this->end = today()->toDateString();
        Flux::modal('leave-form')->show();
    }

    /** "Request leave for this person" from the Balances tab. */
    public function openNewFor(int $employeeId): void
    {
        $this->openNew();
        $employee = Employee::current()->findOrFail($employeeId);
        $this->pickerSearch = $employee->employee_number;
        $this->employee_id = (string) $employee->id;
    }

    public function updatedPickerSearch(): void
    {
        $this->pickerSearch = mb_substr($this->pickerSearch, 0, 60);
        unset($this->pickerEmployees);
        $ids = $this->pickerEmployees->pluck('id')->map(fn ($id) => (string) $id);

        if ($ids->count() === 1 && trim($this->pickerSearch) !== '') {
            $this->employee_id = $ids->first();
        } elseif (! $ids->contains($this->employee_id)) {
            $this->employee_id = '';
        }
        $this->resetValidation('employee_id');
    }

    public function updatedStart(): void
    {
        if ($this->end === '' || $this->end < $this->start) {
            $this->end = $this->start;
        }
        $this->dropHiddenHalfDay();
    }

    #[Computed]
    public function pickerEmployees()
    {
        return Employee::current()->search(trim($this->pickerSearch))->orderBy('name')
            ->limit(self::PICKER_LIMIT)->get(['id', 'name', 'employee_number']);
    }

    #[Computed]
    public function pickerTotal(): int
    {
        return Employee::current()->search(trim($this->pickerSearch))->count();
    }

    #[Computed]
    public function chosenEmployee(): ?Employee
    {
        return ctype_digit($this->employee_id) ? Employee::find((int) $this->employee_id) : null;
    }

    #[Computed]
    public function chosenType(): ?LeaveType
    {
        return ctype_digit($this->leave_type_id) ? $this->types->firstWhere('id', (int) $this->leave_type_id) : null;
    }

    /** Live check while HR fills the form: days counted, balance before and after, problems. */
    #[Computed]
    public function preview(): ?array
    {
        $employee = $this->chosenEmployee;
        $type = $this->chosenType;
        $start = $this->parseDate($this->start);
        $end = $this->parseDate($this->end);
        if (! $employee || ! $type || ! $start || ! $end) {
            return null;
        }

        $result = app(LeaveService::class)->check($employee, $type, $start, $end, $this->halfDay && $type->half_day, $this->attachment !== null);
        $balance = null;
        if ($type->uses_balance) {
            $balances = app(LeaveBalances::class);
            $balance = [
                'available' => $balances->available($employee->id, $type->id, $start->toDateString()),
                'pending' => $balances->pendingDays($employee->id, $type->id),
            ];
        }

        return ['days' => $result['days'], 'errors' => $result['errors'], 'balance' => $balance];
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        try {
            $d = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $d && $d->format('Y-m-d') === $value && $d->year >= 2000 && $d->year <= 2100 ? $d : null;
    }

    public function save(LeaveService $service): void
    {
        $this->authorize('manage-hr');
        $this->reason = trim($this->reason);
        $this->dropHiddenHalfDay();

        $this->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start', 'before_or_equal:2100-12-31'],
            'reason' => ['nullable', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
        ], [
            'attachment.mimes' => 'The letter must be a PDF, JPG or PNG.',
            'attachment.max' => 'The letter can be at most 2 MB.',
        ], ['employee_id' => 'employee', 'leave_type_id' => 'leave type', 'start' => 'first day', 'end' => 'last day']);

        $path = $this->attachment?->store('leave', 'local');
        try {
            $request = $service->file([
                'employee_id' => (int) $this->employee_id,
                'leave_type_id' => (int) $this->leave_type_id,
                'start_date' => $this->start,
                'end_date' => $this->end,
                'half_day' => $this->halfDay,
                'reason' => $this->reason,
                'attachment_path' => $path ?: null,
                'attachment_name' => $path ? mb_substr($this->attachment->getClientOriginalName(), 0, 150) : null,
            ], auth()->user());
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            if (! $e instanceof ValidationException) {
                throw $e;
            }
            $map = ['type' => 'leave_type_id'];
            foreach ($e->errors() as $field => $messages) {
                $this->addError($map[$field] ?? $field, $messages[0]);
            }

            return;
        }

        Flux::modal('leave-form')->close();
        Flux::toast(variant: 'success', text: "{$request->type->name} for {$request->employee->name} is waiting for approval.");
        $this->reset('pickerSearch', 'employee_id', 'leave_type_id', 'start', 'end', 'halfDay', 'reason', 'attachment');
        $this->status = 'pending';
        $this->tab = 'requests';
        unset($this->requests, $this->pendingCount);
    }

    // ---- Decisions ---------------------------------------------------------------------

    public function approve(int $id, LeaveService $service): void
    {
        $this->authorize('manage-hr');
        $request = LeaveRequest::with('employee', 'type')->findOrFail($id);

        try {
            $service->approve($request, auth()->user());
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());

            return;
        }
        Flux::toast(variant: 'success', text: "Approved: {$request->type->name} for {$request->employee->name}, {$this->daysText($request->days)}.");
        unset($this->requests, $this->pendingCount);
    }

    public function openReject(int $id): void
    {
        $this->authorize('manage-hr');
        $this->rejectingId = LeaveRequest::where('status', LeaveRequest::PENDING)->findOrFail($id)->id;
        $this->decisionNote = '';
        $this->resetValidation();
        Flux::modal('reject-leave')->show();
    }

    public function reject(LeaveService $service): void
    {
        $this->authorize('manage-hr');
        $this->decisionNote = trim($this->decisionNote);
        $this->validate(['decisionNote' => ['required', 'string', 'max:300']], [], ['decisionNote' => 'reason']);
        $request = LeaveRequest::with('employee', 'type')->findOrFail($this->rejectingId);

        try {
            $service->reject($request, auth()->user(), $this->decisionNote);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());

            return;
        }
        Flux::modal('reject-leave')->close();
        Flux::toast(text: "Rejected: {$request->type->name} for {$request->employee->name}.");
        $this->reset('rejectingId', 'decisionNote');
        unset($this->requests, $this->pendingCount);
    }

    public function cancel(int $id, LeaveService $service): void
    {
        $this->authorize('manage-hr');
        $request = LeaveRequest::with('employee', 'type')->findOrFail($id);
        $wasApproved = $request->isApproved();

        try {
            $service->cancel($request, auth()->user());
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());

            return;
        }
        Flux::toast(text: "Cancelled: {$request->type->name} for {$request->employee->name}".($wasApproved && $request->type->uses_balance ? '. The days are back in the balance.' : '.'));
        unset($this->requests, $this->pendingCount);
    }

    // ---- Doctor's letter added later (allowed up to the first day back, Pasal 243(2)) -----

    public function openLetter(int $id): void
    {
        $this->authorize('manage-hr');
        $this->letterForId = LeaveRequest::whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED])->findOrFail($id)->id;
        $this->reset('letter');
        $this->resetValidation();
        Flux::modal('add-letter')->show();
    }

    public function saveLetter(): void
    {
        $this->authorize('manage-hr');
        $this->validate(['letter' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048']], [
            'letter.mimes' => 'The letter must be a PDF, JPG or PNG.',
            'letter.max' => 'The letter can be at most 2 MB.',
        ], ['letter' => 'letter']);

        $request = LeaveRequest::with('employee')->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED])->findOrFail($this->letterForId);
        $old = $request->attachment_path;
        $request->update([
            'attachment_path' => $this->letter->store('leave', 'local'),
            'attachment_name' => mb_substr($this->letter->getClientOriginalName(), 0, 150),
        ]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        Flux::modal('add-letter')->close();
        Flux::toast(variant: 'success', text: "Letter saved for {$request->employee->name}.");
        $this->reset('letterForId', 'letter');
        unset($this->requests);
    }

    // ---- Balance correction ------------------------------------------------------------

    public function openAdjust(int $employeeId): void
    {
        $this->authorize('manage-hr');
        $this->adjustEmployeeId = Employee::current()->findOrFail($employeeId)->id;
        $this->reset('adjustDays', 'adjustNote');
        $this->adjustType = LeaveType::ANNUAL;
        $this->resetValidation();
        Flux::modal('adjust-balance')->show();
    }

    public function saveAdjust(LeaveBalances $balances): void
    {
        $this->authorize('manage-hr');
        $this->adjustNote = trim($this->adjustNote);
        $this->validate([
            'adjustType' => ['required', 'in:annual,long_rest'],
            'adjustDays' => ['required', 'numeric', 'between:-60,60', 'not_in:0', 'regex:/^-?\d+(\.[05])?$/'],
            'adjustNote' => ['required', 'string', 'max:200'],
        ], [
            'adjustDays.regex' => 'Use whole or half days, like 2, -1 or 0.5.',
            'adjustDays.not_in' => 'Enter a number of days other than 0.',
        ], ['adjustType' => 'leave', 'adjustDays' => 'days', 'adjustNote' => 'reason']);

        $employee = Employee::current()->findOrFail($this->adjustEmployeeId);
        try {
            $balances->adjust($employee, LeaveType::byCode($this->adjustType), (float) $this->adjustDays, $this->adjustNote, auth()->user());
        } catch (\RuntimeException $e) {
            $this->addError('adjustDays', $e->getMessage());

            return;
        }

        Flux::modal('adjust-balance')->close();
        Flux::toast(variant: 'success', text: "Balance corrected for {$employee->name}.");
        $this->reset('adjustEmployeeId', 'adjustDays', 'adjustNote');
        unset($this->balances);
    }

    private function daysText(float $days): string
    {
        $n = rtrim(rtrim(number_format($days, 1, '.', ''), '0'), '.');

        return $n.' '.($days == 1 ? 'day' : 'days');
    }
}; ?>

<section class="w-full space-y-6">
    @php
        $canManage = auth()->user()->can('manage-hr');
        $days = fn (float $d) => rtrim(rtrim(number_format($d, 1, '.', ''), '0'), '.');
        $statusColor = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'cancelled' => 'zinc'];
        // "23–27 Nov 2026", "30 Nov – 1 Dec 2026", "27 Oct 2026 – 26 Jan 2027"
        $range = fn ($a, $b) => match (true) {
            $a->eq($b) => $a->format('j M Y'),
            $a->format('Y-m') === $b->format('Y-m') => $a->format('j').'–'.$b->format('j M Y'),
            $a->year === $b->year => $a->format('j M').' – '.$b->format('j M Y'),
            default => $a->format('j M Y').' – '.$b->format('j M Y'),
        };
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Leave</flux:heading>
            <flux:text class="mt-1">Cuti, sakit and izin. Approved leave shows in attendance and the monthly recap instead of "absent".</flux:text>
        </div>
        @if ($canManage)
            <flux:button variant="primary" icon="plus" wire:click="openNew">New request</flux:button>
        @endif
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <flux:radio.group wire:model.live="tab" variant="segmented">
            <flux:radio value="requests" label="Requests" />
            <flux:radio value="balances" label="Balances" />
        </flux:radio.group>
        @if ($tab === 'requests')
            <flux:radio.group wire:model.live="status" variant="segmented">
                <flux:radio value="pending" label="Waiting{{ $this->pendingCount ? ' ('.$this->pendingCount.')' : '' }}" />
                <flux:radio value="approved" label="Approved" />
                <flux:radio value="all" label="All" />
            </flux:radio.group>
        @endif
        <div class="w-full sm:w-64">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search employee" maxlength="100" clearable />
        </div>
        @if ($tab === 'requests')
            <div class="w-full sm:w-64">
                <flux:select wire:model.live="type" aria-label="Filter by leave type">
                    <flux:select.option value="">All leave types</flux:select.option>
                    @foreach ($this->types as $t)
                        <flux:select.option value="{{ $t->id }}">{{ $t->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </div>

    @if ($tab === 'requests')
        <div wire:loading.class="opacity-50" wire:target="status,type,search,approve,cancel,gotoPage,nextPage,previousPage">
            <flux:table :paginate="$this->requests">
                <flux:table.columns>
                    <flux:table.column>Employee</flux:table.column>
                    <flux:table.column>Leave</flux:table.column>
                    <flux:table.column>Dates</flux:table.column>
                    <flux:table.column align="end">Days</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    @if ($canManage)
                        <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
                    @endif
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->requests as $r)
                        <flux:table.row :key="'leave-'.$r->id">
                            <flux:table.cell class="max-w-52 whitespace-normal">
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $r->employee->name }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $r->employee->employee_number }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="max-w-60 whitespace-normal">
                                <div>{{ $r->type->name }}</div>
                                @if ($canManage && $r->reason)
                                    <div class="max-w-xs truncate text-xs text-zinc-500" title="{{ $r->reason }}">{{ $r->reason }}</div>
                                @endif
                                @if ($canManage && $r->attachment_path)
                                    <a href="{{ route('leave.attachment', $r->id) }}" class="text-xs text-[var(--color-accent-content)] underline">{{ $r->attachment_name ?: 'Attachment' }}</a>
                                @elseif ($r->missingLetter() && in_array($r->status, ['pending', 'approved'], true))
                                    <flux:badge size="sm" color="orange" inset="top bottom">No doctor's letter: unpaid until added</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap tabular-nums">
                                {{ $range($r->start_date, $r->end_date) }}
                                @if ($r->half_day)<span class="text-xs text-zinc-500"> (half day)</span>@endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $days($r->days) }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" inset="top bottom" :color="$statusColor[$r->status] ?? 'zinc'">{{ $r->statusLabel() }}</flux:badge>
                                @if ($r->decider)
                                    <div class="mt-0.5 max-w-48 truncate text-xs text-zinc-500">{{ $r->status === 'rejected' ? 'Rejected' : 'Approved' }} by {{ $r->decider->name }}</div>
                                @endif
                                @if ($r->canceller)
                                    <div class="max-w-48 truncate text-xs text-zinc-500">Cancelled by {{ $r->canceller->name }}{{ $r->cancelled_at ? ', '.$r->cancelled_at->format('j M') : '' }}</div>
                                @endif
                                @if ($canManage && $r->decision_note)
                                    <div class="max-w-48 truncate text-xs text-zinc-500" title="{{ $r->decision_note }}">{{ $r->decision_note }}</div>
                                @endif
                            </flux:table.cell>
                            @if ($canManage)
                                <flux:table.cell align="end" class="whitespace-nowrap">
                                    @if ($r->isPending())
                                        <flux:button size="sm" variant="primary" color="green" wire:click="approve({{ $r->id }})">Approve</flux:button>
                                    @endif
                                    @if (in_array($r->status, ['pending', 'approved'], true))
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="More actions for this request" />
                                            <flux:menu>
                                                @if ($r->isPending())
                                                    <flux:menu.item icon="no-symbol" wire:click="openReject({{ $r->id }})">Reject</flux:menu.item>
                                                @endif
                                                @if ($r->type->requires_attachment && ! $r->attachment_path)
                                                    <flux:menu.item icon="paper-clip" wire:click="openLetter({{ $r->id }})">Add doctor's letter</flux:menu.item>
                                                @endif
                                                <flux:menu.item icon="x-mark" variant="danger" wire:click="cancel({{ $r->id }})"
                                                    wire:confirm="Cancel {{ $r->type->name }} for {{ $r->employee->name }}?{{ $r->isApproved() && $r->type->uses_balance ? ' The days go back to the balance.' : '' }}">Cancel request</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endif
                                </flux:table.cell>
                            @endif
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="py-10 text-center text-zinc-500">
                                {{ $status === 'pending' ? 'No requests waiting for approval.' : 'No leave requests found.' }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    @else
        <div wire:loading.class="opacity-50" wire:target="search,gotoPage,nextPage,previousPage,saveAdjust">
            <flux:table :paginate="$this->balances">
                <flux:table.columns>
                    <flux:table.column>Employee</flux:table.column>
                    <flux:table.column class="hidden md:table-cell">Joined</flux:table.column>
                    <flux:table.column align="end">Annual leave left</flux:table.column>
                    <flux:table.column class="hidden md:table-cell">Expires</flux:table.column>
                    <flux:table.column align="end">Long rest left</flux:table.column>
                    @if ($canManage)
                        <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
                    @endif
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->balances as $e)
                        @php $b = $e->leave; $firstDate = $e->join_date->addYearsNoOverflow(1); @endphp
                        <flux:table.row :key="'bal-'.$e->id">
                            <flux:table.cell>
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $e->name }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $e->employee_number }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="hidden whitespace-nowrap tabular-nums md:table-cell">{{ $e->join_date->format('d M Y') }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                @if ($b['annual'] > 0 || $firstDate->lte(today()))
                                    <span class="font-medium">{{ $days($b['annual']) }}</span>
                                    @if ($b['pending'] > 0)
                                        <div class="text-xs text-amber-600 dark:text-amber-400">{{ $days($b['pending']) }} waiting</div>
                                    @endif
                                @else
                                    <span class="text-xs text-zinc-500">from {{ $firstDate->format('d M Y') }}</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="hidden whitespace-nowrap tabular-nums md:table-cell">
                                @if ($b['expires'])
                                    @php $soon = \Carbon\CarbonImmutable::parse($b['expires'])->lte(today()->addDays(30)); @endphp
                                    <span class="{{ $soon ? 'font-medium text-orange-600 dark:text-orange-400' : 'text-zinc-500' }}">{{ \Carbon\CarbonImmutable::parse($b['expires'])->format('d M Y') }}</span>
                                @else
                                    <span class="text-zinc-400">&ndash;</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                {{ $b['long_rest'] > 0 ? $days($b['long_rest']) : '–' }}
                                @if ($b['long_rest_pending'] > 0)
                                    <div class="text-xs text-amber-600 dark:text-amber-400">{{ $days($b['long_rest_pending']) }} waiting</div>
                                @endif
                            </flux:table.cell>
                            @if ($canManage)
                                <flux:table.cell align="end" class="whitespace-nowrap">
                                    <flux:button size="sm" variant="ghost" icon="plus" wire:click="openNewFor({{ $e->id }})">Request</flux:button>
                                    <flux:button size="sm" variant="ghost" icon="adjustments-horizontal" wire:click="openAdjust({{ $e->id }})">Correct</flux:button>
                                </flux:table.cell>
                            @endif
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="py-10 text-center text-zinc-500">No current employees found.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    @endif

    <flux:text class="text-xs">
        Annual leave: {{ app(\App\Services\LeaveBalances::class)->annualDays() }} working days on each work anniversary, from the first one (UU 27/2026 Pasal 118(5); probation counts).
        Long rest: 30 calendar days every 5 years, and no annual leave in the year it's taken (Pasal 118(2)c, (4)).
        Given leave {{ config('hris.leave_expiry_months') ? 'expires after '.config('hris.leave_expiry_months').' months' : 'never expires' }} (HRIS_LEAVE_EXPIRY_MONTHS).
        Cuti bersama never reduces annual leave (Pasal 118(6)).
    </flux:text>

    @if ($canManage)
        <flux:modal name="leave-form" class="w-full max-w-xl">
            <form wire:submit="save" class="space-y-4">
                <flux:heading size="lg">New leave request</flux:heading>

                <div class="space-y-2">
                    <flux:input wire:model.live.debounce.250ms="pickerSearch" icon="magnifying-glass" label="Employee" placeholder="Type a name, employee number or machine PIN" maxlength="60" clearable />
                    <flux:select wire:model.live="employee_id" aria-label="Choose the employee" :placeholder="$this->pickerTotal ? 'Choose from '.$this->pickerTotal.' '.\Illuminate\Support\Str::plural('employee', $this->pickerTotal) : 'Nobody matches'">
                        @foreach ($this->pickerEmployees as $e)
                            <flux:select.option wire:key="pick-{{ $e->id }}" value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_number }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="employee_id" />
                </div>

                <div>
                    <flux:select wire:model.live="leave_type_id" label="Leave type" placeholder="Choose the kind of leave">
                        @foreach ($this->types as $t)
                            @if ($t->isFor($this->chosenEmployee?->gender) || ! $this->chosenEmployee)
                                <flux:select.option wire:key="type-{{ $t->id }}" value="{{ $t->id }}">{{ $t->name }}{{ $t->max_days ? ' (max '.$t->max_days.')' : '' }}</flux:select.option>
                            @endif
                        @endforeach
                    </flux:select>
                    @if ($this->chosenType)
                        <flux:text class="mt-1 text-xs">
                            {{ $this->chosenType->paid_percent ? 'Paid' : 'Unpaid' }}{{ $this->chosenType->code === 'sick' ? ' with a doctor\'s letter (100% for 4 months, then 75/50/25%)' : '' }}.
                            Counts {{ $this->chosenType->countsCalendarDays() ? 'calendar days' : 'working days' }}. {{ $this->chosenType->law }}.
                        </flux:text>
                    @endif
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input wire:model.live="start" type="date" label="First day" />
                    <flux:input wire:model.live="end" type="date" label="Last day" />
                </div>

                @if ($this->chosenType?->half_day && $start !== '' && $start === $end)
                    <flux:checkbox wire:model.live="halfDay" wire:key="half-day" label="Half day" />
                @endif

                <flux:textarea wire:model="reason" label="Reason (optional)" rows="2" maxlength="500" />

                @if ($this->chosenType?->requires_attachment || $this->chosenType?->code === 'maternity')
                    <div wire:key="attachment-field">
                        <flux:input type="file" wire:model="attachment" accept=".pdf,.jpg,.jpeg,.png" label="Doctor's letter (PDF, JPG or PNG, max 2 MB)" />
                        <div wire:loading wire:target="attachment" class="text-sm text-zinc-500">Uploading&hellip;</div>
                        <flux:text class="mt-1 text-xs">
                            @if ($this->chosenType->code === 'sick')
                                Can also be added later, up to the employee's first day back (Pasal 243(2)). Without a letter the days are unpaid. Don't record the diagnosis.
                            @else
                                Needed for more than 3 months of maternity leave (Pasal 121(2)).
                            @endif
                        </flux:text>
                    </div>
                @endif

                @php $p = $this->preview; @endphp
                @if ($p)
                    <div class="rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-700/40">
                        <div><span class="font-medium tabular-nums">{{ $days($p['days']) }}</span> {{ $this->chosenType->countsCalendarDays() ? 'calendar' : 'working' }} {{ $p['days'] == 1 ? 'day' : 'days' }}{{ $this->chosenType->countsCalendarDays() ? '' : ' (weekends and holidays don\'t count)' }}</div>
                        @if ($p['balance'])
                            @php $left = $p['balance']['available'] - $p['balance']['pending']; @endphp
                            <div class="tabular-nums">Balance: {{ $days($p['balance']['available']) }}{{ $p['balance']['pending'] > 0 ? ' ('.$days($p['balance']['pending']).' waiting)' : '' }} &rarr; {{ $days(max(0, $left - $p['days'])) }} after this</div>
                        @endif
                        @if ($this->chosenType->code === 'long_rest')
                            <div class="text-xs text-zinc-500">Taking long rest means no annual leave this year (Pasal 118(4)).</div>
                        @endif
                        @unless ($errors->any())
                            @foreach ($p['errors'] as $message)
                                <div class="mt-1 text-red-600 dark:text-red-400">{{ $message }}</div>
                            @endforeach
                        @endunless
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save,attachment">Send for approval</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="reject-leave" class="w-full max-w-md">
            <form wire:submit="reject" class="space-y-4">
                <flux:heading size="lg">Reject this request</flux:heading>
                <flux:textarea wire:model="decisionNote" label="Reason (kept with the request)" rows="2" maxlength="300" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">Reject</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="add-letter" class="w-full max-w-md">
            <form wire:submit="saveLetter" class="space-y-4">
                <flux:heading size="lg">Add the doctor's letter</flux:heading>
                <flux:input type="file" wire:model="letter" accept=".pdf,.jpg,.jpeg,.png" label="Letter (PDF, JPG or PNG, max 2 MB)" />
                <div wire:loading wire:target="letter" class="text-sm text-zinc-500">Uploading&hellip;</div>
                <flux:text class="text-xs">Only HR can open it. Don't record the diagnosis (health data, UU PDP Pasal 4).</flux:text>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveLetter,letter">Save</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="adjust-balance" class="w-full max-w-md">
            <form wire:submit="saveAdjust" class="space-y-4">
                <flux:heading size="lg">Correct a balance</flux:heading>
                <flux:select wire:model="adjustType" label="Leave">
                    <flux:select.option value="annual">Annual leave</flux:select.option>
                    <flux:select.option value="long_rest">Long rest</flux:select.option>
                </flux:select>
                <flux:input wire:model="adjustDays" label="Days to add (use a minus to take away)" placeholder="2 or -1 or 0.5" inputmode="decimal" maxlength="5" />
                <flux:input wire:model="adjustNote" label="Reason" placeholder="e.g. 3 extra days after 5 years" maxlength="200" />
                <flux:text class="text-xs">Kept in the balance history with your name. Added days expire like normal leave.</flux:text>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Save</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</section>
