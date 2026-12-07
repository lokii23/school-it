@extends('layouts.portal')

@section('title', 'Graduates')

@section('content')
@php
    $inputBase = 'w-full rounded-xl border-0 bg-white px-4 py-3 text-slate-900 shadow-sm ring-1 ring-slate-200 placeholder:text-slate-400 focus:ring-2 focus:ring-[#0a1f55]';
    $selectBase = 'rounded-xl border-0 bg-white py-2.5 pl-4 pr-9 text-sm shadow-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-[#0a1f55]';
    $filtered  = request()->hasAny(['q', 'batch']);
@endphp

<div x-data="{
        open: {{ old('_form') === 'graduate' ? 'true' : 'false' }},
        mode: {{ Js::from(old('mode', 'section')) }},
        section: {{ Js::from((string) old('section_id', '')) }},
        counts: {{ Js::from((object) $sections->mapWithKeys(fn ($s) => [(string) $s['id'] => $s['count']])->all()) }},
        pool: {{ Js::from($pool) }},
        q: '',
        sel: {{ Js::from(array_map('strval', (array) old('student_ids', []))) }},
        label: {{ Js::from(old('label', 'Class of ' . now()->year)) }},
        on: {{ Js::from(old('graduated_on', now()->toDateString())) }},

        get shown() { const s = this.q.trim().toLowerCase(); return this.pool.filter(p => !s || p.search.includes(s)).slice(0, 200); },
        get n() { return this.mode === 'section' ? (this.counts[this.section] || 0) : this.sel.length; },
        get ready() { return this.n > 0 && this.label.trim() !== ''; },
        get msg() { return 'Graduate ' + this.n + (this.n === 1 ? ' student' : ' students') + '? Their accounts will be closed, so they cannot sign in. You can mark them active again at any time.'; },
        toggleShown() {
            const ids = this.shown.map(p => p.id), all = ids.every(i => this.sel.includes(i));
            this.sel = all ? this.sel.filter(i => !ids.includes(i)) : [...new Set([...this.sel, ...ids])];
        },
     }">

    {{-- Summary --}}
    <div class="mb-5 grid gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border-t-4 border-[#0a1f55] bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <p class="text-sm text-slate-500">Graduates</p>
            <p class="mt-1 text-3xl font-bold text-[#0a1f55]">{{ $total }}</p>
        </div>
        <div class="rounded-2xl border-t-4 border-[#f6c945] bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <p class="text-sm text-slate-500">Groups</p>
            <p class="mt-1 text-3xl font-bold text-[#0a1f55]">{{ $batches->count() }}</p>
        </div>
        <div class="rounded-2xl border-t-4 border-[#7a1230] bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <p class="text-sm text-slate-500">Graduated in {{ now()->year }}</p>
            <p class="mt-1 text-3xl font-bold text-[#7a1230]">{{ $thisYear }}</p>
        </div>
    </div>

    <p class="mb-5 rounded-xl bg-white px-5 py-3 text-sm text-slate-500 shadow-sm ring-1 ring-slate-200/70">
        🔒 Graduated accounts are <strong class="text-[#0a1f55]">closed</strong>: they cannot sign in and they no longer appear in class lists.
        Their grades, exam results and posts are kept. Use <strong>Mark active again</strong> to undo it.
    </p>

    {{-- Toolbar --}}
    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <form method="GET" class="flex flex-1 flex-col gap-3 sm:flex-row">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Search name, email or student ID…"
                   class="w-full rounded-xl border-0 bg-white px-4 py-2.5 text-sm shadow-sm ring-1 ring-slate-200 placeholder:text-slate-400 focus:ring-2 focus:ring-[#0a1f55] sm:max-w-xs">

            <select name="batch" onchange="this.form.submit()" class="{{ $selectBase }}">
                <option value="">All groups</option>
                @foreach ($batches as $b) <option value="{{ $b }}" @selected(request('batch') === $b)>{{ $b }}</option> @endforeach
            </select>

            <button class="rounded-xl bg-[#0a1f55] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#12307f]">Filter</button>
            @if ($filtered) <a href="{{ route('graduates.index') }}" class="self-center text-sm font-medium text-[#7a1230] hover:underline">Clear</a> @endif
        </form>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('graduates.export', request()->query()) }}"
               class="inline-flex items-center justify-center rounded-xl bg-white px-5 py-2.5 text-sm font-semibold text-[#0a1f55] shadow-sm ring-1 ring-slate-200 transition hover:bg-slate-50">⬇ Export CSV</a>

            <button type="button" @click="open = true"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#7a1230] px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-[#7a1230]/20 transition hover:bg-[#5a0c22]">
                🎓 Graduate students
            </button>
        </div>
    </div>

    {{-- Graduates --}}
    @if ($graduates->isEmpty())
        <div class="flex flex-col items-center justify-center rounded-2xl bg-white px-6 py-20 text-center shadow-sm ring-1 ring-slate-200/70">
            <div class="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-[#f6c945]/25 text-3xl">🎓</div>
            <p class="text-lg font-semibold text-[#0a1f55]">{{ $filtered ? 'No graduates match your search.' : 'No graduates yet.' }}</p>
            <p class="mt-1 max-w-sm text-sm text-slate-400">
                {{ $filtered ? 'Try clearing the filters.' : 'When students graduate, close their accounts here. Their records stay.' }}
            </p>
        </div>
    @else
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b-2 border-[#f6c945] bg-[#0a1f55] text-xs uppercase tracking-wider text-white">
                        <tr>
                            <th class="px-6 py-3.5 font-semibold">Student</th>
                            <th class="px-4 py-3.5 font-semibold">Student ID</th>
                            <th class="px-4 py-3.5 font-semibold">Last section</th>
                            <th class="px-4 py-3.5 font-semibold">Group</th>
                            <th class="px-4 py-3.5 font-semibold">Graduated</th>
                            <th class="px-6 py-3.5 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-100">
                        @foreach ($graduates as $g)
                            @php
                                $d    = $g->graduation_data ?? [];
                                $last = ! empty($d['irregular']) ? 'Irregular' : ($d['section'] ?? '—');
                                $back = ! empty($d['irregular']) ? 'their irregular subjects' : (! empty($d['section']) ? $d['section'] : 'no section');
                            @endphp
                            <tr class="transition hover:bg-[#fbf8f1]">
                                <td class="px-6 py-3">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :user="$g" size="h-9 w-9" text="text-xs" />
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-[#0a1f55]">{{ $g->list_name }}</p>
                                            <p class="truncate text-xs text-slate-400">{{ $g->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $g->student_number ?: '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $last }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-[#f6c945]/30 px-3 py-1 text-xs font-semibold text-[#7a5a00]">{{ $g->graduation_label ?: '—' }}</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $g->graduated_at?->format('M d, Y') ?? '—' }}</td>
                                <td class="px-6 py-3">
                                    <div class="flex flex-wrap justify-end gap-2 text-xs font-semibold">
                                        <a href="{{ route('grades.report', $g) }}" target="_blank"
                                           class="rounded-lg bg-[#0a1f55]/10 px-3.5 py-1.5 text-[#0a1f55] transition hover:bg-[#0a1f55] hover:text-white">Report card</a>

                                        <form method="POST" action="{{ route('graduates.restore', $g) }}"
                                              data-confirm="Mark {{ $g->name }} as active again? They will be able to sign in, and go back to {{ $back }}."
                                              data-confirm-text="Mark active" data-confirm-tone="info">
                                            @csrf
                                            <button class="rounded-lg bg-[#7a1230]/10 px-3.5 py-1.5 text-[#7a1230] transition hover:bg-[#7a1230] hover:text-white">Mark active again</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-6">{{ $graduates->links() }}</div>
    @endif

    {{-- ============ MODAL: graduate students ============ --}}
    <div x-show="open" x-transition.opacity style="display:none"
         class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-[#071640]/70 p-4 sm:items-center" @keydown.escape.window="open = false">
        <div @click.outside="open = false" class="my-8 w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b-2 border-[#f6c945] bg-[#0a1f55] px-6 py-4 text-white">
                <div>
                    <h2 class="text-lg font-semibold">Graduate students</h2>
                    <p class="text-xs text-slate-300">Their accounts will be closed. Records are kept.</p>
                </div>
                <button type="button" @click="open = false" class="text-white/70 hover:text-white">✕</button>
            </div>

            <form method="POST" action="{{ route('graduates.store') }}" class="space-y-5 p-6"
                  :data-confirm="msg" data-confirm-tone="warn" data-confirm-text="Yes, graduate">
                @csrf
                <input type="hidden" name="_form" value="graduate">
                <input type="hidden" name="mode" :value="mode">
                <input type="hidden" name="section_id" :value="section" :disabled="mode !== 'section'">
                <template x-for="i in (mode === 'students' ? sel : [])" :key="i"><input type="hidden" name="student_ids[]" :value="i"></template>

                @if (old('_form') === 'graduate' && $errors->any())
                    <div class="rounded-xl border-l-4 border-[#7a1230] bg-[#7a1230]/5 px-4 py-3 text-sm text-[#7a1230]">
                        {{ collect($errors->all())->unique()->first() }}
                    </div>
                @endif

                {{-- Who --}}
                <div class="flex gap-2">
                    <button type="button" @click="mode = 'section'"
                            :class="mode === 'section' ? 'bg-[#0a1f55] text-white shadow' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'"
                            class="rounded-full px-4 py-1.5 text-sm font-semibold transition">A whole section</button>
                    <button type="button" @click="mode = 'students'"
                            :class="mode === 'students' ? 'bg-[#0a1f55] text-white shadow' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'"
                            class="rounded-full px-4 py-1.5 text-sm font-semibold transition">Pick students</button>
                </div>

                <div x-show="mode === 'section'">
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Section</label>
                    <select x-model="section" class="{{ $inputBase }}">
                        <option value="">— Choose section —</option>
                        @foreach ($sections as $s)
                            <option value="{{ $s['id'] }}" @disabled($s['count'] === 0)>{{ $s['name'] }} · {{ $s['count'] }} {{ Str::plural('student', $s['count']) }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1.5 text-xs text-slate-400">Irregular students are not part of a section. Pick them under “Pick students”.</p>
                </div>

                <div x-show="mode === 'students'" style="display:none" class="space-y-2">
                    <input type="text" x-model="q" placeholder="Search name, email or student ID…" autocomplete="off" class="{{ $inputBase }}">

                    <div class="flex items-center justify-between text-xs">
                        <button type="button" @click="toggleShown()" class="font-semibold text-[#7a1230] hover:underline">Select / unselect all shown</button>
                        <span class="text-slate-400"><span x-text="sel.length"></span> selected</span>
                    </div>

                    <ul class="max-h-60 space-y-1.5 overflow-y-auto pr-1">
                        <template x-for="p in shown" :key="p.id">
                            <li>
                                <label class="flex cursor-pointer items-center gap-3 rounded-xl p-2.5 ring-1 ring-slate-200 transition hover:bg-[#fbf8f1] has-[:checked]:bg-[#f6c945]/20 has-[:checked]:ring-[#f6c945]">
                                    <input type="checkbox" :value="p.id" x-model="sel" class="h-4 w-4 rounded border-slate-300 text-[#7a1230] focus:ring-[#7a1230]">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-semibold text-[#0a1f55]" x-text="p.name"></span>
                                        <span class="block text-xs text-slate-400" x-text="(p.number ? p.number + ' · ' : '') + p.where"></span>
                                    </span>
                                </label>
                            </li>
                        </template>
                        <li x-show="shown.length === 0" class="rounded-xl bg-[#fbf8f1] px-4 py-6 text-center text-sm text-slate-400">No active student matches.</li>
                    </ul>
                </div>

                {{-- Group and date --}}
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-slate-700">Group name</label>
                        <input type="text" name="label" x-model="label" list="batch-list" required maxlength="60" placeholder="e.g. Class of 2026" class="{{ $inputBase }}">
                        <datalist id="batch-list">@foreach ($batches as $b) <option value="{{ $b }}"> @endforeach</datalist>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-slate-700">Graduation date</label>
                        <input type="date" name="graduated_on" x-model="on" max="{{ now()->toDateString() }}" class="{{ $inputBase }}">
                    </div>
                </div>

                <p class="rounded-xl bg-[#fbf8f1] px-4 py-3 text-xs text-slate-600">
                    <strong x-text="n"></strong> <span x-text="n === 1 ? 'student' : 'students'"></span> will graduate.
                    They are signed out right away and cannot sign in again unless you mark them active.
                </p>

                <div class="flex justify-end gap-3 pt-1">
                    <button type="button" @click="open = false" class="rounded-xl px-5 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                    <button type="submit" :disabled="!ready"
                            class="rounded-xl bg-[#7a1230] px-6 py-2.5 text-sm font-semibold text-white shadow-lg shadow-[#7a1230]/20 transition hover:bg-[#5a0c22] disabled:opacity-50">Graduate</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection