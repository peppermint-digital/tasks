<?php

use Peppermint\Tasks\Sources\SourceFailure;
use Peppermint\Tasks\Sources\TaskSourceRegistry;
use Peppermint\Tasks\Tests\Support\ErfundeneQuelle;

/*
 * Ein Ausfall beim ANMELDEN einer Quelle — und die Ernte sagt es (Bug #1513).
 *
 * Eine Quelle, die nie angemeldet wurde, fehlt in jeder Liste, ohne eine Spur
 * zu hinterlassen. Wer anmeldet, meldet den Ausfall deshalb mit
 * `failedToRegister()`; die Ernte traegt ihn und nennt sich unvollstaendig.
 * „Nabe" steht in den Tests fuer die Gegenstelle, die nicht zu fragen war; ihr
 * Schluessel darf nie der einer echten Quelle sein (Bug #1523).
 */

const AUSGEFALLEN = 'nabe';

it('meldet nur die Liste unvollständig, deren Frage ausgefallen ist', function () {
    schluesselNabeFaelltAus(['persons']);

    $register = app(TaskSourceRegistry::class);

    expect($register->harvest(1)->complete())->toBeFalse()
        ->and($register->harvest(1)->failures[AUSGEFALLEN]->reason)->toBe(SourceFailure::UNREACHABLE)
        ->and($register->collectForSubject('order', 7)->complete())->toBeTrue();
});

it('laesst den Ausfall weg, wenn er ausdrücklich abgewählt ist', function () {
    schluesselNabeFaelltAus();

    expect(app(TaskSourceRegistry::class)->harvest(1, [AUSGEFALLEN])->complete())->toBeTrue();
});

/** Die eigene Quelle des Managers, nachgestellt — gleicher Schlüssel, gleiche Frage. */
function schluesselEigeneQuelle(bool $faellt = false): void
{
    app(TaskSourceRegistry::class)->register(new ErfundeneQuelle('ai-brain', [], $faellt));
}

function schluesselNabeFaelltAus(array $listen = ['persons', 'subjects']): void
{
    $register = app(TaskSourceRegistry::class);

    foreach ($listen as $liste) {
        $register->failedToRegister(new SourceFailure(AUSGEFALLEN, 'nicht erreichbar', SourceFailure::UNREACHABLE), $liste);
    }
}

/**
 * 1. Der Kern des Bugs: ein Schlüssel in `ok` und in `failures`.
 */
it('fuehrt den Ausfall nicht unter dem Schluessel einer Quelle, die geantwortet hat', function () {
    schluesselNabeFaelltAus();
    schluesselEigeneQuelle();

    $ernte = app(TaskSourceRegistry::class)->harvest(1);

    expect($ernte->ok)->toBe(['ai-brain'])
        ->and(array_keys($ernte->failures))->toBe([AUSGEFALLEN])
        // Der allgemeine Satz, nicht nur dieser Fall: Kein Schlüssel steht in
        // beiden Listen.
        ->and(array_intersect($ernte->ok, array_keys($ernte->failures)))->toBe([])
        ->and($ernte->complete())->toBeFalse();
});

/**
 * 2. Fällt die eigene Quelle beim Ernten aus, stehen BEIDE Ausfälle da.
 *
 * Vorher galt `??=`: Der Ernte-Ausfall von `ai-brain` ging vor, und der
 * Anmelde-Ausfall der Nabe unter demselben Schlüssel fiel weg. Zwei Gründe,
 * zwei Zeilen — die Person soll beide lesen können.
 */
it('verdeckt den Anmelde-Ausfall nicht mit dem Ausfall der eigenen Quelle', function () {
    schluesselNabeFaelltAus();
    schluesselEigeneQuelle(faellt: true);

    $ernte = app(TaskSourceRegistry::class)->harvest(1);

    expect(array_keys($ernte->failures))->toEqualCanonicalizing(['ai-brain', AUSGEFALLEN]);
});

/**
 * 3. Wer die eigene Quelle abwählt, wählt die Nabe nicht mit ab.
 */
it('laesst den Anmelde-Ausfall stehen, wenn nur die eigene Quelle abgewaehlt ist', function () {
    schluesselNabeFaelltAus();
    schluesselEigeneQuelle();
    app(TaskSourceRegistry::class)->register(new ErfundeneQuelle('verwaltung'));

    $ernte = app(TaskSourceRegistry::class)->harvest(1, ['ai-brain']);

    expect($ernte->ok)->toBe(['verwaltung'])
        ->and(array_keys($ernte->failures))->toBe([AUSGEFALLEN]);
});

/**
 * 4. Nur das Eigene gefragt — dann ist der Anmelde-Ausfall belanglos.
 *
 * So fragt der Manager, wenn in der Maske das eigene System gewählt ist:
 * `skip` = alle Schlüssel des Registers. Diese Ernte hat das Register nicht
 * gebraucht und darf sich vollständig nennen; sonst verlöre die Maske ihr
 * „hier ist nichts offen" für Aufgaben, die die Nabe nie berührt haben.
 */
it('meldet den Anmelde-Ausfall nicht, wenn die Ernte alles abgewaehlt und niemanden gefragt hat', function () {
    schluesselNabeFaelltAus();
    schluesselEigeneQuelle();

    $register = app(TaskSourceRegistry::class);
    $ernte = $register->harvest(1, array_keys($register->all()));

    expect($ernte->ok)->toBe([])
        ->and($ernte->failures)->toBe([])
        ->and($ernte->complete())->toBeTrue();
});

/**
 * 5. Die Gegenprobe zu 4: Ist die Nabe ganz weg, steht oft NIEMAND im
 * Register. Dann hat auch niemand etwas abgewählt — und gerade dann ist der
 * Ausfall die ganze Auskunft (#1513). Ein `skip` mit Schlüsseln, die es gar
 * nicht gibt, ändert daran nichts.
 */
it('meldet den Anmelde-Ausfall weiter, wenn das Register leer ist, auch mit skip', function () {
    schluesselNabeFaelltAus();

    $register = app(TaskSourceRegistry::class);

    expect($register->all())->toBe([])
        ->and(array_keys($register->harvest(1)->failures))->toBe([AUSGEFALLEN])
        ->and(array_keys($register->harvest(1, ['crm'])->failures))->toBe([AUSGEFALLEN])
        ->and(array_keys($register->collectForSubject('order', 7, ['crm'])->failures))->toBe([AUSGEFALLEN]);
});
