> Ticket: oc:8931
> Stato: approvata il 2026-12-09

# Verso della traccia nell'unione dei segmenti

## Cosa cambia

Quando una traccia arriva composta da più segmenti disegnati in versi diversi tra loro, il DEM
li orienta secondo l'ordine in cui li riceve prima di unirli. La linea risultante, e i dati
tecnici calcolati su di essa (salita, discesa, quota di partenza e di arrivo, tempi), vanno dal
primo segmento all'ultimo. Le tracce composte da una linea sola, o da segmenti che formano già
una catena nell'ordine ricevuto, producono lo stesso risultato di prima.

## Perché

`POST /api/v1/track` unisce i segmenti con `ST_LineMerge` di PostGIS, che li collega per
contatto e, quando i versi non sono coerenti, gira i segmenti come serve e sceglie da sé il
verso della linea finale. L'ordine dei segmenti ricevuti viene ignorato.

Le tracce che arrivano dalle relazioni `route=hiking` di OpenStreetMap (osmfeatures, osm2cai)
sono fatte così: il verso del percorso è dato dall'ordine dei membri della relazione, mentre il
verso di disegno di ogni singola way non ha significato quando il membro non ha ruolo
`forward`/`backward` (wiki OSM, «Relation:route»). Il DEM restituisce quindi, per alcune di
queste tracce, una linea invertita e dati tecnici invertiti: salita e discesa scambiate, quota
di partenza e di arrivo scambiate.

Il caso segnalato è un sentiero di osm2cai: salita e discesa scambiate rispetto al verso
`from` → `to` della relazione. Si è deciso di intervenire nel DEM solo se il problema è del DEM
e senza effetti sulle altre applicazioni che lo usano.

## Punto di partenza

- `app/Http/Controllers/V1/CalculateTrackTechDataController.php`, `getTechData`: oggi la geometria
  ricevuta passa direttamente da `ST_LineMerge(ST_GeomFromGeoJSON(...))`.
- Stesso file, `getMatrix` (`POST /api/v1/feature-collection/point-matrix`): usa la stessa
  unione, con un commento che chiede che le due geometrie coincidano.
- I test esistenti (`tests/Feature/`) usano solo tracce composte da una linea sola.

## Requisiti

- <a id="r1"></a>**R1** — `POST /api/v1/track`, con una MultiLineString di più parti, orienta le parti secondo l'ordine in cui le riceve prima di unirle: la linea restituita parte dal capo libero della prima parte e arriva al capo libero dell'ultima, e i dati tecnici sono calcolati in quel verso. Vale qualunque sia il verso in cui ogni parte è disegnata. Se entrambi i capi della prima parte toccano la seconda (per esempio in un anello di due parti), la prima parte resta com'è disegnata e le altre si orientano di conseguenza.
- <a id="r2"></a>**R2** — `POST /api/v1/track` restituisce lo stesso risultato di prima per una LineString, per una MultiLineString di una sola parte e per una MultiLineString le cui parti formano già una catena nell'ordine ricevuto (la fine di ognuna coincide esattamente con l'inizio della successiva, come in `ST_LineMerge`).
- <a id="r3"></a>**R3** — `POST /api/v1/feature-collection/point-matrix`, per le geometrie che `POST /api/v1/track` accetta, misura le distanze sulla stessa linea e nello stesso verso. Per le geometrie le cui parti non si uniscono, il risultato resta quello di oggi: l'orientamento si applica solo quando le parti orientate formano una linea unica.
- <a id="r4"></a>**R4** — Una geometria che oggi il DEM rifiuta perché i segmenti non si collegano continua a essere rifiutata allo stesso modo.

## Rischi

- **osmfeatures e osm2cai, le applicazioni coinvolte.** Una parte dei percorsi ha segmenti con
  versi non coerenti, e per una parte di questi l'unione attuale esce al contrario e cambierà
  verso. È l'effetto voluto: i loro dati vanno ricalcolati (vedi Out of scope). Le altre
  applicazioni hanno tracce a linea unica.
- **Altre applicazioni che usano il DEM:** cambiano solo le tracce a più segmenti con versi non
  coerenti, cioè quelle il cui verso oggi dipende da PostGIS. Nelle applicazioni controllate non
  risultano tracce da riorientare. [R2](#r2) garantisce che il resto non cambia.
- **Segmenti elencati in disordine:** la partenza è il capo libero della prima parte e le parti
  si concatenano seguendo i contatti. Se la prima parte non è un capo del percorso il verso non
  si può ricavare dall'ordine, e il risultato resta quello di oggi (vedi `notes.md`).
- **Test delle quote:** falliscono anche sul codice sano (stub in 4326, codice in 3035, oc:8854).
  I test nuovi verificano verso e capi della linea, non i valori di quota.
- **Parti coerenti nel disegno ma elencate in ordine inverso:** dopo la modifica seguono l'ordine
  ricevuto, mentre oggi seguono il disegno. Nelle altre applicazioni controllate non ce ne sono.
- **Percorsi ad anello:** alcuni percorsi a più parti formano un anello chiuso; quando la prima
  parte tocca la seconda da entrambi i capi, il verso viene dal disegno della prima parte
  ([R1](#r1)).

## Out of scope

- Ricalcolo dei dati già salvati dalle applicazioni che usano il DEM: per osmfeatures si usa il
  command esistente, per osm2cai c'è un command nel repo osm2cai2 (stesso ticket).
- `POST /api/v1/track3d`, che non unisce i segmenti.

## Moduli toccati

- `app/Http/Controllers/V1/CalculateTrackTechDataController.php`
- `tests/Feature/` (test nuovi: stub a più segmenti con versi incoerenti, anello di due parti)
