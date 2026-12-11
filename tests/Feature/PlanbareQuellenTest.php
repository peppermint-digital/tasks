<?php

use Peppermint\Tasks\Exceptions\ForeignSourceFailed;
use Peppermint\Tasks\Exceptions\InvalidTimeSpan;
use Peppermint\Tasks\Sources\PlannedBlock;
use Peppermint\Tasks\Sources\PlansForeignTasks;
use Peppermint\Tasks\Sources\RemoteTaskSource;
use Peppermint\Tasks\Sources\SourceFailure;
use Peppermint\Tasks\Sources\TaskSource;
use Peppermint\Tasks\Sources\TaskSourceRegistry;
use Peppermint\Tasks\Sources\TimeSpan;
use Peppermint\Tasks\Tests\Support\ErfundenePlanquelle;
use Peppermint\Tasks\Tests\Support\ErfundeneQuelle;
use Peppermint\Tasks\Tests\Support\ErfundeneSchreibquelle;
use Peppermint\Tasks\Tests\Support\Person;

/*
| Eine fremde Aufgabe einplanen — der Vertrag (#9898, Schritt 1).
|
| Bis zum 16.11.2026 konnte kein Produkt in ein anderes schreiben: Die Quellen
| waren rein lesend, und die schreibende
| Haelfte eines Aufgabenvertrags gab es im ganzen Verbund nur in AI Brain —
| der Nabe, nicht einem Produkt. Eine Maske, die „welches System, dann welche
| Aufgabe" fragt, endete damit genau dort, wo sie den Zeitraum hinschreiben
| muesste.
|
| Die Formentscheidung dahinter ist ein ZUSAETZLICHER Vertrag, per `instanceof`
| gefragt, und nicht eine Erweiterung von `WritableTaskSource`: Abstrakte
| Methoden hinzuzufuegen braeche jede Umsetzung, und AI Brain hat eine.
|
| Der Preis dieser Form steht im Wiki, und er ist der Grund, warum die
| Waechtertests unten keine Zierde sind: Ein optionaler Vertrag bricht nichts,
| er FEHLT nur. In AI Brain setzte `BrainWerkzeugquelle` den Suchvertrag der
| Werkzeugleiste nicht um, und niemand merkte es — die Masken gingen auf, die
| Trefferliste blieb leer. Ohne Waechtertest ist die Entscheidung eine Meinung.
*/

/*
|--------------------------------------------------------------------------
| Der Wächter — über jede registrierte Quelle, nicht über eine erfundene
|--------------------------------------------------------------------------
*/

it('nennt jede ausgelieferte Quellenklasse entweder planbar oder ausdruecklich nicht', function () {
    // Die gelesene Menge wird AUFGEZAEHLT und nicht geraten — rekursiv über
    // das Verzeichnis. Eine namentliche Liste im Test wäre eine zweite Liste,
    // und die zweite Liste pflegt niemand (Wiki „Wächtertests: erst messen,
    // dann festhalten — und die gelesene Menge hinterfragen").
    $gefunden = quellenklassenDesPakets();

    expect($gefunden)->toContain(RemoteTaskSource::class);
    expect(count($gefunden))->toBeGreaterThan(0,
        'Findet der Waechter fast nichts, zeigt er ins Leere — etwa nach einer Umbenennung.');

    expect(pruefePlanungsvertrag($gefunden))->toBe([],
        'Eine neue Quelle muss sich entscheiden: Planung umsetzen oder in der '
        .'Ausnahmeliste begruenden. Lautlos fehlen darf der Vertrag nicht.');
});

it('schlaegt an, wenn eine Quelle den Vertrag nicht hat und auch nicht genannt ist', function () {
    // Die Gegenprobe. Ohne sie weiss niemand, ob der Wächter oben seine Regel
    // wirklich prüft oder etwas anderes — zwei Wächter an einem Tag waren
    // schon grün, während die Regel auf dem Gerät nicht stimmte.
    $erfunden = ErfundeneQuelle::class;

    expect(pruefePlanungsvertrag([$erfunden]))->toBe([$erfunden]);
});

