<?php

declare(strict_types=1);

namespace App\Services\Observatorio;

final class ZentraApiResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public readonly bool $ok,
        public readonly int $status,
        public readonly array $data,
        public readonly string $message,
        public readonly array $errors,
        public readonly int $latencyMs,
        public readonly string $body = '',
        public readonly string $contentType = '',
        public readonly string $filename = '',
    ) {
    }
}
