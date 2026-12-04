<?php

declare(strict_types=1);

namespace App\Bootstrap;

use Illuminate\Contracts\Foundation\Application;

final class RefreshStaleConfiguration
{
    public function bootstrap(Application $app): void
    {
        $cache = $app->bootstrapPath('cache/config.php');
        $env = $app->environmentPath().DIRECTORY_SEPARATOR.$app->environmentFile();

        if (! is_file($cache) || ! is_file($env)) {
            return;
        }

        if (filemtime($env) <= filemtime($cache)) {
            return;
        }

        @unlink($cache);
    }
}