/**
 * Jede konkrete Quellenklasse, die dieses Paket ausliefert.
 *
 * Aus dem Verzeichnis, nicht aus einer Aufzählung: Was der Wächter nicht
 * liest, existiert für ihn nicht. `src/` ganz und nicht `src/Sources/` —
 * eine Quelle darf überall liegen, und die Annahme „sie liegt im
 * Quellen-Ordner" ist genau die Sorte Annahme, die einen Wächter ins Leere
 * zeigen lässt.
 *
 * @return array<int, class-string<TaskSource>>
 */
function quellenklassenDesPakets(): array
{
    $wurzel = dirname(__DIR__, 2).'/src';

    $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel));

    $klassen = [];

    foreach ($dateien as $datei) {
        if (! $datei->isFile() || $datei->getExtension() !== 'php') {
            continue;
        }

        $relativ = substr($datei->getPathname(), strlen($wurzel) + 1, -4);
        $klasse = 'Peppermint\\Tasks\\'.str_replace('/', '\\', $relativ);

        if (! class_exists($klasse)) {
            continue;
        }

        $spiegel = new ReflectionClass($klasse);

        // Abstrakte zählen nicht: `TaskSource` und `WritableTaskSource` sind
        // die Verträge selbst, und ein Vertrag setzt keinen zweiten um.
        if ($spiegel->isAbstract() || ! $spiegel->isSubclassOf(TaskSource::class)) {
            continue;
        }

        $klassen[] = $klasse;
    }

    sort($klassen);

    return $klassen;
}

/**
 * Welche der übergebenen Quellen den Planungsvertrag lautlos vermissen.
 *
 * Die Ausnahmen stehen ausdrücklich IM Test und nicht in einer
 * Konfigurationsdatei daneben — damit die Entscheidung im Diff sichtbar ist.
 * Das ist die Lehre aus dem Navigations-Wächter (Bug #5868): Eine Ausnahme,
 * die man nicht im Diff sieht, ist eine Ausnahme, die niemand mehr prüft.
 *
 * @param  array<int, class-string>  $klassen
 * @return array<int, class-string>
 */
function pruefePlanungsvertrag(array $klassen): array
{
    $ohnePlanung = [
        // Sein eigener Klassenkopf sagt es: „Read-only, deliberately, in this
        // round … building it along the way would mean shipping a write path
        // into other people's systems that nothing has exercised." Diese
        // Quelle spricht über `RemoteTaskSystem` mit beliebigen Transporten;
        // ihr einen Schreibweg zu geben, den kein Produkt benutzt, wäre genau
        // der ungemessene Weg, den sie ablehnt.
        RemoteTaskSource::class => 'lesend, ausdruecklich — siehe Klassenkopf',
    ];

    return array_values(array_filter(
        $klassen,
        static fn (string $klasse) => ! is_a($klasse, PlansForeignTasks::class, true)
            && ! array_key_exists($klasse, $ohnePlanung),
    ));
}

/*
|--------------------------------------------------------------------------
| Der Registerfilter
|--------------------------------------------------------------------------
*/

it('haelt eine Quelle ohne Planungsvertrag aus der Planungsliste heraus', function () {
    // Der Kern der Formentscheidung: Schreiben und Planen sind ZWEI Tatsachen
    // über ein Produkt. Eine Quelle, in die man schreiben darf, ist deshalb
    // nicht automatisch eine, in der man Zeit einplanen kann — die Verwaltung
    // ist der umgekehrte Fall und nimmt keine neue Aufgabe von draussen an.
    $register = new TaskSourceRegistry;
    $register->register(new ErfundeneQuelle('nur-lesen'));
    $register->register(new ErfundeneSchreibquelle('nur-schreiben'));
    $register->register(new ErfundenePlanquelle('darf-planen'));

    expect(array_keys($register->plannable()))->toBe(['darf-planen'])
        ->and($register->all())->toHaveCount(3);
});

