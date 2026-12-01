@php
    $people = $getState() ?? [];
    $people = is_array($people) ? collect($people) : $people;
@endphp

@if($people instanceof \Illuminate\Support\Collection && $people->isEmpty())
    <div class="text-sm text-slate-500 dark:text-slate-400">No people involved.</div>
@elseif(is_array($people) && empty($people))
    <div class="text-sm text-slate-500 dark:text-slate-400">No people involved.</div>
@else
    <div class="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-4">
        @foreach($people as $person)
            @php
                $pivot = $person->pivot ?? null;
                $role = $pivot && $pivot->role ? ucfirst($pivot->role) : 'Person';
            @endphp
            <div class="rounded-2xl border border-slate-200/70 bg-white/80 p-4 shadow-sm shadow-slate-900/5 dark:border-slate-700 dark:bg-slate-800/70">
                <div class="mb-3 flex items-center justify-between gap-3 max-sm:items-start max-sm:flex-col">
                    <div class="text-base font-bold text-slate-900 dark:text-slate-100">
                        {{ trim(($person->first_name ?? '') . ' ' . ($person->surname ?? '')) ?: 'Unnamed person' }}
                    </div>
                    <span class="inline-flex items-center rounded-full bg-[#fce300]/20 px-2 py-1 text-[0.68rem] font-bold uppercase tracking-wide text-amber-800">
                        {{ $role }}
                    </span>
                </div>

                <dl class="grid gap-2 text-sm text-slate-700 dark:text-slate-300">
                    @if($person->id_number)
                        <div class="grid grid-cols-[90px_1fr] items-start gap-2 max-sm:grid-cols-1 max-sm:gap-0.5">
                            <dt class="font-semibold text-slate-500 dark:text-slate-400">ID Number</dt>
                            <dd class="m-0 font-medium">{{ $person->id_number }}</dd>
                        </div>
                    @endif
                    @if($person->gender)
                        <div class="grid grid-cols-[90px_1fr] items-start gap-2 max-sm:grid-cols-1 max-sm:gap-0.5">
                            <dt class="font-semibold text-slate-500 dark:text-slate-400">Gender</dt>
                            <dd class="m-0 font-medium">{{ $person->gender }}</dd>
                        </div>
                    @endif
                    @if($person->phone_number)
                        <div class="grid grid-cols-[90px_1fr] items-start gap-2 max-sm:grid-cols-1 max-sm:gap-0.5">
                            <dt class="font-semibold text-slate-500 dark:text-slate-400">Phone</dt>
                            <dd class="m-0 font-medium">{{ $person->phone_number }}</dd>
                        </div>
                    @endif
                    @if($person->email)
                        <div class="grid grid-cols-[90px_1fr] items-start gap-2 max-sm:grid-cols-1 max-sm:gap-0.5">
                            <dt class="font-semibold text-slate-500 dark:text-slate-400">Email</dt>
                            <dd class="m-0 font-medium">{{ $person->email }}</dd>
                        </div>
                    @endif
                    @if($person->address)
                        <div class="grid grid-cols-[90px_1fr] items-start gap-2 max-sm:grid-cols-1 max-sm:gap-0.5">
                            <dt class="font-semibold text-slate-500 dark:text-slate-400">Address</dt>
                            <dd class="m-0 font-medium">{{ $person->address }}</dd>
                        </div>
                    @endif
                </dl>

                @if($pivot && $pivot->notes)
                    <div class="mt-3 border-t border-slate-200/70 pt-3 dark:border-slate-700">
                        <div class="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Notes</div>
                        <p class="m-0 text-sm leading-relaxed text-slate-700 dark:text-slate-300">{{ $pivot->notes }}</p>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
