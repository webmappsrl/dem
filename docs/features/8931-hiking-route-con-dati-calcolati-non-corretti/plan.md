> Ticket: oc:8931
> Stato: seguito, con 2 divergenze annotate in notes.md · approvato il 2026-12-09

# Verso della traccia nell'unione dei segmenti — piano

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** prima di `ST_LineMerge`, orientare le parti di una MultiLineString secondo l'ordine ricevuto, in `/api/v1/track` e in `/api/v1/feature-collection/point-matrix`.

**Architecture:** l'orientamento è una funzione PHP pura sulle coordinate GeoJSON (nessuna query), in una classe nuova. Il controller la usa in un metodo privato che unisce la geometria orientata con `ST_LineMerge` e, se il risultato non è una linea unica, ripete l'unione sulla geometria originale: così le geometrie con buchi si comportano esattamente come oggi.

**Tech Stack:** PHP 8.1+, Laravel, PostGIS, PHPUnit 10.

**Spec:** [overview.md](overview.md)

## Global Constraints

- Repo pubblico: nessun IP, log, dato di produzione o credenziale in codice, test o `docs/` (oc:8854).
- I test nuovi **non** chiamano `dem:delete` né `dem:import`: i test esistenti cancellano le tabelle DEM del database configurato.
- I test nuovi verificano verso e capi della linea, mai i valori di quota (oc:8854).
- «Coincide» vuol dire coordinate X e Y identiche (`==` sui float letti dal GeoJSON), come per `ST_LineMerge`; la Z si ignora.
- Commit (solo come istruzione, li fa il dev): `fix(oc:8931): ...`.

## Review Focus