it('nennt ein System planbar, auch wenn es gerade nicht erreichbar ist — der Grund kommt beim Versuch', function () {
    // Umgeschrieben mit #10056. Bis zum 19.11.2026 stand hier das GEGENTEIL:
    // „bietet zum Planen nichts an, was gar nicht erreichbar ist", weil
    // `plannable()` auf `available()` aufbaute. Das war die strengere Lesart,
    // aber die falsche: `isAvailable()` fragt das Faehigkeits-Register, und
    // die Bruecke bildet dort Nabe weg, Fehlerantwort, fehlende Freigabe und
    // fehlende Faehigkeit auf DIESELBE leere Liste ab. Ein System
    // verschwand damit aus der Maske, und niemand konnte mehr sagen, ob man
    // warten oder jemanden holen muss.
    //
    // „Laesst sich aus diesem System ueberhaupt einplanen?" ist lokal und
    // statisch — `instanceof` —, und „hat es geklappt?" beantwortet der
    // Versuch, samt Grund. 
    $register = new TaskSourceRegistry;
    $register->register(new ErfundenePlanquelle('weg', verfuegbar: false));

    expect(array_keys($register->plannable()))->toBe(['weg'])
        // Die lesende Seite bleibt, wie sie ist: Aufgaben eines Systems, das
        // nicht antwortet, werden weiter nicht gefragt.
        ->and($register->available())->toBeEmpty();
});

it('filtert die drei Vorgaenge nicht vorab, sondern laesst sie beim Versuch scheitern', function () {
    // Umgeschrieben mit #10056. Vorher hiess dieser Test „trennt die drei
    // Vorgaenge, statt sie zu einem Schalter zu machen" und erwartete, dass
    // `plannableFor(create)` die Verwaltung herausfiltert — ueber `offers()`,
    // also ueber das Netz. Dieselbe Antwort `false` steht dort aber auch fuer
    // „Nabe weg" und „Freigabe fehlt", und die Maske haette die Verwaltung
    // in allen drei Faellen gleich stumm weggelassen.
    //
    // Die drei Vorgaenge bleiben getrennt — im Vertrag (drei Faehigkeiten,
    // kein Schalter) und in `offers()`, das weiter misst, was die Gegenseite
    // gerade anbietet. Nur fragt die Liste einer Maske es nicht mehr VOR dem
    // Zeichnen: Das Nein kommt aus `plan()`, als `not_offered`.
    $verwaltung = new ErfundenePlanquelle('nur-aendern', vorgaenge: [
        PlansForeignTasks::CAPABILITY_UPDATE,
        PlansForeignTasks::CAPABILITY_DELETE,
    ]);
    $register = new TaskSourceRegistry;
    $register->register($verwaltung);

    foreach (PlansForeignTasks::CAPABILITIES as $vorgang) {
        expect(array_keys($register->plannableFor($vorgang)))->toBe(['nur-aendern']);
    }

    expect($verwaltung->offers(PlansForeignTasks::CAPABILITY_CREATE))->toBeFalse()
        ->and($verwaltung->offers(PlansForeignTasks::CAPABILITY_UPDATE))->toBeTrue();
});

it('wirft bei einem Vorgang, den es nicht gibt, statt eine leere Liste zu liefern', function () {
    // Eine leere Liste waere die falsche Antwort in der einen Form, die man
    // nicht sehen kann: Die Maske zeigte kein System und das liest sich als
    // „niemand bietet das an" — eine Behauptung, keine Abwesenheit.
    $register = new TaskSourceRegistry;
    $register->register(new ErfundenePlanquelle);

    expect(fn () => $register->plannableFor('tasks.schedule.list'))
        ->toThrow(InvalidArgumentException::class);
});

/*
|--------------------------------------------------------------------------
| Der Zeitraum — und was NICHT mitgeht
|--------------------------------------------------------------------------
*/

it('schickt nur Beginn und Ende, keine Person und keine Art', function () {
    $zeitraum = new TimeSpan('2026-11-17T09:00:00+01:00', '2026-11-17T11:00:00+01:00');

    // Der wichtigere Teil des Vertrags ist, was NICHT uebertragen wird: keine
    // Person (sie reist am Komm-Layer mit — eine Kennung im Argument waere das
    // Recht, jemandem etwas in den Kalender zu schreiben), keine Art (jedes
    // System hat genau eine und nimmt seine eigene), kein Titel, kein
    // `all_day`, keine lokale Terminkennung.
    expect($zeitraum->toArray())->toBe([
        'starts_at' => '2026-11-17T09:00:00+01:00',
        'ends_at' => '2026-11-17T11:00:00+01:00',
    ]);
});

