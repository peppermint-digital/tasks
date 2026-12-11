<?php

namespace Peppermint\Tasks\Tests\Support;

use Illuminate\Support\Facades\Auth;
use Peppermint\Tasks\Sources\MeldetQuellenAn;
use Peppermint\Tasks\Sources\TaskSourceRegistry;

/**
 * Meldet je angemeldeter Person andere Quellen an — wie ein Produkt, dessen
 * Nachbarn von der Freigabe dieser Person abhaengen. `0` = niemand angemeldet.
 */
class ErfundenerAnmelder implements MeldetQuellenAn
{
    /** @var array<int, array<int, string>> */
    public static array $je = [];

    /** Wie oft gefragt wurde — steht fuer den Netzaufruf, den es kosten wuerde. */
    public static int $gefragt = 0;

    public function anmelden(TaskSourceRegistry $register): void
    {
        self::$gefragt++;

        foreach (self::$je[Auth::id() ?? 0] ?? [] as $schluessel) {
            $register->register(new ErfundeneQuelle($schluessel));
        }
    }
}
