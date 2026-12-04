<x-app-layout>
    @php
        $totalEvents = (int) ($eventMeta['total'] ?? count($eventRows));
        $statusCounts = ['nuevo' => 0, 'en_atencion' => 0, 'cerrado' => 0];
        foreach ($eventRows as $row) {
            $key = (string) ($row['status'] ?? '');
            if (array_key_exists($key, $statusCounts)) {
                $statusCounts[$key]++;
            }
        }
        $bandCounts = ['BAJO' => 0, 'MEDIO' => 0, 'ALTO' => 0, 'CRITICO' => 0];
        $highAlerts = 0;
        $activeAlerts = 0;
        foreach ($riskRows as $risk) {
            $band = (string) ($risk['band'] ?? '');
            if (array_key_exists($band, $bandCounts)) {
                $bandCounts[$band]++;
            }
            $alertCount = is_array($risk['alerts'] ?? null) ? count($risk['alerts']) : 0;
            $activeAlerts += $alertCount;
            if (in_array($band, ['ALTO', 'CRITICO'], true)) {
                $highAlerts++;
            }
        }
        $statusMax = max(1, ...array_values($statusCounts));
        $bandMax = max(1, ...array_values($bandCounts));
        $bandTone = fn (string $band): string => match ($band) {
            'BAJO' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            'MEDIO' => 'border-amber-200 bg-amber-50 text-amber-700',
            'ALTO' => 'border-orange-200 bg-orange-50 text-orange-700',
            'CRITICO' => 'border-red-200 bg-red-50 text-red-700',
            default => 'border-slate-200 bg-slate-50 text-slate-600',
        };
        $bandBar = fn (string $band): string => match ($band) {
            'BAJO' => 'bg-emerald-500',
            'MEDIO' => 'bg-amber-500',
            'ALTO' => 'bg-orange-500',
            'CRITICO' => 'bg-red-500',
            default => 'bg-slate-400',
        };
        $bandLabel = fn (string $band): string => $band === 'CRITICO' ? 'CRÍTICO' : $band;
        $statusLabel = fn (?string $status): string => match ($status) {
            'nuevo' => 'Nuevo',
            'en_atencion' => 'En atención',
            'cerrado' => 'Cerrado',
            default => $status ?: '—',
        };
        $statusTone = fn (?string $status): string => match ($status) {
            'nuevo' => 'text-blue-700',
            'en_atencion' => 'text-amber-700',
            'cerrado' => 'text-emerald-700',
            default => 'text-slate-500',
        };
        $linkLabel = $connection['online'] ? 'Enlace activo' : 'Error';
        $linkTone = $connection['online']
            ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
            : 'border-red-200 bg-red-50 text-red-700';
        $linkDot = $connection['online'] ? 'bg-emerald-500' : 'bg-red-500';
        $apiErrors = session('observatory.errors', []);
        $queryBase = request()->except(['page', 'status']);
        $card = 'rounded-xl border border-slate-200/90 bg-white';
        $field = 'h-8 rounded-lg border border-slate-200 bg-white px-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:ring-blue-500/20';
    @endphp

    <div class="pb-8 pt-5 text-slate-800"
         x-data="{
            reportOpen: {{ session('observatory.created') || old('body') !== null ? 'true' : 'false' }},
            drawer: {{ session('observatory.event_id') ? 'true' : 'false' }},
            loading: false,
            detail: null,
            detailError: '',
            started: @js($changesSince),
            year: new Date().getFullYear(),
            rows: @js($eventRows),
            folioQuery: '',
            folioStatus: '',
            folioPanel: false,
            calendarOpen: false,
            periodLabel: '',
            rangeFrom: '',
            rangeTo: '',
            draftFrom: '',
            draftTo: '',
            init() {
                this.applyYear();
                const reopen = @js(session('observatory.event_id'));
                if (reopen) {
                    this.openEvent(reopen);
                }
                setInterval(() => this.watchChanges(), 30000);
            },
            applyYear() {
                this.rangeFrom = this.year + '-01-01';
                this.rangeTo = this.year + '-12-31';
                this.periodLabel = String(this.year);
                this.calendarOpen = false;
            },
            openCalendar() {
                this.draftFrom = this.rangeFrom;
                this.draftTo = this.rangeTo;
                this.folioPanel = false;
                this.calendarOpen = true;
            },
            applyDraft() {
                this.rangeFrom = this.draftFrom;
                this.rangeTo = this.draftTo;
                if (this.rangeFrom === this.year + '-01-01' && this.rangeTo === this.year + '-12-31') {
                    this.periodLabel = String(this.year);
                } else if (this.rangeFrom && this.rangeFrom === this.rangeTo) {
                    this.periodLabel = this.rangeFrom;
                } else if (this.rangeFrom || this.rangeTo) {
                    this.periodLabel = (this.rangeFrom || '…') + ' — ' + (this.rangeTo || '…');
                } else {
                    this.periodLabel = 'Todas';
                }
                this.calendarOpen = false;
            },
            matches(event) {
                const query = this.folioQuery.trim().toLowerCase();
                if (query !== '') {
                    const haystack = [event.folio, event.title, event.installation?.name, event.assigned_to?.name, this.statusLabel(event.status)].join(' ').toLowerCase();
                    if (!haystack.includes(query)) {
                        return false;
                    }
                }
                if (this.folioStatus !== '' && event.status !== this.folioStatus) {
                    return false;
                }
                const day = String(event.opened_at || '').slice(0, 10);
                if (this.rangeFrom && day && day < this.rangeFrom) {
                    return false;
                }
                if (this.rangeTo && day && day > this.rangeTo) {
                    return false;
                }
                return true;
            },
            async watchChanges() {
                if (this.reportOpen || this.drawer || this.calendarOpen || this.folioPanel) {
                    return;
                }
                try {
                    const response = await fetch(@js(route('observatory.changes')) + '?since=' + encodeURIComponent(this.started), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const body = await response.json();
                    if (body.changed) {
                        window.location.reload();
                    }
                } catch (error) {
                }
            },
            statusLabel(value) {
                return { nuevo: 'Nuevo', en_atencion: 'En atención', cerrado: 'Cerrado' }[value] || value || '—';
            },
            async openEvent(id) {
                this.drawer = true;
                this.loading = true;
                this.detail = null;
                this.detailError = '';
                try {
                    const response = await fetch(@js(url('/observatorio/eventos')) + '/' + id, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const body = await response.json();
                    if (!response.ok || !body.ok) {
                        this.detailError = body.message || 'No se pudo leer el evento.';
                        return;
                    }
                    this.detail = body.event;
                } catch (error) {
                    this.detailError = 'No se pudo consultar el detalle en Zentra.';
                } finally {
                    this.loading = false;
                }
            }
         }"
         @keydown.escape.window="reportOpen = false; drawer = false; calendarOpen = false; folioPanel = false">
        <div class="mx-auto flex w-full min-w-0 max-w-7xl flex-col gap-4 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <h1 class="text-lg font-semibold tracking-tight text-slate-900">Observatorio</h1>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex h-8 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium {{ $linkTone }}">
                        <span class="h-1.5 w-1.5 rounded-full {{ $linkDot }}"></span>
                        {{ $linkLabel }}
                    </span>
                    <span class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 font-mono text-xs tabular-nums text-slate-600">{{ $connection['latency_ms'] }} ms</span>
                    @if ($canExport)
                        <a href="{{ route('observatory.events.export', array_merge(['format' => 'csv'], request()->except('page'))) }}" class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-600 hover:border-blue-300 hover:text-blue-700">CSV</a>
                        <a href="{{ route('observatory.events.export', array_merge(['format' => 'json'], request()->except('page'))) }}" class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-600 hover:border-blue-300 hover:text-blue-700">JSON</a>
                    @endif
                    @if ($canReport)
                        <button type="button" @click="reportOpen = true" class="inline-flex h-8 items-center rounded-lg bg-blue-600 px-3 text-xs font-semibold text-white hover:bg-blue-700">+ Reportar</button>
                    @endif
                </div>
            </header>

            @if (! $connection['online'])
                <p class="text-xs text-red-700">{{ $connection['message'] }}</p>
            @endif
            @if (session('status'))
                <p class="text-xs text-emerald-700">{{ session('status') }}</p>
            @endif
            @if (session('observatory.error') && old('body') === null && ! session('observatory.event_id'))
                <div class="text-xs text-red-700">
                    <p>{{ session('observatory.error') }}</p>
                    @if (is_array($apiErrors) && $apiErrors !== [])
                        <ul class="mt-1 list-disc ps-4">
                            @foreach ($apiErrors as $fieldName => $messages)
                                @foreach ((array) $messages as $message)
                                    <li>{{ $fieldName }}: {{ $message }}</li>
                                @endforeach
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <article class="{{ $card }} border-l-2 border-l-blue-500 px-4 py-3">
                    <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Eventos</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $totalEvents }}</p>
                </article>
                <article class="{{ $card }} border-l-2 border-l-red-500 px-4 py-3">
                    <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Críticas / altas</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-red-600">{{ $highAlerts }}</p>
                    <p class="text-[11px] tabular-nums text-slate-400">{{ $activeAlerts }} activas</p>
                </article>
                <article class="{{ $card }} border-l-2 border-l-amber-500 px-4 py-3">
                    <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">En atención</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-amber-600">{{ $statusCounts['en_atencion'] }}</p>
                    @if ($totalEvents > count($eventRows))
                        <p class="text-[11px] text-slate-400">Página visible</p>
                    @endif
                </article>
                <article class="{{ $card }} border-l-2 border-l-emerald-500 px-4 py-3">
                    <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Cerrados</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-600">{{ $statusCounts['cerrado'] }}</p>
                </article>
            </section>

            <section class="grid min-w-0 gap-4 lg:grid-cols-2">
                <article class="{{ $card }} p-4">
                    <h2 class="text-sm font-semibold text-slate-900">Distribución de eventos</h2>
                    <div class="mt-3 space-y-2">
                        @foreach (['nuevo' => ['Nuevo', 'bg-blue-500'], 'en_atencion' => ['En atención', 'bg-amber-500'], 'cerrado' => ['Cerrado', 'bg-emerald-500']] as $value => [$label, $color])
                            <div class="grid grid-cols-[4.75rem_1fr_1.25rem] items-center gap-2">
                                <span class="text-[11px] text-slate-500">{{ $label }}</span>
                                <div class="h-1 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full {{ $color }}" style="width: {{ (int) round(($statusCounts[$value] / $statusMax) * 100) }}%"></div>
                                </div>
                                <span class="text-right font-mono text-[11px] tabular-nums text-slate-700">{{ $statusCounts[$value] }}</span>
                            </div>
                        @endforeach
                    </div>
                </article>
                <article class="{{ $card }} p-4">
                    <h2 class="text-sm font-semibold text-slate-900">Distribución de riesgo</h2>
                    <div class="mt-3 space-y-2">
                        @foreach (['BAJO' => 'bg-emerald-500', 'MEDIO' => 'bg-amber-500', 'ALTO' => 'bg-orange-500', 'CRITICO' => 'bg-red-500'] as $band => $color)
                            <div class="grid grid-cols-[4.75rem_1fr_1.25rem] items-center gap-2">
                                <span class="text-[11px] text-slate-500">{{ $bandLabel($band) }}</span>
                                <div class="h-1 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full {{ $color }}" style="width: {{ (int) round(($bandCounts[$band] / $bandMax) * 100) }}%"></div>
                                </div>
                                <span class="text-right font-mono text-[11px] tabular-nums text-slate-700">{{ $bandCounts[$band] }}</span>
                            </div>
                        @endforeach
                    </div>
                </article>
            </section>

            <section class="grid min-w-0 items-start gap-4 lg:grid-cols-2">
                <div class="{{ $card }} flex flex-col overflow-hidden p-4" style="height: 34rem; overflow: hidden">
                    <div class="flex items-baseline justify-between">
                        <h2 class="text-sm font-semibold text-slate-900">Riesgo por institución</h2>
                        <p class="font-mono text-[11px] tabular-nums text-slate-400">r_final 0–100</p>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                        <form method="GET" action="{{ route('observatory.index') }}" class="flex items-center gap-2">
                            <input type="hidden" name="riesgo" value="{{ $riskPage['scope'] }}">
                            <input name="colegio" value="{{ $riskPage['q'] }}" placeholder="Institución" class="{{ $field }} w-40">
                            <button class="h-8 rounded-lg bg-slate-900 px-3 text-xs font-semibold text-white">Buscar</button>
                        </form>
                        <div class="flex gap-1 text-xs">
                            <a href="{{ route('observatory.index', request()->except(['riesgo', 'riesgo_page'])) }}" class="rounded-md px-2 py-1 {{ $riskPage['scope'] === 'altas' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100' }}">Altas</a>
                            <a href="{{ route('observatory.index', array_merge(request()->except('riesgo_page'), ['riesgo' => 'todas'])) }}" class="rounded-md px-2 py-1 {{ $riskPage['scope'] === 'todas' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100' }}">Todas</a>
                        </div>
                    </div>
                    <div class="mt-3 flex-1 overflow-y-auto" style="min-height: 0">
                    @if (! $risks->ok)
                        <p class="text-sm text-slate-500">Sin lectura de riesgos.</p>
                    @elseif ($riskPage['rows'] === [])
                        <p class="text-sm text-slate-500">Sin instituciones en este corte.</p>
                    @else
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($riskPage['rows'] as $risk)
                                @php
                                    $band = (string) ($risk['band'] ?? '');
                                    $score = max(0, min(100, (float) ($risk['r_final'] ?? 0)));
                                    $alerts = is_array($risk['alerts'] ?? null) ? count($risk['alerts']) : 0;
                                @endphp
                                <article class="rounded-lg border border-slate-200/90 px-3 py-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="truncate text-sm font-medium text-slate-900">{{ $risk['name'] ?? 'Institución' }}</h3>
                                        <span class="shrink-0 rounded border px-1.5 py-px text-[10px] font-semibold {{ $bandTone($band) }}">{{ $bandLabel($band) }}</span>
                                    </div>
                                    @if (! empty($risk['client']) && ($risk['client'] ?? '') !== ($risk['name'] ?? ''))
                                        <p class="truncate text-[11px] text-slate-400">{{ $risk['client'] }}</p>
                                    @endif
                                    <div class="mt-2 flex items-center gap-3">
                                        <span class="w-10 font-mono text-sm font-semibold tabular-nums text-slate-900">{{ $risk['r_final'] ?? '—' }}</span>
                                        <div class="h-1 flex-1 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full {{ $bandBar($band) }}" style="width: {{ $score }}%"></div>
                                        </div>
                                        <span class="text-[11px] tabular-nums text-slate-400">{{ $alerts }}</span>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                        @if ($riskPage['last'] > 1)
                            <div class="mt-3 flex items-center justify-between text-xs text-slate-500">
                                <span class="tabular-nums">{{ $riskPage['total'] }} instituciones</span>
                                <div class="flex gap-2">
                                    @if ($riskPage['page'] > 1)
                                        <a class="rounded-lg border border-slate-200 px-2.5 py-1 hover:border-blue-300 hover:text-blue-700" href="{{ route('observatory.index', array_merge(request()->query(), ['riesgo_page' => $riskPage['page'] - 1])) }}">Anterior</a>
                                    @endif
                                    @if ($riskPage['page'] < $riskPage['last'])
                                        <a class="rounded-lg border border-slate-200 px-2.5 py-1 hover:border-blue-300 hover:text-blue-700" href="{{ route('observatory.index', array_merge(request()->query(), ['riesgo_page' => $riskPage['page'] + 1])) }}">Siguiente</a>
                                    @endif
                                </div>
                            </div>
                        @endif
                    @endif
                    </div>
                </div>

                <section class="{{ $card }} flex flex-col overflow-hidden" style="height: 34rem; overflow: hidden">
                    <div class="flex items-center gap-2 border-b border-slate-100 px-3 py-2.5">
                        <input x-model="folioQuery" type="search" placeholder="Buscar folio, institución o texto" class="{{ $field }} min-w-0 flex-1">
                        <button type="button" @click="openCalendar()" class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 hover:border-blue-300 hover:text-blue-700">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                            <span x-text="periodLabel"></span>
                        </button>
                        <button type="button" @click="folioPanel = !folioPanel; calendarOpen = false" class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium" :class="folioStatus ? 'border-blue-300 bg-blue-50 text-blue-700' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-300'">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                            Filtros
                        </button>
                    </div>
                    <div x-show="folioPanel" x-cloak class="flex flex-wrap gap-1 border-b border-slate-100 px-3 py-2">
                        <button type="button" @click="folioStatus = ''" class="rounded-md px-2 py-1 text-xs font-medium" :class="folioStatus === '' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100'">Todos</button>
                        <button type="button" @click="folioStatus = 'nuevo'" class="rounded-md px-2 py-1 text-xs font-medium" :class="folioStatus === 'nuevo' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100'">Nuevo</button>
                        <button type="button" @click="folioStatus = 'en_atencion'" class="rounded-md px-2 py-1 text-xs font-medium" :class="folioStatus === 'en_atencion' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100'">En atención</button>
                        <button type="button" @click="folioStatus = 'cerrado'" class="rounded-md px-2 py-1 text-xs font-medium" :class="folioStatus === 'cerrado' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100'">Cerrado</button>
                    </div>
                    @if (! $events->ok)
                        <p class="px-4 py-8 text-sm text-slate-500">{{ $events->message }}</p>
                    @else
                        <div class="flex-1 overflow-y-auto" style="min-height: 0">
                            <table class="min-w-full text-sm">
                                <thead class="sticky top-0 bg-white text-left text-[11px] uppercase tracking-wide text-slate-400">
                                    <tr class="border-b border-slate-100">
                                        <th class="px-4 py-2 font-medium">Folio</th>
                                        <th class="px-4 py-2 font-medium">Institución</th>
                                        <th class="px-4 py-2 font-medium">Estado</th>
                                        <th class="px-4 py-2 font-medium">Responsable</th>
                                        <th class="px-4 py-2 font-medium">Privacidad</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="event in rows" :key="event.id">
                                        <tr x-show="matches(event)" class="cursor-pointer border-b border-slate-100 last:border-0 hover:bg-slate-50" @click="openEvent(event.id)">
                                            <td class="px-4 py-2.5 font-mono text-xs font-medium tabular-nums text-slate-900" x-text="event.folio || event.id"></td>
                                            <td class="px-4 py-2.5 text-slate-600" x-text="event.installation?.name || '—'"></td>
                                            <td class="px-4 py-2.5 text-xs font-medium" :class="event.status === 'nuevo' ? 'text-blue-700' : (event.status === 'en_atencion' ? 'text-amber-700' : (event.status === 'cerrado' ? 'text-emerald-700' : 'text-slate-500'))" x-text="statusLabel(event.status)"></td>
                                            <td class="px-4 py-2.5 text-slate-500" x-text="event.assigned_to?.name || 'Sin asignar'"></td>
                                            <td class="px-4 py-2.5">
                                                <span x-show="event.contains_minor_media" class="inline-flex rounded border border-blue-200 bg-blue-50 px-1.5 py-px text-[10px] font-medium text-blue-800">Menor · Datos y multimedia protegidos</span>
                                                <span x-show="!event.contains_minor_media" class="text-slate-300">—</span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                            <p x-show="rows.length && !rows.some(event => matches(event))" class="px-4 py-8 text-sm text-slate-500">Sin folios para esta búsqueda.</p>
                            <p x-show="rows.length === 0" class="px-4 py-8 text-sm text-slate-500">Sin folios.</p>
                        </div>
                    @endif
                </section>
            </section>
        </div>

        <div x-show="calendarOpen" x-cloak class="fixed inset-0 z-40 bg-slate-900/30" @click="calendarOpen = false"></div>
        <div x-show="calendarOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="w-full max-w-sm rounded-xl border border-slate-200 bg-white p-4 shadow-xl" @click.stop>
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">Periodo</h2>
                    <button type="button" class="text-xs text-slate-400 hover:text-slate-700" @click="calendarOpen = false">Cerrar</button>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" class="h-8 rounded-lg bg-slate-900 px-3 text-xs font-semibold text-white" @click="draftFrom = year + '-01-01'; draftTo = year + '-12-31'">Año <span x-text="year"></span></button>
                    <button type="button" class="h-8 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-600" @click="draftFrom = ''; draftTo = ''">Todas las fechas</button>
                </div>
                <div class="mt-3">
                    <x-input-label value="Un día" />
                    <input type="date" class="{{ $field }} mt-1 w-full" x-model="draftFrom" @change="draftTo = draftFrom">
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <div>
                        <x-input-label value="Desde" />
                        <input type="date" class="{{ $field }} mt-1 w-full" x-model="draftFrom">
                    </div>
                    <div>
                        <x-input-label value="Hasta" />
                        <input type="date" class="{{ $field }} mt-1 w-full" x-model="draftTo">
                    </div>
                </div>
                <button type="button" class="mt-4 h-9 w-full rounded-lg bg-blue-600 text-sm font-semibold text-white hover:bg-blue-700" @click="applyDraft()">Aplicar</button>
            </div>
        </div>

        <div x-show="reportOpen" x-cloak class="fixed inset-0 z-40 bg-slate-900/30" @click="reportOpen = false"></div>
        <div x-show="reportOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl border border-slate-200/90 bg-white p-5 shadow-xl" @click.stop>
                <div class="flex items-center justify-between gap-4">
                    <h2 class="text-base font-semibold text-slate-900">Nuevo reporte</h2>
                    <button type="button" class="text-xs text-slate-400 hover:text-slate-700" @click="reportOpen = false">Cerrar</button>
                </div>
                @if (is_array($created) && ($created['folio'] ?? null))
                    <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                        <p class="font-semibold">{{ ($created['merged'] ?? false) ? 'Reporte unido a un folio abierto' : 'Reporte registrado' }}</p>
                        <p class="mt-2">Número de reporte <span class="font-mono tabular-nums">{{ $created['report_id'] ? 'RP-'.str_pad((string) $created['report_id'], 6, '0', STR_PAD_LEFT) : '—' }}</span></p>
                        <p>Número de folio <span class="font-mono tabular-nums">{{ $created['folio'] }}</span></p>
                    </div>
                @endif
                @if (session('observatory.error') && old('body') !== null)
                    <p class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('observatory.error') }}</p>
                @endif
                <form method="POST" action="{{ route('observatory.events.store') }}" enctype="multipart/form-data" class="mt-4 grid gap-3 sm:grid-cols-2" @if (is_array($created) && ($created['folio'] ?? null)) hidden @endif>
                    @csrf
                    <div>
                        <x-input-label value="Institución" />
                        @if ($sites !== [])
                            <select name="installation_id" class="{{ $field }} mt-1 w-full">
                                @foreach ($sites as $site)
                                    <option value="{{ $site['id'] }}" @selected((int) old('installation_id') === (int) $site['id'])>{{ $site['name'] }}</option>
                                @endforeach
                            </select>
                        @else
                            <input name="installation_id" value="{{ old('installation_id') }}" type="number" class="{{ $field }} mt-1 w-full" placeholder="installation_id">
                        @endif
                        <x-input-error :messages="$errors->get('installation_id')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label value="Riesgo" />
                        @if ($kinds !== [])
                            <select name="kind" class="{{ $field }} mt-1 w-full">
                                @foreach ($kinds as $slug => $label)
                                    <option value="{{ $slug }}" @selected(old('kind') === (string) $slug)>{{ is_string($label) ? $label : $slug }}</option>
                                @endforeach
                            </select>
                        @else
                            <input name="kind" value="{{ old('kind', 'hurto') }}" class="{{ $field }} mt-1 w-full">
                        @endif
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label value="Descripción" />
                        <textarea name="body" rows="3" class="{{ $field }} mt-1 h-auto w-full py-2">{{ old('body') }}</textarea>
                        <x-input-error :messages="$errors->get('body')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label value="Quién reporta" />
                        <input name="reporter_name" value="{{ old('reporter_name') }}" class="{{ $field }} mt-1 w-full">
                    </div>
                    <div>
                        <x-input-label value="Evidencia" />
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full text-xs text-slate-500">
                    </div>
                    <div class="space-y-2 text-sm text-slate-700 sm:col-span-2">
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="involves_minor" value="1" @checked(old('involves_minor')) class="rounded border-slate-300 text-blue-600 focus:ring-blue-500/30">
                            Involucra a un menor
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="minor_treatment_accepted" value="1" @checked(old('minor_treatment_accepted')) class="rounded border-slate-300 text-blue-600 focus:ring-blue-500/30">
                            Autorizo el tratamiento de sus datos
                        </label>
                        <x-input-error :messages="$errors->get('minor_treatment_accepted')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <button class="h-9 rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700">Enviar a Zentra</button>
                    </div>
                </form>
            </div>
        </div>

        <div x-show="drawer" x-cloak class="fixed inset-0 z-40 bg-slate-900/25" @click="drawer = false"></div>
        <aside x-show="drawer" x-cloak x-transition class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md flex-col border-l border-slate-200 bg-white">
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                <h2 class="font-mono text-sm font-semibold tabular-nums text-slate-900" x-text="detail?.folio || 'Evento'"></h2>
                <button type="button" class="text-xs text-slate-400 hover:text-slate-700" @click="drawer = false">Cerrar</button>
            </div>
            <div class="flex-1 space-y-4 overflow-y-auto px-4 py-4">
                <p x-show="loading" class="text-sm text-slate-500">Leyendo evento…</p>
                <p x-show="detailError" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" x-text="detailError"></p>
                <template x-if="detail">
                    <div class="space-y-4">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            <p class="font-medium text-slate-900" x-text="detail.installation?.name || 'Sin institución'"></p>
                            <p class="mt-0.5 text-xs text-slate-500" x-text="statusLabel(detail.status)"></p>
                            <p class="text-xs text-slate-400" x-text="detail.assigned_to?.name || 'Sin responsable'"></p>
                        </div>
                        <div>
                            <h3 class="text-[11px] font-medium uppercase tracking-wide text-slate-400">Campos protegidos</h3>
                            <template x-for="report in (detail.reports || [])" :key="report.id">
                                <div class="mt-2 rounded-lg border border-slate-200 px-3 py-2.5 text-sm">
                                    <p class="font-medium text-slate-900" x-text="report.kind_label || report.kind"></p>
                                    <p class="mt-1 text-slate-600" x-text="report.body"></p>
                                    <p class="mt-2 text-[11px] font-medium text-blue-800" x-show="report.contains_minor_media">Menor · Datos y multimedia protegidos</p>
                                    <dl class="mt-2 space-y-1 text-xs text-slate-500">
                                        <div class="flex justify-between gap-3"><dt>Nombre</dt><dd x-text="report.reporter_name || 'Protegido'"></dd></div>
                                        <div class="flex justify-between gap-3"><dt>Teléfono</dt><dd x-text="report.reporter_phone || 'Protegido'"></dd></div>
                                        <div class="flex justify-between gap-3"><dt>GPS</dt><dd x-text="report.latitude ? report.latitude + ', ' + report.longitude : 'Protegido'"></dd></div>
                                        <div class="flex justify-between gap-3"><dt>Archivos</dt><dd x-text="(report.photo_urls || []).length ? 'Visibles' : 'Protegidos'"></dd></div>
                                    </dl>
                                </div>
                            </template>
                        </div>
                        <div>
                            <h3 class="text-[11px] font-medium uppercase tracking-wide text-slate-400">Bitácora</h3>
                            <template x-if="!(detail.status_logs || []).length">
                                <p class="mt-2 text-sm text-slate-500">Sin cambios de estado.</p>
                            </template>
                            <ol class="mt-2 space-y-3 border-s border-slate-200 ps-3">
                                <template x-for="(log, index) in (detail.status_logs || [])" :key="index">
                                    <li>
                                        <p class="text-sm text-slate-900" x-text="statusLabel(log.from_status) + ' → ' + statusLabel(log.to_status)"></p>
                                        <p class="font-mono text-[11px] text-slate-400" x-text="(log.user || 'Sistema') + ' · ' + (log.created_at || '')"></p>
                                        <p class="mt-0.5 text-sm text-slate-600" x-text="log.note"></p>
                                    </li>
                                </template>
                            </ol>
                        </div>
                    </div>
                </template>
                @if ($canUpdate)
                    <form x-show="detail && !loading" x-cloak method="POST" class="space-y-3 border-t border-slate-100 pt-3" action="{{ url('/observatorio/eventos') }}" @submit="if (!detail?.id) { $event.preventDefault(); return } $el.action = @js(url('/observatorio/eventos')) + '/' + detail.id">
                        @csrf
                        @method('PATCH')
                        @if (session('observatory.error') && session('observatory.event_id'))
                            <p class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('observatory.error') }}</p>
                        @endif
                        <div>
                            <x-input-label value="Estado" />
                            <select name="status" class="{{ $field }} mt-1 w-full">
                                <option value="">Sin cambio</option>
                                <option value="nuevo" @selected(old('status') === 'nuevo')>Nuevo</option>
                                <option value="en_atencion" @selected(old('status') === 'en_atencion')>En atención</option>
                                <option value="cerrado" @selected(old('status') === 'cerrado')>Cerrado</option>
                            </select>
                            <x-input-error :messages="$errors->get('status')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label value="ID de responsable en Zentra" />
                            <input name="assigned_to_user_id" type="number" value="{{ old('assigned_to_user_id') }}" class="{{ $field }} mt-1 w-full" placeholder="Opcional">
                            <x-input-error :messages="$errors->get('assigned_to_user_id')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label value="Nota" />
                            <textarea name="nota" rows="3" minlength="10" class="{{ $field }} mt-1 h-auto w-full py-2" placeholder="Mínimo 10 caracteres">{{ old('nota') }}</textarea>
                            <x-input-error :messages="$errors->get('nota')" class="mt-1" />
                        </div>
                        <button class="h-9 rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700">Guardar</button>
                    </form>
                @endif
            </div>
        </aside>
    </div>
</x-app-layout>