it('weist eine nackte Ortszeit ab, statt sie weiterzuschicken', function () {
    // Zweimal gemessen und beide Male teuer: erst UTC statt Anzeigezone — zwei
    // Stunden zu frueh in jedem fremd angelegten Termin —, dann die daraus
    // gezogene falsche Lehre. Eine Ortszeit ist die Sorte Angabe, bei der zwei
    // Systeme sich stillschweigend um zwei Stunden uneinig sind.
    expect(fn () => new TimeSpan('2026-11-17T09:00:00', '2026-11-17T11:00:00+01:00'))
        ->toThrow(InvalidTimeSpan::class);

    expect(fn () => new TimeSpan('2026-11-17T09:00:00+01:00', '2026-11-17 11:00:00'))
        ->toThrow(InvalidTimeSpan::class);

    // Ein bloses Datum ebenso: `strtotime` haette die Serverzone eingesetzt,
    // und das sieht aus wie eine Angabe.
    expect(fn () => new TimeSpan('2026-11-17', '2026-11-18'))
        ->toThrow(InvalidTimeSpan::class);
});

it('nimmt Z und eine Zone ohne Doppelpunkt an', function () {
    // Beides ist ISO-8601 mit Zone. Nur `+01:00` zu nehmen waere eine Regel
    // ueber die Schreibweise, nicht ueber die Aussage.
    expect(new TimeSpan('2026-11-17T08:00:00Z', '2026-11-17T10:00:00Z'))
        ->startsAt->toBe('2026-11-17T08:00:00Z')
        ->and(new TimeSpan('2026-11-17T09:00:00+0100', '2026-11-17T11:00:00+0100'))
        ->endsAt->toBe('2026-11-17T11:00:00+0100');
});

it('rechnet nicht um, sondern reicht die Zone durch, die gewaehlt wurde', function () {
    // Nach UTC umzurechnen hiesse, dem anderen System eine Zone zu nennen, die
    // niemand gewaehlt hat — der zweite der beiden gemessenen Fehlschlaege.
    $zeitraum = new TimeSpan('2026-11-17T09:00:00+01:00', '2026-11-17T11:00:00+01:00');

    expect($zeitraum->toArray()['starts_at'])->toBe('2026-11-17T09:00:00+01:00');
});

it('weist einen Zeitraum ab, der nicht nach seinem Beginn endet', function () {
    // Geplante Arbeit ist eine Spanne von Stunden. Ein Block ohne Dauer
    // zeichnete sich im Raster als Strich, den niemand greifen kann — und
    // saehe dabei wie ein gelungener Plan aus.
    expect(fn () => new TimeSpan('2026-11-17T11:00:00+01:00', '2026-11-17T09:00:00+01:00'))
        ->toThrow(InvalidTimeSpan::class);

    expect(fn () => new TimeSpan('2026-11-17T09:00:00+01:00', '2026-11-17T09:00:00+01:00'))
        ->toThrow(InvalidTimeSpan::class);
});

it('vergleicht ueber Zonen hinweg und nicht ueber die Zeichenkette', function () {
    // 09:00+02:00 ist FRUEHER als 09:30+01:00 — als Text gelesen waere das
    // Gegenteil plausibel. Ein Zeitraum ueber eine Zonengrenze (Reise,
    // Sommerzeitwechsel) ist kein erfundener Fall.
    expect(new TimeSpan('2026-11-17T09:00:00+02:00', '2026-11-17T09:30:00+01:00'))
        ->endsAt->toBe('2026-11-17T09:30:00+01:00');

    expect(fn () => new TimeSpan('2026-11-17T09:30:00+01:00', '2026-11-17T09:00:00+02:00'))
        ->toThrow(InvalidTimeSpan::class);
});