- MultiLineString di due parti che formano un anello: la prima parte resta com'è ([R1](overview.md#r1)) — test in Task 1.
- Parti già in catena nell'ordine ricevuto: nessuna parte girata ([R2](overview.md#r2)) — test in Task 1.
- Parti con un buco tra loro: l'unione orientata non dà una linea unica e si usa la geometria originale ([R3](overview.md#r3), [R4](overview.md#r4)) — test in Task 2.
- Coordinate con Z (`[x, y, z]`) e senza Z (`[x, y]`) nella stessa geometria — test in Task 1.
- `LineString` in ingresso: restituita invariata ([R2](overview.md#r2)) — test in Task 1.

---

### Task 1: orientamento delle parti

Realizza la regola di [R1](overview.md#r1) e i casi invariati di [R2](overview.md#r2).

**Files:**
- Create: `app/Services/TrackGeometryOrienter.php`
- Test: `tests/Unit/TrackGeometryOrienterTest.php`

**Interfaces:**
- Produces: `App\Services\TrackGeometryOrienter::orient(array $geometry): array` — riceve il campo `geometry` di un GeoJSON (array associativo) e restituisce la stessa struttura; per `MultiLineString` con almeno due parti le parti sono orientate, ogni altro input torna identico.

- [x] **Step 1: scrivere i test che falliscono**

Geometrie sintetiche, coordinate intere (A=[0,0], B=[1,0], C=[2,0], D=[3,0]):

```php
public function test_line_string_is_returned_unchanged(): void
// input LineString [[0,0],[1,0]] → output identico

public function test_single_part_multi_line_string_is_returned_unchanged(): void

public function test_chain_in_received_order_is_unchanged(): void
// [[A,B],[B,C],[C,D]] → identico

public function test_parts_drawn_in_mixed_directions_follow_received_order(): void
// [[B,A],[B,C],[D,C]] → [[A,B],[B,C],[C,D]]

public function test_first_part_reversed_when_its_start_touches_the_second(): void
// [[B,A],[C,B]] → [[A,B],[B,C]]

public function test_parts_listed_in_reverse_order_follow_received_order(): void
// [[B,C],[A,B]] → [[C,B],[B,A]]   (regola unica, overview Rischi)

public function test_two_part_loop_keeps_first_part_as_drawn(): void
// [[A,B,C],[C,D,A]] e [[A,B,C],[A,D,C]] → prima parte [A,B,C] invariata,
// seconda orientata a partire da C: [C,D,A]

public function test_coordinates_with_z_are_compared_on_x_and_y_only(): void
// [[[1,0,5],[0,0,7]],[[1,0,9],[2,0,1]]] → prima parte girata, Z conservate per punto

public function test_disconnected_parts_are_left_as_drawn(): void
// [[A,B],[C,D]] (nessun punto in comune) → identico
```

- [x] **Step 2: eseguire i test e verificare che falliscano**

Run (nel container PHP del dem, oppure sull'host dopo `composer install`): `php artisan test --filter=TrackGeometryOrienterTest`
Expected: FAIL, classe `TrackGeometryOrienter` non trovata.

- [x] **Step 3: implementare `orient(array $geometry): array`**

Regola, con `start(p)`/`end(p)` = primo/ultimo punto della parte e «tocca» = coincide in X e Y:
1. Se il tipo non è `MultiLineString` o le parti sono meno di due, restituire l'input.
2. Prima parte: girarla solo se `start(p1)` tocca un capo di p2 **e** `end(p1)` non tocca nessun capo di p2. Se li toccano entrambi (anello) o nessuno (buco), resta com'è.
3. Parti successive: girare `p[i]` solo se `end(p[i])` tocca `end(p[i-1])` e `start(p[i])` non lo tocca; altrimenti resta com'è (catena già giusta, oppure buco).
4. Girare una parte = `array_reverse` dei suoi punti, ogni punto con la sua Z.

- [x] **Step 4: eseguire i test e verificare che passino**

Run: `php artisan test --filter=TrackGeometryOrienterTest`
Expected: PASS, 9 test.

- [ ] **Step 5: commit (istruzione per il dev)**

```bash
git add app/Services/TrackGeometryOrienter.php tests/Unit/TrackGeometryOrienterTest.php
git commit -m "fix(oc:8931): orient MultiLineString parts by received order"
```

### Task 2: unione orientata in `/track` e `/point-matrix`

Realizza [R1](overview.md#r1) e [R3](overview.md#r3) negli endpoint, mantenendo [R2](overview.md#r2) e [R4](overview.md#r4).

**Files:**
- Modify: `app/Http/Controllers/V1/CalculateTrackTechDataController.php` (`getTechData` riga 72, `getMatrix` riga 407)
- Test: `tests/Feature/TrackGeometryMergeTest.php`

**Interfaces:**
- Consumes: `TrackGeometryOrienter::orient(array $geometry): array` (Task 1).
- Produces: `CalculateTrackTechDataController::mergeLineWkt(array $geometry): string` (privato o protetto), WKT 2D restituito da `ST_Force2D(ST_LineMerge(...))`.

- [x] **Step 1: scrivere i test che falliscono**

Il test usa solo funzioni PostGIS della connessione di default: nessuna tabella DEM, nessun `dem:delete`. Chiama `mergeLineWkt` (tramite una sottoclasse di test o `ReflectionMethod`) e legge capi e tipo con `ST_StartPoint`/`ST_EndPoint`/`GeometryType` sul WKT restituito.

```php
public function test_mixed_directions_merge_from_first_to_last_part(): void
// [[B,A],[B,C],[D,C]] → LINESTRING, start = (0 0), end = (3 0)

public function test_chain_in_received_order_gives_same_wkt_as_plain_line_merge(): void
// [[A,B],[B,C],[C,D]] → WKT identico a ST_Force2D(ST_LineMerge(ST_GeomFromGeoJSON(input)))

public function test_line_string_gives_same_wkt_as_plain_line_merge(): void

public function test_disconnected_parts_give_same_wkt_as_plain_line_merge(): void
// [[B,A],[C,D]] con buco → MULTILINESTRING identico a quello di oggi (R4)
```

- [x] **Step 2: eseguire i test e verificare che falliscano**

Run: `php artisan test --filter=TrackGeometryMergeTest`
Expected: FAIL, metodo `mergeLineWkt` inesistente.

- [x] **Step 3: implementare `mergeLineWkt(array $geometry): string`**

Esegue `ST_Force2D(ST_LineMerge(ST_GeomFromGeoJSON(?)))` sulla geometria orientata, con il GeoJSON passato come parametro di bind (non concatenato). Se `GeometryType` del risultato non è `LINESTRING`, rifà la stessa query sulla geometria originale e restituisce quel risultato. Sostituire con `$this->mergeLineWkt($feature['geometry'])` la riga 72 di `getTechData` e con `$this->mergeLineWkt($trackGeometry)` la riga 407 di `getMatrix`; aggiornare il commento a riga 406.

- [x] **Step 4: eseguire i test nuovi e quelli esistenti non legati alle quote**

Run: `php artisan test --filter='TrackGeometryMergeTest|TrackGeometryOrienterTest'`
Expected: PASS.

I test esistenti (`APITrackMontePisano109Test`, `ApiTrackMatrix*`) cancellano e reimportano le tabelle DEM: eseguirli solo su un database di test, mai su quello di sviluppo con dati reali. Se eseguiti, i test di quota falliscono anche prima della modifica (oc:8854): confrontare l'esito con quello di `develop`.

- [x] **Step 5: verifica manuale sul caso segnalato**

Con il DEM in esecuzione localmente, chiamare `POST /api/v1/track` con la geometria a più parti della relazione OSM 7670035 presa da osmfeatures. Expected: `ele_from` ≈ 2192, `ele_to` ≈ 1379, primo punto vicino al Rifugio Rivetti (lat ≈ 45.719). L'esito va in `notes.md` senza IP né URL di produzione.

- [ ] **Step 6: commit (istruzione per il dev)**

```bash
git add app/Http/Controllers/V1/CalculateTrackTechDataController.php tests/Feature/TrackGeometryMergeTest.php
git commit -m "fix(oc:8931): merge track parts in received order in track and point-matrix"
```
