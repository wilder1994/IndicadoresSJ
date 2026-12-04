<?php

declare(strict_types=1);

namespace App\Services\Observatorio;

use App\Models\User;
use App\Support\Observatorio\ObservatoryGrants;
use Illuminate\Support\Facades\Cache;

final class ObservatoryGrantService
{
    /**
     * @return list<string>
     */
    public function ceiling(): array
    {
        return Cache::remember('zentra.api_abilities.v1', 60, function (): array {
            $result = ZentraObservatoryClient::make()->abilities();
            $listed = $result->data['api_abilities'] ?? null;
            if (! $result->ok || ! is_array($listed)) {
                return ObservatoryGrants::ALL;
            }

            if (in_array('*', $listed, true)) {
                return ObservatoryGrants::ALL;
            }

            $abilities = array_map('strval', $listed);
            $grants = [];
            foreach (ObservatoryGrants::REQUIRES as $grant => $needed) {
                if (array_diff($needed, $abilities) === []) {
                    $grants[] = $grant;
                }
            }

            return $grants;
        });
    }

    /**
     * @return list<string>
     */
    public function allowed(User $user): array
    {
        return array_values(array_intersect($user->observatoryGrants(), $this->ceiling()));
    }

    public function allows(User $user, string $grant): bool
    {
        return in_array($grant, $this->allowed($user), true);
    }

    /**
     * @param  list<string>  $requested
     * @return list<string>
     */
    public function retain(array $requested): array
    {
        return array_values(array_intersect($requested, $this->ceiling(), ObservatoryGrants::ALL));
    }
}
