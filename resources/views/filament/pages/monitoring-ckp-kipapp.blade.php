<x-filament-panels::page>
    @php
        $summary = $this->ckpSummary;
        $availableYears = $this->availableYears;
        $hasActiveFilter = trim($search) !== '' || $onlyIncomplete;
        $completionPercent = min(100, max(0, (float) ($summary['rata_kelengkapan_persen'] ?? 0)));
    @endphp

    <div class="space-y-5">
        {{-- 1. Top Control Bar --}}
        <section
            aria-label="Filter dan kontrol monitoring"
            class="bps-matrix-card p-4"
        >
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                    {{-- Year Selector --}}
                    <div class="flex items-center gap-2">
                        <label
                            for="monitoring-tahun"
                            class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                        >
                            Tahun
                        </label>
                        <select
                            id="monitoring-tahun"
                            wire:model.live="tahun"
                            class="min-h-10 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-xs transition-colors duration-150 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 bps-tabular"
                        >
                            @foreach ($availableYears as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Search Input --}}
                    <div class="relative flex-1 sm:min-w-64 sm:max-w-xs">
                        <label for="monitoring-search" class="sr-only">Cari nama atau NIP pegawai</label>
                        <x-heroicon-m-magnifying-glass
                            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                        />
                        <input
                            id="monitoring-search"
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Cari nama atau NIP pegawai..."
                            class="min-h-10 w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 shadow-xs transition-colors duration-150 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-500"
                        />
                    </div>

                    {{-- Only Incomplete Toggle --}}
                    <label
                        for="monitoring-only-incomplete"
                        class="inline-flex min-h-10 cursor-pointer select-none items-center gap-2.5 rounded-lg border px-3 py-2 text-sm font-medium transition-colors duration-150 {{ $onlyIncomplete ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200' : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200 dark:hover:bg-slate-800' }}"
                    >
                        <input
                            id="monitoring-only-incomplete"
                            type="checkbox"
                            wire:model.live="onlyIncomplete"
                            class="h-4 w-4 rounded border-slate-300 text-sky-700 focus:ring-sky-600 dark:border-slate-600 dark:bg-slate-900"
                        />
                        <span>Hanya Belum Lengkap</span>
                    </label>
                </div>

                {{-- Quick Action to CKP KIPAPP Documents --}}
                <div class="flex items-center gap-3">
                    <span
                        wire:loading.flex
                        wire:target="tahun,activeTab,search,onlyIncomplete"
                        class="hidden items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400"
                    >
                        <x-filament::loading-indicator class="h-4 w-4" />
                        Memuat...
                    </span>

                    <a
                        href="{{ $this->getCkpResourceUrl() }}"
                        class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-[#005596] px-4 py-2 text-sm font-semibold text-white shadow-xs transition-[background-color,transform] duration-150 ease-out hover:bg-[#004478] active:scale-[0.98] focus:outline-none focus:ring-2 focus:ring-sky-500/40 dark:bg-sky-600 dark:hover:bg-sky-500"
                    >
                        <x-heroicon-m-document-text class="h-4 w-4 shrink-0" />
                        <span>Dokumen CKP KIPAPP</span>
                    </a>
                </div>
            </div>
        </section>

        {{-- 2. KPI Summary Strip --}}
        <section
            aria-label="Ringkasan kelengkapan CKP tahun {{ $tahun }}"
            class="grid grid-cols-1 gap-4 sm:grid-cols-3"
        >
            {{-- KPI 1: Total Pegawai Aktif --}}
            <div class="bps-matrix-card border-t-[3px] border-t-[#005596] p-4 dark:border-t-sky-500">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Total Pegawai Aktif
                        </p>
                        <p class="mt-1.5 text-2xl font-bold tracking-tight text-slate-900 dark:text-white bps-tabular">
                            {{ number_format($summary['total_pegawai']) }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            Pegawai aktif tercatat pada tahun {{ $tahun }}
                        </p>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-sky-50 text-[#005596] dark:bg-sky-500/15 dark:text-sky-400">
                        <x-heroicon-o-users class="h-5 w-5" />
                    </div>
                </div>
            </div>

            {{-- KPI 2: Pegawai Lengkap CKP --}}
            <div class="bps-matrix-card border-t-[3px] border-t-[#6cbe45] p-4 dark:border-t-emerald-500">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Pegawai Lengkap CKP
                        </p>
                        <p class="mt-1.5 flex items-baseline gap-1.5 text-2xl font-bold tracking-tight text-slate-900 dark:text-white bps-tabular">
                            <span>{{ number_format($summary['lengkap_count']) }}</span>
                            <span class="text-sm font-medium text-slate-400 dark:text-slate-500">
                                / {{ number_format($summary['total_pegawai']) }}
                            </span>
                        </p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400 bps-tabular">
                            {{ number_format($summary['belum_count']) }} pegawai belum melengkapi seluruh periode
                        </p>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                        <x-heroicon-o-check-badge class="h-5 w-5" />
                    </div>
                </div>
            </div>

            {{-- KPI 3: Rata-rata Kelengkapan Periode --}}
            <div class="bps-matrix-card border-t-[3px] border-t-[#f2911b] p-4 dark:border-t-amber-500">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Rata-rata Kelengkapan Periode
                        </p>
                        <p class="mt-1.5 text-2xl font-bold tracking-tight text-slate-900 dark:text-white bps-tabular">
                            {{ number_format($completionPercent, 1, ',', '.') }}%
                        </p>
                        <div
                            class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
                            role="progressbar"
                            aria-valuenow="{{ $completionPercent }}"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        >
                            <div
                                class="h-full rounded-full bg-[#005596] transition-[width] duration-300 ease-out dark:bg-sky-400"
                                style="width: {{ $completionPercent }}%"
                            ></div>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                        <x-heroicon-o-chart-bar-square class="h-5 w-5" />
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. Tab Bar --}}
        <div
            role="tablist"
            aria-label="Kategori monitoring"
            class="inline-flex w-full flex-wrap gap-1.5 rounded-xl border border-slate-200 bg-white p-1.5 shadow-xs dark:border-slate-800 dark:bg-slate-900 sm:w-auto"
        >
            @php
                $tabs = [
                    'ckp' => [
                        'label' => 'Kelengkapan CKP KIPAPP',
                        'icon' => 'heroicon-m-document-check',
                    ],
                    'penilai' => [
                        'label' => 'Penilaian oleh Ketua Tim',
                        'icon' => 'heroicon-m-clipboard-document-check',
                    ],
                    'progres' => [
                        'label' => 'Progres Nilai Pegawai',
                        'icon' => 'heroicon-m-academic-cap',
                    ],
                ];
            @endphp

            @foreach ($tabs as $tabKey => $tabMeta)
                @php $isActive = $activeTab === $tabKey; @endphp
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $isActive ? 'true' : 'false' }}"
                    wire:click="$set('activeTab', '{{ $tabKey }}')"
                    class="inline-flex min-h-10 flex-1 items-center justify-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-[background-color,color,box-shadow] duration-150 ease-out sm:flex-initial {{ $isActive ? 'bg-[#005596] text-white shadow-xs dark:bg-sky-600 dark:text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}"
                >
                    <x-dynamic-component :component="$tabMeta['icon']" class="h-4 w-4 shrink-0" />
                    <span>{{ $tabMeta['label'] }}</span>
                </button>
            @endforeach
        </div>

        {{-- 4. Active Tab Matrix Content (lazy evaluated — inactive tabs run zero queries) --}}
        @if ($activeTab === 'ckp')
            @php
                $periods = $this->periods;
                $rows = $this->monitoringCkpData;
                $totalColspan = count($periods) + 3;
            @endphp

            <section class="bps-matrix-card" aria-label="Matriks Kelengkapan CKP KIPAPP">
                <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-3.5 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-bold tracking-tight text-slate-900 dark:text-white">
                            Matriks Kelengkapan Dokumen CKP KIPAPP — Tahun {{ $tahun }}
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400 bps-tabular">
                            Menampilkan {{ number_format($rows->count()) }} dari {{ number_format($summary['total_pegawai']) }} pegawai aktif pada {{ count($periods) }} periode
                        </p>
                    </div>

                    {{-- Legend --}}
                    <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600 dark:text-slate-300">
                        <span class="inline-flex items-center gap-1.5">
                            <x-heroicon-s-check-circle class="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                            <span>Sudah Unggah</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <x-heroicon-o-x-circle class="h-4 w-4 text-rose-500/80 dark:text-rose-400/80" />
                            <span>Belum Unggah</span>
                        </span>
                    </div>
                </div>

                <div class="bps-matrix-scroll">
                    <table class="bps-matrix-table">
                        <thead>
                            <tr>
                                <th scope="col" class="bps-sticky-no">No</th>
                                <th scope="col" class="bps-sticky-name">Nama Pegawai</th>
                                @foreach ($periods as $period)
                                    <th scope="col">{{ $period }}</th>
                                @endforeach
                                <th scope="col">Progres</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($rows->isEmpty())
                                <tr>
                                    <td colspan="{{ $totalColspan }}" class="py-12 text-center">
                                        <div class="mx-auto flex max-w-sm flex-col items-center gap-2 text-slate-500 dark:text-slate-400">
                                            <x-heroicon-o-document-magnifying-glass class="h-8 w-8 text-slate-400 dark:text-slate-500" />
                                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                                                {{ $hasActiveFilter ? 'Tidak ada pegawai yang sesuai filter' : 'Belum ada data pegawai aktif' }}
                                            </p>
                                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                                {{ $hasActiveFilter ? 'Ubah kata kunci pencarian atau matikan filter Hanya Belum Lengkap.' : 'Data pegawai aktif akan tampil otomatis setelah sinkronisasi atau input master pegawai.' }}
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            @else
                                @foreach ($rows as $index => $row)
                                    <tr>
                                        <td class="bps-sticky-no bps-tabular text-slate-500 dark:text-slate-400">
                                            {{ $index + 1 }}
                                        </td>
                                        <td class="bps-sticky-name">
                                            <div class="max-w-[16rem] truncate font-medium text-slate-900 dark:text-slate-100" title="{{ $row['name'] }}">
                                                {{ $row['name'] }}
                                            </div>
                                            @if (! empty($row['nip']))
                                                <div class="truncate text-[11px] text-slate-500 dark:text-slate-400 bps-tabular">
                                                    {{ $row['nip'] }}
                                                </div>
                                            @endif
                                        </td>
                                        @foreach ($periods as $period)
                                            @php $uploaded = (bool) ($row['status'][$period] ?? false); @endphp
                                            <td
                                                class="text-center"
                                                title="{{ $row['name'] }} — {{ $period }}: {{ $uploaded ? 'Sudah mengunggah CKP' : 'Belum mengunggah CKP' }}"
                                            >
                                                @if ($uploaded)
                                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                                                        <x-heroicon-s-check-circle class="h-4 w-4" />
                                                    </span>
                                                @else
                                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-rose-50/70 text-rose-500/80 dark:bg-rose-500/10 dark:text-rose-400/80">
                                                        <x-heroicon-o-x-circle class="h-4 w-4" />
                                                    </span>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="text-center bps-tabular">
                                            @if ($row['is_complete'])
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30">
                                                    {{ $row['completed_count'] }}/{{ $row['total_periods'] }}
                                                </span>
                                            @elseif ($row['completed_count'] > 0)
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30">
                                                    {{ $row['completed_count'] }}/{{ $row['total_periods'] }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-500/15 dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                                                    0/{{ $row['total_periods'] }}
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                        </tbody>
                        @if ($summary['total_pegawai'] > 0 && count($periods) > 0)
                            <tfoot>
                                <tr>
                                    <td class="bps-sticky-no text-center text-slate-500 dark:text-slate-400">—</td>
                                    <td class="bps-sticky-name text-slate-700 dark:text-slate-200">
                                        Kelengkapan per Periode
                                    </td>
                                    @foreach ($periods as $period)
                                        @php
                                            $count = $summary['per_period_counts'][$period] ?? 0;
                                            $pct = $summary['per_period_percentages'][$period] ?? 0;
                                        @endphp
                                        <td class="text-center bps-tabular">
                                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100">
                                                {{ $count }}/{{ $summary['total_pegawai'] }}
                                            </div>
                                            <div class="text-[11px] font-medium {{ $pct >= 100 ? 'text-emerald-600 dark:text-emerald-400' : ($pct > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400') }}">
                                                {{ number_format($pct, 0) }}%
                                            </div>
                                        </td>
                                    @endforeach
                                    <td class="text-center bps-tabular">
                                        <div class="text-xs font-bold text-[#005596] dark:text-sky-400">
                                            {{ number_format($completionPercent, 1, ',', '.') }}%
                                        </div>
                                        <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                            Rata-rata
                                        </div>
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </section>
        @elseif ($activeTab === 'penilai')
            @php
                $periods = $this->nonAnnualPeriods;
                $rows = $this->monitoringNilaiData;
                $totalColspan = count($periods) + 3;
                $rowTotal = $rows->count();
            @endphp

            <section class="bps-matrix-card" aria-label="Matriks Penilaian oleh Ketua Tim">
                <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-3.5 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-bold tracking-tight text-slate-900 dark:text-white">
                            Monitoring Penilaian oleh Ketua Tim — Tahun {{ $tahun }}
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400 bps-tabular">
                            Menampilkan {{ number_format($rowTotal) }} ketua tim aktif pada {{ count($periods) }} periode penilaian
                        </p>
                    </div>

                    {{-- Legend --}}
                    <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600 dark:text-slate-300">
                        <span class="inline-flex items-center gap-1.5">
                            <x-heroicon-s-check-circle class="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                            <span>Selesai</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="inline-block rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300">
                                n/m
                            </span>
                            <span>Sebagian</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <x-heroicon-o-x-circle class="h-4 w-4 text-rose-500/80 dark:text-rose-400/80" />
                            <span>Belum</span>
                        </span>
                    </div>
                </div>

                <div class="bps-matrix-scroll">
                    <table class="bps-matrix-table">
                        <thead>
                            <tr>
                                <th scope="col" class="bps-sticky-no">No</th>
                                <th scope="col" class="bps-sticky-name">Nama Ketua Tim</th>
                                @foreach ($periods as $period)
                                    <th scope="col">{{ $period }}</th>
                                @endforeach
                                <th scope="col">Progres</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($rows->isEmpty())
                                <tr>
                                    <td colspan="{{ $totalColspan }}" class="py-12 text-center">
                                        <div class="mx-auto flex max-w-sm flex-col items-center gap-2 text-slate-500 dark:text-slate-400">
                                            <x-heroicon-o-clipboard-document-list class="h-8 w-8 text-slate-400 dark:text-slate-500" />
                                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                                                {{ $hasActiveFilter ? 'Tidak ada ketua tim yang sesuai filter' : 'Belum ada data ketua tim aktif' }}
                                            </p>
                                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                                {{ $hasActiveFilter ? 'Ubah kata kunci pencarian atau matikan filter Hanya Belum Lengkap.' : 'Tetapkan role ketua_tim pada pengguna aktif untuk memantau progres penilaian.' }}
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            @else
                                @foreach ($rows as $index => $row)
                                    <tr>
                                        <td class="bps-sticky-no bps-tabular text-slate-500 dark:text-slate-400">
                                            {{ $index + 1 }}
                                        </td>
                                        <td class="bps-sticky-name">
                                            <div class="max-w-[16rem] truncate font-medium text-slate-900 dark:text-slate-100" title="{{ $row['name'] }}">
                                                {{ $row['name'] }}
                                            </div>
                                            @if (! empty($row['nip']))
                                                <div class="truncate text-[11px] text-slate-500 dark:text-slate-400 bps-tabular">
                                                    {{ $row['nip'] }}
                                                </div>
                                            @endif
                                        </td>
                                        @foreach ($periods as $period)
                                            @php
                                                $cell = $row['status'][$period] ?? ['sudah' => 0, 'total' => 0, 'selesai' => false];
                                            @endphp
                                            <td
                                                class="text-center bps-tabular"
                                                title="{{ $row['name'] }} — {{ $period }}: {{ $cell['sudah'] }}/{{ $cell['total'] }} pegawai dinilai"
                                            >
                                                @if ($cell['selesai'])
                                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                                                        <x-heroicon-s-check-circle class="h-4 w-4" />
                                                    </span>
                                                @elseif ($cell['sudah'] > 0)
                                                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30">
                                                        {{ $cell['sudah'] }}/{{ $cell['total'] }}
                                                    </span>
                                                @else
                                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-rose-50/70 text-rose-500/80 dark:bg-rose-500/10 dark:text-rose-400/80">
                                                        <x-heroicon-o-x-circle class="h-4 w-4" />
                                                    </span>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="text-center bps-tabular">
                                            @if ($row['is_complete'])
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30">
                                                    {{ $row['completed_count'] }}/{{ $row['total_periods'] }}
                                                </span>
                                            @elseif ($row['completed_count'] > 0)
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30">
                                                    {{ $row['completed_count'] }}/{{ $row['total_periods'] }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-500/15 dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                                                    0/{{ $row['total_periods'] }}
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                        </tbody>
                        @if ($rowTotal > 0 && count($periods) > 0)
                            <tfoot>
                                <tr>
                                    <td class="bps-sticky-no text-center text-slate-500 dark:text-slate-400">—</td>
                                    <td class="bps-sticky-name text-slate-700 dark:text-slate-200">
                                        Ketua Tim Selesai
                                    </td>
                                    @php $completedAllPeriodsCount = 0; @endphp
                                    @foreach ($periods as $period)
                                        @php
                                            $doneCount = $rows->filter(fn (array $r): bool => (bool) ($r['status'][$period]['selesai'] ?? false))->count();
                                            $pct = $rowTotal > 0 ? round(($doneCount / $rowTotal) * 100, 0) : 0;
                                            $completedAllPeriodsCount += $doneCount;
                                        @endphp
                                        <td class="text-center bps-tabular">
                                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100">
                                                {{ $doneCount }}/{{ $rowTotal }}
                                            </div>
                                            <div class="text-[11px] font-medium {{ $pct >= 100 ? 'text-emerald-600 dark:text-emerald-400' : ($pct > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400') }}">
                                                {{ number_format($pct, 0) }}%
                                            </div>
                                        </td>
                                    @endforeach
                                    @php
                                        $avgPenilaiPct = ($rowTotal * count($periods)) > 0
                                            ? round(($completedAllPeriodsCount / ($rowTotal * count($periods))) * 100, 1)
                                            : 0.0;
                                    @endphp
                                    <td class="text-center bps-tabular">
                                        <div class="text-xs font-bold text-[#005596] dark:text-sky-400">
                                            {{ number_format($avgPenilaiPct, 1, ',', '.') }}%
                                        </div>
                                        <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                            Rata-rata
                                        </div>
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </section>
        @elseif ($activeTab === 'progres')
            @php
                $periods = $this->nonAnnualPeriods;
                $rows = $this->monitoringProgresData;
                $totalColspan = count($periods) + 3;
                $rowTotal = $rows->count();
            @endphp

            <section class="bps-matrix-card" aria-label="Matriks Progres Nilai Pegawai">
                <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-3.5 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-bold tracking-tight text-slate-900 dark:text-white">
                            Monitoring Progres Nilai Pegawai — Tahun {{ $tahun }}
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400 bps-tabular">
                            Menampilkan {{ number_format($rowTotal) }} pegawai aktif pada {{ count($periods) }} periode penilaian
                        </p>
                    </div>

                    {{-- Legend --}}
                    <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600 dark:text-slate-300">
                        <span class="inline-flex items-center gap-1.5">
                            <x-heroicon-s-check-circle class="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                            <span>Lengkap</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="inline-block rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300">
                                n/m
                            </span>
                            <span>Sebagian</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <x-heroicon-o-x-circle class="h-4 w-4 text-rose-500/80 dark:text-rose-400/80" />
                            <span>Belum Dinilai</span>
                        </span>
                    </div>
                </div>

                <div class="bps-matrix-scroll">
                    <table class="bps-matrix-table">
                        <thead>
                            <tr>
                                <th scope="col" class="bps-sticky-no">No</th>
                                <th scope="col" class="bps-sticky-name">Nama Pegawai</th>
                                @foreach ($periods as $period)
                                    <th scope="col">{{ $period }}</th>
                                @endforeach
                                <th scope="col">Progres</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($rows->isEmpty())
                                <tr>
                                    <td colspan="{{ $totalColspan }}" class="py-12 text-center">
                                        <div class="mx-auto flex max-w-sm flex-col items-center gap-2 text-slate-500 dark:text-slate-400">
                                            <x-heroicon-o-academic-cap class="h-8 w-8 text-slate-400 dark:text-slate-500" />
                                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                                                {{ $hasActiveFilter ? 'Tidak ada pegawai yang sesuai filter' : 'Belum ada data pegawai aktif' }}
                                            </p>
                                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                                {{ $hasActiveFilter ? 'Ubah kata kunci pencarian atau matikan filter Hanya Belum Lengkap.' : 'Progres nilai kinerja akan tampil setelah pegawai aktif dan penilai tersedia.' }}
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            @else
                                @foreach ($rows as $index => $row)
                                    <tr>
                                        <td class="bps-sticky-no bps-tabular text-slate-500 dark:text-slate-400">
                                            {{ $index + 1 }}
                                        </td>
                                        <td class="bps-sticky-name">
                                            <div class="max-w-[16rem] truncate font-medium text-slate-900 dark:text-slate-100" title="{{ $row['name'] }}">
                                                {{ $row['name'] }}
                                            </div>
                                            @if (! empty($row['nip']))
                                                <div class="truncate text-[11px] text-slate-500 dark:text-slate-400 bps-tabular">
                                                    {{ $row['nip'] }}
                                                </div>
                                            @endif
                                        </td>
                                        @foreach ($periods as $period)
                                            @php
                                                $cell = $row['status'][$period] ?? ['sudah' => 0, 'total' => 0, 'lengkap' => false];
                                            @endphp
                                            <td
                                                class="text-center bps-tabular"
                                                title="{{ $row['name'] }} — {{ $period }}: {{ $cell['sudah'] }}/{{ $cell['total'] }} penilai sudah menilai"
                                            >
                                                @if ($cell['lengkap'])
                                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                                                        <x-heroicon-s-check-circle class="h-4 w-4" />
                                                    </span>
                                                @elseif ($cell['sudah'] > 0)
                                                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30">
                                                        {{ $cell['sudah'] }}/{{ $cell['total'] }}
                                                    </span>
                                                @else
                                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-rose-50/70 text-rose-500/80 dark:bg-rose-500/10 dark:text-rose-400/80">
                                                        <x-heroicon-o-x-circle class="h-4 w-4" />
                                                    </span>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="text-center bps-tabular">
                                            @if ($row['is_complete'])
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30">
                                                    {{ $row['completed_count'] }}/{{ $row['total_periods'] }}
                                                </span>
                                            @elseif ($row['completed_count'] > 0)
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30">
                                                    {{ $row['completed_count'] }}/{{ $row['total_periods'] }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-500/15 dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                                                    0/{{ $row['total_periods'] }}
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                        </tbody>
                        @if ($rowTotal > 0 && count($periods) > 0)
                            <tfoot>
                                <tr>
                                    <td class="bps-sticky-no text-center text-slate-500 dark:text-slate-400">—</td>
                                    <td class="bps-sticky-name text-slate-700 dark:text-slate-200">
                                        Pegawai Lengkap Dinilai
                                    </td>
                                    @php $completedProgresCells = 0; @endphp
                                    @foreach ($periods as $period)
                                        @php
                                            $doneCount = $rows->filter(fn (array $r): bool => (bool) ($r['status'][$period]['lengkap'] ?? false))->count();
                                            $pct = $rowTotal > 0 ? round(($doneCount / $rowTotal) * 100, 0) : 0;
                                            $completedProgresCells += $doneCount;
                                        @endphp
                                        <td class="text-center bps-tabular">
                                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100">
                                                {{ $doneCount }}/{{ $rowTotal }}
                                            </div>
                                            <div class="text-[11px] font-medium {{ $pct >= 100 ? 'text-emerald-600 dark:text-emerald-400' : ($pct > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400') }}">
                                                {{ number_format($pct, 0) }}%
                                            </div>
                                        </td>
                                    @endforeach
                                    @php
                                        $avgProgresPct = ($rowTotal * count($periods)) > 0
                                            ? round(($completedProgresCells / ($rowTotal * count($periods))) * 100, 1)
                                            : 0.0;
                                    @endphp
                                    <td class="text-center bps-tabular">
                                        <div class="text-xs font-bold text-[#005596] dark:text-sky-400">
                                            {{ number_format($avgProgresPct, 1, ',', '.') }}%
                                        </div>
                                        <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                            Rata-rata
                                        </div>
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