/*
|--------------------------------------------------------------------------
| Der Block, der zurueckkommt
|--------------------------------------------------------------------------
*/

it('liest die Terminzeile des anderen Systems und nicht die geschickte Anfrage', function () {
    // Dieselbe Regel wie bei `WritableTaskSource::create()`: Was zurueckkommt,
    // ist die Fassung des anderen Systems. Es wendet seine Art an, leitet den
    // Titel aus seiner eigenen Aufgabe ab und haengt seine Kennung an.
    $block = PlannedBlock::fromRow('crm', PlansForeignTasks::CAPABILITY_CREATE, [
        'id' => 42,
        'title' => 'Angebot Meier — Bearbeitung',
        'starts_at' => '2026-11-17T09:00:00+01:00',
        'ends_at' => '2026-11-17T11:00:00+01:00',
        'kind' => 'crm_task',
        'kind_label' => 'Aufgaben-Zeitblock',
        'url' => 'https://crm.test/deals/8',
        'all_day' => false,
        'user_email' => 'bastian@peppermint.test',
    ]);

    expect($block->title)->toBe('Angebot Meier — Bearbeitung')
        ->and($block->kind)->toBe('crm_task')
        // Die Art unuebersetzt: Sie gehoert dem System, das sie definiert hat.
        ->and($block->toArray()['kind_label'])->toBe('Aufgaben-Zeitblock')
        // Die Kennung traegt die Quelle davor. Eine lokale `calendar_events.id`
        // und eine fremde Blockkennung sind beide blanke Zahlen, und der
        // Vorgang, der die falsche nimmt, ist ein Loeschen.
        ->and($block->toArray()['id'])->toBe('crm:42')
        ->and($block->toArray()['foreign_id'])->toBe(42);
});

it('reicht durch, was das andere System sonst noch sagt', function () {
    // Ungefiltert, wie bei `ForeignTask`: Was das Haus des Nachbarn verlaesst,
    // entscheidet der NACHBAR in seinem antwortenden Werkzeug. Eine Liste
    // erlaubter Felder hier waere eine zweite Filterung an der falschen Stelle
    // — und jedes neue Anzeigefeld braeuchte eine Paketfreigabe.
    $block = PlannedBlock::fromRow('manager', PlansForeignTasks::CAPABILITY_CREATE, [
        'id' => 1,
        'starts_at' => '2026-11-17T09:00:00+01:00',
        'ends_at' => '2026-11-17T11:00:00+01:00',
        'all_day' => false,
        'location' => 'Buero',
        'user_email' => 'bastian@peppermint.test',
    ]);

    expect($block->extra)->toBe([
        'all_day' => false,
        'location' => 'Buero',
        'user_email' => 'bastian@peppermint.test',
    ]);
});

it('wirft tool_failed, wenn die Antwort kein Zeitblock ist', function () {
    // Waeren Beginn und Ende hier auffuellbar, kaeme aus einem sich falsch
    // verhaltenden System ein Objekt zurueck, das jede Typpruefung besteht und
    // im Raster als Eintrag ohne Stunden erscheint — und ein Mensch liest das
    // als „eingeplant".
    try {
        PlannedBlock::fromRow('crm', PlansForeignTasks::CAPABILITY_CREATE, [
            'id' => 42,
            'title' => 'Ohne Zeiten',
        ]);
        $fehler = null;
    } catch (ForeignSourceFailed $e) {
        $fehler = $e;
    }

    expect($fehler)->not->toBeNull()
        // Eine der VIER vorhandenen Fehlerklassen, keine fuenfte: „Es
        // antwortet, und die Antwort ist ein Fehler" ist genau dieser Fall.
        ->and($fehler->errorClass)->toBe(SourceFailure::TOOL_FAILED)
        ->and($fehler->errorClass)->toBeIn(SourceFailure::REASONS)
        // Und die Meldung nennt, WAS fehlte. „Die Antwort war ungueltig"
        // schickt jemanden suchen.
        ->and($fehler->getMessage())->toContain('starts_at')
        ->and($fehler->getMessage())->toContain('ends_at');
});
