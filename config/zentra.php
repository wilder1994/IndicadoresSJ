<?php

return [
    'base_url' => rtrim((string) env('ZENTRA_BASE_URL', ''), '/'),
    'token' => (string) env('ZENTRA_API_TOKEN', ''),
    'timeout' => (int) env('ZENTRA_TIMEOUT', 15),
];
