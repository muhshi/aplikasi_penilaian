<x-filament-panels::page>
    @php
        $summary = $this->summary;
        $availableYears = $this->availableYears;
        $availablePeriods = $this->availablePeriods;
        $filteredRows = $this->filteredRows;
        $isSuperAdmin = auth()->user()?->hasRole('super_admin') ?? false;
        $availablePenilais = $isSuperAdmin ? $this->availablePenilais : [];
        $hasActiveFilter = trim($search) !== '' || $onlyUnrated;
        $progressPercent = min(100, max(0, (float) ($summary['percent'] ?? 0)));
    @endphp

    <div class="space-y-5">
        {{-- 1. Top Control Bar --}}
        <section
            aria-label="Filter periode dan pencarian pegawai"
            class="bps-matrix-card p-4"
        >
            <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                    {{-- Back to Index --}}
                    <a
                        href="{{ \App\Filament\Resources\NilaiPegawais\NilaiPegawaiResource::getUrl('index') }}"
                        class="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-xs transition-colors duration-150 hover:bg-slate-50 hover:text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        <x-heroicon-m-arrow-left class="h-4 w-4 shrink-0" />
                        <span>Kembali</span>
                    </a>

                    {{-- Tahun Select --}}
                    <div class="flex items-center gap-2">
                        <label
                            for="input-cepat-tahun"
                            class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                        >
                            Tahun
                        </label>
                        <select
                            id="input-cepat-tahun"
                            wire:model.live="tahun"
                            class="min-h-10 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-xs transition-colors duration-150 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 bps-tabular"
                        >
                            @foreach ($availableYears as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Periode Select --}}
                    <div class="flex items-center gap-2">
                        <label
                            for="input-cepat-bulan"
                            class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                        >
                            Periode
                        </label>
                        <select
                            id="input-cepat-bulan"
                            wire:model.live="bulan"
                            class="min-h-10 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-xs transition-colors duration-150 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                        >
                            @foreach ($availablePeriods as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Penilai Select (Super Admin Only) --}}
                    @if ($isSuperAdmin)
                        <div class="flex items-center gap-2">
                            <label
                                for="input-cepat-penilai"
                                class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                            >
                                Penilai
                            </label>
                            <select
                                id="input-cepat-penilai"
                                wire:model.live="penilaiId"
                                class="min-h-10 max-w-xs rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-xs transition-colors duration-150 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                            >
                                @foreach ($availablePenilais as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                    {{-- Search Input --}}
                    <div class="relative flex-1 sm:min-w-60 sm:max-w-xs">
                        <label for="input-cepat-search" class="sr-only">Cari nama atau NIP pegawai</label>
                        <x-heroicon-m-magnifying-glass
                            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                        />
                        <input
                            id="input-cepat-search"
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Cari nama atau NIP pegawai..."
                            class="min-h-10 w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 shadow-xs transition-colors duration-150 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-500"
                        />
                    </div>

                    {{-- Only Unrated Toggle --}}
                    <label
                        for="input-cepat-only-unrated"
                        class="inline-flex min-h-10 cursor-pointer select-none items-center gap-2.5 rounded-lg border px-3 py-2 text-sm font-medium transition-colors duration-150 {{ $onlyUnrated ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200' : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200 dark:hover:bg-slate-800' }}"
                    >
                        <input
                            id="input-cepat-only-unrated"
                            type="checkbox"
                            wire:model.live="onlyUnrated"
                            class="h-4 w-4 rounded border-slate-300 text-sky-700 focus:ring-sky-600 dark:border-slate-600 dark:bg-slate-900"
                        />
                        <span>Hanya Belum Dinilai</span>
                    </label>

                    <span
                        wire:loading.flex
                        wire:target="tahun,bulan,penilaiId,search,onlyUnrated"
                        class="hidden items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400"
                    >
                        <x-filament::loading-indicator class="h-4 w-4" />
                        Memuat...
                    </span>
                </div>
            </div>
        </section>

        {{-- 2. Progress & Quick Actions Bar --}}
        <section
            aria-label="Progres penilaian dan aksi cepat"
            class="bps-matrix-card border-t-[3px] border-t-[#005596] p-4 dark:border-t-sky-500"
        >
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                {{-- Progress Indicator --}}
                <div class="min-w-0 flex-1 lg:max-w-md">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Progres Penilaian — {{ $bulan }} {{ $tahun }}
                        </p>
                        <p class="text-sm font-bold text-slate-900 dark:text-white bps-tabular">
                            {{ number_format($summary['rated']) }} / {{ number_format($summary['total']) }} Pegawai Dinilai
                            <span class="font-semibold text-[#005596] dark:text-sky-400">
                                ({{ number_format($progressPercent, 1, ',', '.') }}%)
                            </span>
                        </p>
                    </div>
                    <div
                        class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
                        role="progressbar"
                        aria-valuenow="{{ $progressPercent }}"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div
                            class="h-full rounded-full bg-[#6cbe45] transition-[width] duration-300 ease-out dark:bg-emerald-500"
                            style="width: {{ $progressPercent }}%"
                        ></div>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400 bps-tabular">
                        {{ number_format($summary['unrated']) }} pegawai belum tersimpan. Gunakan tombol Tab atau Enter untuk berpindah sel seperti spreadsheet.
                    </p>
                </div>

                {{-- Quick Action Controls --}}
                <div class="flex flex-wrap items-center gap-2.5">
                    {{-- Copy Previous Period --}}
                    <button
                        type="button"
                        wire:click="copyFromPreviousPeriod"
                        wire:loading.attr="disabled"
                        wire:target="copyFromPreviousPeriod"
                        class="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-xs transition-colors duration-150 hover:bg-slate-50 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        <x-heroicon-m-document-duplicate class="h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
                        <span>Salin Periode Lalu</span>
                    </button>

                    {{-- Default Score + Fill Empty --}}
                    <div class="inline-flex items-center overflow-hidden rounded-lg border border-slate-300 bg-white shadow-xs dark:border-slate-700 dark:bg-slate-900">
                        <label for="input-cepat-default-score" class="sr-only">Nilai default untuk baris kosong</label>
                        <input
                            id="input-cepat-default-score"
                            type="number"
                            min="0"
                            max="100"
                            wire:model="defaultScore"
                            class="min-h-10 w-16 border-0 bg-transparent px-2.5 py-2 text-center text-xs font-semibold text-slate-900 focus:outline-none focus:ring-0 dark:text-slate-100 bps-tabular"
                        />
                        <button
                            type="button"
                            wire:click="applyDefaultScores"
                            wire:loading.attr="disabled"
                            wire:target="applyDefaultScores"
                            class="inline-flex min-h-10 items-center justify-center gap-1.5 border-l border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 transition-colors duration-150 hover:bg-slate-100 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                        >
                            <x-heroicon-m-bolt class="h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                            <span>Isi Kosong</span>
                        </button>
                    </div>

                    {{-- Download Excel Template --}}
                    <a
                        href="{{ route('download.template.nilai_pegawai', ['tahun' => $tahun, 'bulan' => $bulan]) }}"
                        class="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800 shadow-xs transition-colors duration-150 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-300 dark:hover:bg-emerald-500/25"
                    >
                        <x-heroicon-m-arrow-down-tray class="h-4 w-4 shrink-0" />
                        <span>Download Template</span>
                    </a>

                    {{-- Save All Primary CTA --}}
                    <button
                        type="button"
                        wire:click="saveAll"
                        wire:loading.attr="disabled"
                        wire:target="saveAll"
                        class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-[#005596] px-4 py-2 text-sm font-semibold text-white shadow-xs transition-[background-color,transform] duration-150 ease-out hover:bg-[#004478] active:scale-[0.98] focus:outline-none focus:ring-2 focus:ring-sky-500/40 disabled:opacity-60 dark:bg-sky-600 dark:hover:bg-sky-500"
                    >
                        <x-filament::loading-indicator
                            wire:loading
                            wire:target="saveAll"
                            class="h-4 w-4"
                        />
                        <x-heroicon-m-check
                            wire:loading.remove
                            wire:target="saveAll"
                            class="h-4 w-4 shrink-0"
                        />
                        <span>Simpan Semua</span>
                    </button>
                </div>
            </div>
        </section>

        {{-- 3. Interactive Spreadsheet Grid --}}
        <section
            aria-label="Tabel input cepat nilai pegawai"
            class="bps-matrix-card"
        >
            <div class="flex flex-col gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-sm font-bold tracking-tight text-slate-900 dark:text-white">
                        Lembar Input Penilaian — {{ $bulan }} {{ $tahun }}
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400 bps-tabular">
                        Menampilkan {{ number_format(count($filteredRows)) }} dari {{ number_format($summary['total']) }} pegawai aktif. Nilai 0–100 dihitung otomatis tanpa jeda.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600 dark:text-slate-300">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        <span>Sangat Baik (&ge;90)</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-sky-500"></span>
                        <span>Baik (&ge;75)</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                        <span>Cukup (&ge;60)</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-rose-500"></span>
                        <span>Kurang (&lt;60)</span>
                    </span>
                </div>
            </div>

            <div class="bps-matrix-scroll">
                <table class="bps-matrix-table">
                    <thead>
                        <tr>
                            <th scope="col" class="bps-sticky-no">No</th>
                            <th scope="col" class="bps-sticky-name">Pegawai</th>
                            <th scope="col" class="w-32">Kualitas (0–100)</th>
                            <th scope="col" class="w-32">Kuantitas (0–100)</th>
                            <th scope="col" class="w-32">Perilaku (0–100)</th>
                            <th scope="col" class="w-28">Nilai Akhir</th>
                            <th scope="col" class="w-36">Predikat</th>
                            <th scope="col" class="w-28">Status</th>
                            <th scope="col" class="w-24">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($filteredRows as $uid => $row)
                            @php
                                $rowError = $errors->first("rows.{$uid}");
                                $isSaved = (bool) ($row['saved'] ?? false);
                            @endphp
                            <tr
                                wire:key="input-cepat-row-{{ $tahun }}-{{ \Illuminate\Support\Str::slug($bulan) }}-{{ $penilaiId }}-{{ $uid }}"
                                x-data="{
                                    k1: @js((string) ($row['kualitas'] ?? '')),
                                    k2: @js((string) ($row['kuantitas'] ?? '')),
                                    p: @js((string) ($row['perilaku'] ?? '')),
                                    init() {
                                        this.$watch('$wire.rows[{{ $uid }}]?.kualitas', (v) => {
                                            if (v !== undefined) this.k1 = String(v ?? '');
                                        });
                                        this.$watch('$wire.rows[{{ $uid }}]?.kuantitas', (v) => {
                                            if (v !== undefined) this.k2 = String(v ?? '');
                                        });
                                        this.$watch('$wire.rows[{{ $uid }}]?.perilaku', (v) => {
                                            if (v !== undefined) this.p = String(v ?? '');
                                        });
                                    },
                                    parseScore(val) {
                                        if (val === '' || val === null || val === undefined) return null;
                                        const n = Number(String(val).replace(',', '.').trim());
                                        return Number.isFinite(n) && n >= 0 && n <= 100 ? n : null;
                                    },
                                    isOutOfRange(val) {
                                        if (val === '' || val === null || val === undefined) return false;
                                        return this.parseScore(val) === null;
                                    },
                                    get avg() {
                                        const a = this.parseScore(this.k1);
                                        const b = this.parseScore(this.k2);
                                        const c = this.parseScore(this.p);
                                        if (a === null || b === null || c === null) return null;
                                        return (a + b + c) / 3;
                                    },
                                    get nilaiAkhir() {
                                        return this.avg === null ? '-' : this.avg.toFixed(2);
                                    },
                                    get predikat() {
                                        if (this.avg === null) return '-';
                                        if (this.avg >= 90) return 'Sangat Baik';
                                        if (this.avg >= 75) return 'Baik';
                                        if (this.avg >= 60) return 'Cukup';
                                        return 'Kurang';
                                    },
                                    get predikatClass() {
                                        if (this.avg === null) return 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400';
                                        if (this.avg >= 90) return 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-400/25';
                                        if (this.avg >= 75) return 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20 dark:bg-sky-500/15 dark:text-sky-300 dark:ring-sky-400/25';
                                        if (this.avg >= 60) return 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-400/25';
                                        return 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20 dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-400/25';
                                    },
                                    focusAdjacent(el, col, dir) {
                                        const tr = el.closest('tr');
                                        const targetRow = dir < 0 ? tr?.previousElementSibling : tr?.nextElementSibling;
                                        if (!targetRow) return;
                                        const nextInput = targetRow.querySelector('input[data-col=\'' + col + '\']');
                                        if (nextInput) {
                                            nextInput.focus();
                                            nextInput.select();
                                        }
                                    }
                                }"
                            >
                                <td class="bps-sticky-no bps-tabular text-slate-500 dark:text-slate-400">
                                    {{ $loop->iteration }}
                                </td>

                                <td class="bps-sticky-name">
                                    <div class="max-w-[16rem] truncate font-semibold text-slate-900 dark:text-slate-100" title="{{ $row['name'] }}">
                                        {{ $row['name'] }}
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                                        @if (! empty($row['nip']))
                                            <span class="bps-tabular">{{ $row['nip'] }}</span>
                                        @endif
                                        @if (! empty($row['nip']) && ! empty($row['jabatan']))
                                            <span aria-hidden="true">&middot;</span>
                                        @endif
                                        @if (! empty($row['jabatan']))
                                            <span class="max-w-[10rem] truncate" title="{{ $row['jabatan'] }}">{{ $row['jabatan'] }}</span>
                                        @endif
                                    </div>
                                    @if ($rowError)
                                        <p class="mt-1 whitespace-normal text-[11px] font-medium text-rose-600 dark:text-rose-400">
                                            {{ $rowError }}
                                        </p>
                                    @endif
                                </td>

                                {{-- Kualitas --}}
                                <td class="text-center">
                                    <input
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        max="100"
                                        step="any"
                                        data-col="kualitas"
                                        aria-label="Nilai Kualitas {{ $row['name'] }}"
                                        wire:model="rows.{{ $uid }}.kualitas"
                                        x-on:input="k1 = $event.target.value"
                                        @keydown.enter.prevent="focusAdjacent($el, 'kualitas', $event.shiftKey ? -1 : 1)"
                                        :class="isOutOfRange(k1)
                                            ? 'border-rose-500 bg-rose-50/70 text-rose-700 focus:border-rose-600 focus:ring-rose-500/25 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-300'
                                            : 'border-slate-300 bg-white text-slate-900 focus:border-sky-600 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'"
                                        class="h-9 w-24 rounded-lg border px-2.5 text-center text-sm font-semibold shadow-2xs transition-colors duration-150 focus:outline-none focus:ring-2 bps-tabular"
                                        placeholder="0-100"
                                    />
                                </td>

                                {{-- Kuantitas --}}
                                <td class="text-center">
                                    <input
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        max="100"
                                        step="any"
                                        data-col="kuantitas"
                                        aria-label="Nilai Kuantitas {{ $row['name'] }}"
                                        wire:model="rows.{{ $uid }}.kuantitas"
                                        x-on:input="k2 = $event.target.value"
                                        @keydown.enter.prevent="focusAdjacent($el, 'kuantitas', $event.shiftKey ? -1 : 1)"
                                        :class="isOutOfRange(k2)
                                            ? 'border-rose-500 bg-rose-50/70 text-rose-700 focus:border-rose-600 focus:ring-rose-500/25 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-300'
                                            : 'border-slate-300 bg-white text-slate-900 focus:border-sky-600 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'"
                                        class="h-9 w-24 rounded-lg border px-2.5 text-center text-sm font-semibold shadow-2xs transition-colors duration-150 focus:outline-none focus:ring-2 bps-tabular"
                                        placeholder="0-100"
                                    />
                                </td>

                                {{-- Perilaku --}}
                                <td class="text-center">
                                    <input
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        max="100"
                                        step="any"
                                        data-col="perilaku"
                                        aria-label="Nilai Perilaku {{ $row['name'] }}"
                                        wire:model="rows.{{ $uid }}.perilaku"
                                        x-on:input="p = $event.target.value"
                                        @keydown.enter.prevent="focusAdjacent($el, 'perilaku', $event.shiftKey ? -1 : 1)"
                                        :class="isOutOfRange(p)
                                            ? 'border-rose-500 bg-rose-50/70 text-rose-700 focus:border-rose-600 focus:ring-rose-500/25 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-300'
                                            : 'border-slate-300 bg-white text-slate-900 focus:border-sky-600 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'"
                                        class="h-9 w-24 rounded-lg border px-2.5 text-center text-sm font-semibold shadow-2xs transition-colors duration-150 focus:outline-none focus:ring-2 bps-tabular"
                                        placeholder="0-100"
                                    />
                                </td>

                                {{-- Nilai Akhir (0ms Alpine) --}}
                                <td class="text-center">
                                    <span
                                        x-text="nilaiAkhir"
                                        class="text-sm font-bold text-slate-900 dark:text-white bps-tabular"
                                    >
                                        -
                                    </span>
                                </td>

                                {{-- Predikat Badge (0ms Alpine) --}}
                                <td class="text-center">
                                    <span
                                        x-text="predikat"
                                        :class="predikatClass"
                                        class="inline-flex min-w-24 items-center justify-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                    >
                                        -
                                    </span>
                                </td>

                                {{-- Status Saved --}}
                                <td class="text-center">
                                    @if ($isSaved)
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-400/25">
                                            <x-heroicon-s-check-circle class="h-3.5 w-3.5" />
                                            <span>Tersimpan</span>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300/60 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700">
                                            Belum
                                        </span>
                                    @endif
                                </td>

                                {{-- Per-row Save Action --}}
                                <td class="text-center">
                                    <button
                                        type="button"
                                        wire:click="saveRow({{ $uid }})"
                                        wire:loading.attr="disabled"
                                        wire:target="saveRow({{ $uid }})"
                                        title="Simpan nilai {{ $row['name'] }}"
                                        class="inline-flex h-8 items-center justify-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 shadow-2xs transition-colors duration-150 hover:border-sky-500 hover:bg-sky-50 hover:text-[#005596] disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:border-sky-500/60 dark:hover:bg-sky-500/15 dark:hover:text-sky-300"
                                    >
                                        <x-heroicon-m-check class="h-3.5 w-3.5" />
                                        <span>Simpan</span>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-12 text-center">
                                    <div class="mx-auto flex max-w-sm flex-col items-center gap-2 text-slate-500 dark:text-slate-400">
                                        <x-heroicon-o-users class="h-8 w-8 text-slate-400 dark:text-slate-500" />
                                        <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                                            {{ $hasActiveFilter ? 'Tidak ada pegawai yang sesuai filter' : 'Belum ada pegawai aktif untuk dinilai' }}
                                        </p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">
                                            {{ $hasActiveFilter ? 'Ubah kata kunci pencarian atau matikan filter Hanya Belum Dinilai.' : 'Pastikan data master pegawai aktif sudah tersedia pada sistem.' }}
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
