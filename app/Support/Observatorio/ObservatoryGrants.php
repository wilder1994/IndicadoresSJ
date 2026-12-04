<?php

declare(strict_types=1);

namespace App\Support\Observatorio;

final class ObservatoryGrants
{
    public const VIEW = 'view';

    public const EXPORT = 'export';

    public const REPORT = 'report';

    public const UPDATE = 'update';

    /** @var list<string> */
    public const ALL = [
        self::VIEW,
        self::EXPORT,
        self::REPORT,
        self::UPDATE,
    ];

    /** @var array<string, list<string>> */
    public const REQUIRES = [
        self::VIEW => ['observatory.events.read'],
        self::EXPORT => ['observatory.events.read'],
        self::REPORT => ['observatory.events.write'],
        self::UPDATE => ['observatory.events.write'],
    ];

    /** @var array<string, string> */
    public const LABELS = [
        self::VIEW => 'Ver el observatorio',
        self::EXPORT => 'Exportar',
        self::REPORT => 'Reportar',
        self::UPDATE => 'Actualizar eventos',
    ];
}
