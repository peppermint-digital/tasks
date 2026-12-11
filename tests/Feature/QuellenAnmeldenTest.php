<?php

use Peppermint\Tasks\Sources\TaskSourceRegistry;
use Peppermint\Tasks\Tests\Support\ErfundenerAnmelder;
use Peppermint\Tasks\Tests\Support\ErfundeneQuelle;

/*
 * Was in `config('tasks.sources')` stehen darf.
 *
 * Ein Eintrag ist eine Quelle ODER ein Anmelder, der mehrere meldet, wenn
 * deren Anzahl erst zur Laufzeit feststeht.
 */

it('nimmt einen Anmelder in config(tasks.sources) an und meldet dessen Quellen', function () {
    ErfundenerAnmelder::$je = [0 => ['crm', 'manager']];
    config()->set('tasks.sources', [ErfundenerAnmelder::class]);
    app()->forgetInstance(TaskSourceRegistry::class);

    // Zwei Quellen aus EINEM Konfigurationseintrag.
    expect(array_keys(app(TaskSourceRegistry::class)->all()))->toBe(['crm', 'manager']);
});

it('nimmt weiterhin eine einfache Quelle in der Konfiguration an', function () {
    config()->set('tasks.sources', [ErfundeneQuelle::class]);
    app()->forgetInstance(TaskSourceRegistry::class);

    // Gegenprobe: Der neue Weg darf den alten nicht verdrängen — jede
    // bestehende Quelle in jedem Produkt steht so in der Konfiguration.
    expect(array_keys(app(TaskSourceRegistry::class)->all()))->toBe(['fremd']);
});

it('sagt bei einem Eintrag, der keines von beidem ist, laut Bescheid', function () {
    config()->set('tasks.sources', [stdClass::class]);
    app()->forgetInstance(TaskSourceRegistry::class);

    // Ein Tippfehler in `config/tasks.php` taucht sonst viel später als
    // fehlende Methode an etwas auf, das dort niemand erwartet hat.
    expect(fn () => app(TaskSourceRegistry::class))
        ->toThrow(InvalidArgumentException::class, 'does not extend');
});
