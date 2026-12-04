<?php

declare(strict_types=1);

namespace App\Services\Observatorio;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\ResponseInterface;

final class ZentraObservatoryClient
{
    public function __construct(private readonly Client $http)
    {
    }

    public static function make(?string $token = null): self
    {
        $base = (string) config('zentra.base_url');

        return new self(new Client([
            'base_uri' => $base === '' ? 'http://localhost' : $base.'/',
            'timeout' => max(1, (int) config('zentra.timeout', 15)),
            'http_errors' => false,
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.($token ?? (string) config('zentra.token')),
            ],
        ]));
    }

    public function abilities(): ZentraApiResult
    {
        return $this->request('GET', 'api/auth/me');
    }

    public function getRisks(): ZentraApiResult
    {
        return $this->request('GET', 'api/observatory/risks');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function getEvents(array $filters = []): ZentraApiResult
    {
        return $this->request('GET', 'api/observatory/events', [
            'query' => $this->eventQuery($filters),
        ]);
    }

    public function getEvent(int $id): ZentraApiResult
    {
        return $this->request('GET', 'api/observatory/events/'.$id);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<\Illuminate\Http\UploadedFile>  $photos
     */
    public function createEvent(array $payload, array $photos = []): ZentraApiResult
    {
        if ($photos === []) {
            return $this->request('POST', 'api/observatory/events', [
                'json' => $payload,
            ]);
        }

        $multipart = [];
        foreach ($payload as $name => $value) {
            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }
            $multipart[] = ['name' => (string) $name, 'contents' => (string) $value];
        }

        foreach ($photos as $photo) {
            $multipart[] = [
                'name' => 'photos[]',
                'contents' => fopen($photo->getRealPath(), 'r'),
                'filename' => $photo->getClientOriginalName(),
                'headers' => ['Content-Type' => $photo->getMimeType() ?: 'image/jpeg'],
            ];
        }

        return $this->request('POST', 'api/observatory/events', [
            'multipart' => $multipart,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateEvent(int $id, array $payload): ZentraApiResult
    {
        return $this->request('PATCH', 'api/observatory/events/'.$id, [
            'json' => $payload,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportEvents(string $format, array $filters = []): ZentraApiResult
    {
        $accept = $format === 'csv' ? 'text/csv, application/json' : 'application/json';

        return $this->request('GET', 'api/observatory/events/export', [
            'query' => $this->eventQuery($filters, ['format' => $format]),
            'headers' => ['Accept' => $accept],
        ], true);
    }

    public function getSites(): ZentraApiResult
    {
        return $this->request('GET', 'api/observatory/sites');
    }

    /**
     * El listado no trae `contains_minor_media`; se consulta el detalle en paralelo.
     *
     * @param  list<array<string, mixed>>  $events
     * @return list<array<string, mixed>>
     */
    public function annotateMinorMedia(array $events): array
    {
        if ($events === [] || (string) config('zentra.base_url') === '') {
            return $events;
        }

        $flags = [];
        $requests = function () use ($events) {
            foreach ($events as $index => $event) {
                $id = (int) ($event['id'] ?? 0);
                if ($id > 0) {
                    yield $index => new Request('GET', 'api/observatory/events/'.$id);
                }
            }
        };

        $pool = new Pool($this->http, $requests(), [
            'concurrency' => 6,
            'fulfilled' => function (ResponseInterface $response, int|string $index) use (&$flags): void {
                if ($response->getStatusCode() !== 200) {
                    return;
                }

                $json = json_decode((string) $response->getBody(), true);
                $reports = is_array($json) ? ($json['event']['reports'] ?? []) : [];
                $flags[$index] = is_array($reports) && collect($reports)->contains(
                    fn (mixed $report): bool => is_array($report) && ($report['contains_minor_media'] ?? false) === true
                );
            },
            'rejected' => static function (): void {
            },
        ]);
        $pool->promise()->wait();

        foreach ($events as $index => $event) {
            $events[$index]['contains_minor_media'] = (bool) ($flags[$index] ?? false);
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function request(string $method, string $uri, array $options = [], bool $binary = false): ZentraApiResult
    {
        $started = hrtime(true);

        if ((string) config('zentra.base_url') === '') {
            return $this->failure(0, 'Configura ZENTRA_BASE_URL antes de consultar el Observatorio.', $started);
        }

        try {
            $response = $this->http->request($method, $uri, $options);
        } catch (GuzzleException $exception) {
            return $this->failure(0, 'No se alcanzó Zentra. Revisa la URL y que el sitio esté levantado.', $started);
        }

        return $this->interpret($response, $started, $binary);
    }

    private function interpret(ResponseInterface $response, int $started, bool $binary): ZentraApiResult
    {
        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        $latency = $this->elapsed($started);
        $contentType = $response->getHeaderLine('Content-Type');
        $decoded = json_decode($raw, true);
        $data = is_array($decoded) ? $decoded : [];

        if ($status >= 200 && $status < 300) {
            $filename = $this->filename($response, $contentType);

            return new ZentraApiResult(true, $status, $data, 'OK', [], $latency, $binary ? $raw : '', $contentType, $filename);
        }

        return new ZentraApiResult(
            false,
            $status,
            $data,
            $this->messageFor($status, $data),
            $this->errorsFor($data),
            $latency,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function messageFor(int $status, array $data): string
    {
        $apiMessage = is_string($data['message'] ?? null) ? $data['message'] : '';

        return match ($status) {
            401 => 'Credencial rechazada (401). Revisa el token del Observatorio.',
            403 => $apiMessage !== '' ? 'Sin permiso (403): '.$apiMessage : 'Sin permiso para esta operación (403).',
            422 => $apiMessage !== '' ? $apiMessage : 'Zentra rechazó el payload (422).',
            429 => 'Zentra limitó la tasa de consultas (429). Espera un momento y reintenta.',
            500, 502, 503, 504 => 'Zentra respondió un error interno ('.$status.').',
            default => $apiMessage !== '' ? $apiMessage : ('Respuesta no exitosa de Zentra ('.$status.').'),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, list<string>>
     */
    private function errorsFor(array $data): array
    {
        $errors = $data['errors'] ?? [];
        if (! is_array($errors)) {
            return [];
        }

        $normalized = [];
        foreach ($errors as $field => $messages) {
            $list = is_array($messages) ? $messages : [$messages];
            $normalized[(string) $field] = array_values(array_map('strval', $list));
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function eventQuery(array $filters, array $extra = []): array
    {
        $query = array_merge([
            'q' => $filters['q'] ?? null,
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'status' => $filters['status'] ?? null,
            'client_id' => $filters['client_id'] ?? null,
            'installation_id' => $filters['installation_id'] ?? null,
            'page' => $filters['page'] ?? null,
            'updated_since' => $filters['updated_since'] ?? null,
        ], $extra);

        return array_filter($query, static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    private function filename(ResponseInterface $response, string $contentType): string
    {
        $disposition = $response->getHeaderLine('Content-Disposition');
        if (preg_match('/filename="?([^";]+)"?/', $disposition, $matches) === 1) {
            return $matches[1];
        }

        return str_contains($contentType, 'csv') ? 'observatorio-eventos.csv' : 'observatorio-eventos.json';
    }

    private function failure(int $status, string $message, int $started): ZentraApiResult
    {
        return new ZentraApiResult(false, $status, [], $message, [], $this->elapsed($started));
    }

    private function elapsed(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
