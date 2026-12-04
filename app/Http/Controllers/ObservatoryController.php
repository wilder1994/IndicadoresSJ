<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Observatory\StoreObservatoryEventRequest;
use App\Http\Requests\Observatory\UpdateObservatoryEventRequest;
use App\Services\Observatorio\ObservatoryGrantService;
use App\Services\Observatorio\ZentraApiResult;
use App\Services\Observatorio\ZentraObservatoryClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ObservatoryController extends Controller
{
    public function __construct(private readonly ObservatoryGrantService $grants)
    {
    }

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $client = $this->client();
        $risks = $client->getRisks();
        $events = $this->allEvents($client);
        $sites = $client->getSites();
        $riskRows = $risks->ok && is_array($risks->data['data'] ?? null) ? $risks->data['data'] : [];
        $user = $request->user();

        return view('observatory.index', [
            'connection' => $this->connection($risks),
            'risks' => $risks,
            'riskRows' => $riskRows,
            'riskPage' => $this->riskPage($request, $riskRows),
            'events' => $events,
            'eventRows' => $events->ok && is_array($events->data['data'] ?? null) ? $events->data['data'] : [],
            'eventMeta' => is_array($events->data['meta'] ?? null) ? $events->data['meta'] : [],
            'sites' => $sites->ok && is_array($sites->data['sites'] ?? null) ? $sites->data['sites'] : [],
            'kinds' => $sites->ok && is_array($sites->data['kinds'] ?? null) ? $sites->data['kinds'] : [],
            'filters' => $filters,
            'created' => session('observatory.created'),
            'canExport' => $user !== null && $this->grants->allows($user, 'export'),
            'canReport' => $user !== null && $this->grants->allows($user, 'report'),
            'canUpdate' => $user !== null && $this->grants->allows($user, 'update'),
            'changesSince' => now()->toIso8601String(),
        ]);
    }

    public function changes(Request $request): JsonResponse
    {
        $since = (string) $request->validate([
            'since' => ['required', 'date'],
        ])['since'];
        $result = $this->client()->getEvents(['updated_since' => $since]);
        $total = (int) ($result->data['meta']['total'] ?? 0);

        return response()->json([
            'ok' => $result->ok,
            'changed' => $result->ok && $total > 0,
            'total' => $total,
        ]);
    }

    public function show(int $event): JsonResponse
    {
        $result = $this->client()->getEvent($event);
        $status = $result->status > 0 ? $result->status : 502;

        return response()->json([
            'ok' => $result->ok,
            'status' => $result->status,
            'message' => $result->message,
            'event' => $result->data['event'] ?? null,
            'errors' => $result->errors,
        ], $result->ok ? 200 : $status);
    }

    public function store(StoreObservatoryEventRequest $request): RedirectResponse
    {
        $photos = $request->hasFile('photo') ? [$request->file('photo')] : [];
        $result = $this->client()->createEvent($request->zentraPayload(), $photos);

        if (! $result->ok) {
            return back()->withInput()->with('observatory.error', $result->message)->with('observatory.errors', $result->errors);
        }

        return redirect()
            ->route('observatory.index', $request->only(['q', 'status', 'from', 'to', 'installation_id', 'page']))
            ->with('observatory.created', [
                'status' => $result->status,
                'report_id' => $result->data['report']['id'] ?? ($result->data['id'] ?? null),
                'folio' => $result->data['folio'] ?? ($result->data['report']['folio'] ?? null),
                'merged' => (bool) ($result->data['merged'] ?? ($result->data['report']['merged'] ?? false)),
                'event_id' => $result->data['report']['event_id'] ?? ($result->data['event_id'] ?? null),
            ]);
    }

    public function update(UpdateObservatoryEventRequest $request, int $event): RedirectResponse
    {
        $result = $this->client()->updateEvent($event, $request->zentraPayload());

        if (! $result->ok) {
            return back()
                ->withInput()
                ->with('observatory.error', $result->message)
                ->with('observatory.errors', $result->errors)
                ->with('observatory.event_id', $event);
        }

        $folio = $result->data['event']['folio'] ?? (string) $event;

        return back()->with('status', 'Evento '.$folio.' actualizado en Zentra.');
    }

    public function export(Request $request, string $format): Response|RedirectResponse
    {
        abort_unless(in_array($format, ['csv', 'json'], true), 404);

        $result = $this->client()->exportEvents($format, $this->filters($request));

        if (! $result->ok) {
            return back()->with('observatory.error', $result->message);
        }

        $contentType = $result->contentType !== ''
            ? $result->contentType
            : ($format === 'csv' ? 'text/csv' : 'application/json');

        return response($result->body, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="'.$result->filename.'"',
        ]);
    }

    private function allEvents(ZentraObservatoryClient $client): ZentraApiResult
    {
        $first = $client->getEvents(['page' => 1]);
        if (! $first->ok || ! is_array($first->data['data'] ?? null)) {
            return $first;
        }

        $rows = $first->data['data'];
        $last = (int) ($first->data['meta']['last_page'] ?? 1);
        for ($page = 2; $page <= $last && $page <= 40; $page++) {
            $next = $client->getEvents(['page' => $page]);
            if (! $next->ok || ! is_array($next->data['data'] ?? null)) {
                break;
            }
            $rows = array_merge($rows, $next->data['data']);
        }

        $data = $first->data;
        $data['data'] = $rows;

        return new ZentraApiResult($first->ok, $first->status, $data, $first->message, $first->errors, $first->latencyMs);
    }

    private function client(): ZentraObservatoryClient
    {
        return ZentraObservatoryClient::make((string) config('zentra.token'));
    }

    /**
     * @return array{url: string, latency_ms: int, online: bool, status: int, message: string, governance: string}
     */
    private function connection(ZentraApiResult $probe): array
    {
        $token = (string) config('zentra.token');

        return [
            'url' => (string) config('zentra.base_url'),
            'latency_ms' => $probe->latencyMs,
            'online' => $probe->ok,
            'status' => $probe->status,
            'message' => $probe->ok ? 'Conexión establecida' : $probe->message,
            'governance' => $token === '' ? 'Sin clave' : 'Clave API',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'status' => ['nullable', 'string', 'in:nuevo,en_atencion,cerrado'],
            'installation_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return [
            'q' => trim((string) ($validated['q'] ?? '')),
            'from' => $validated['from'] ?? '',
            'to' => $validated['to'] ?? '',
            'status' => $validated['status'] ?? '',
            'installation_id' => $validated['installation_id'] ?? '',
            'page' => $validated['page'] ?? '',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, last: int, scope: string, q: string}
     */
    private function riskPage(Request $request, array $rows): array
    {
        $q = trim((string) $request->query('colegio', ''));
        $scope = $request->query('riesgo') === 'todas' ? 'todas' : 'altas';
        $needle = mb_strtolower($q);
        $filtered = array_values(array_filter($rows, function (array $risk) use ($scope, $needle): bool {
            $band = (string) ($risk['band'] ?? '');
            if ($scope === 'altas' && ! in_array($band, ['ALTO', 'CRITICO'], true)) {
                return false;
            }
            if ($needle === '') {
                return true;
            }

            return str_contains(mb_strtolower((string) ($risk['name'] ?? '')), $needle);
        }));
        $rank = ['CRITICO' => 0, 'ALTO' => 1, 'MEDIO' => 2, 'BAJO' => 3];
        usort($filtered, function (array $left, array $right) use ($rank): int {
            $band = ($rank[(string) ($left['band'] ?? '')] ?? 9) <=> ($rank[(string) ($right['band'] ?? '')] ?? 9);

            return $band !== 0 ? $band : strcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
        });

        $perPage = 12;
        $total = count($filtered);
        $last = max(1, (int) ceil($total / $perPage));
        $page = min($last, max(1, (int) $request->query('riesgo_page', 1)));

        return [
            'rows' => array_slice($filtered, ($page - 1) * $perPage, $perPage),
            'total' => $total,
            'page' => $page,
            'last' => $last,
            'scope' => $scope,
            'q' => $q,
        ];
    }
}
