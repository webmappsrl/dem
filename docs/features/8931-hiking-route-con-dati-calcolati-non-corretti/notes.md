> Ticket: oc:8931
> Overview approvata il 2026-12-09 · impronta `1a8ee83014ab2fb307aba85afe1a4f8e37cb3f7a`

## Modifiche ai requisiti

### 2026-12-10 — parti collegate ma non elencate in sequenza
- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** dev, dopo la discussione in team sulla PR
- **Perché:** con le parti fuori sequenza l'orientamento seguiva l'elenco e poteva dare un verso
  sbagliato anche quando il primo e l'ultimo membro erano i capi del percorso. Le parti elencate in
  sequenza seguono la regola precedente, invariata. Test:
  `test_out_of_order_parts_start_from_the_free_end_of_the_first_part`,
  `test_out_of_order_parts_whose_first_part_is_not_an_end_are_returned_unchanged`,
  `test_out_of_order_parts_with_a_branch_are_returned_unchanged`,
  `test_out_of_order_parts_that_cannot_all_be_reached_are_returned_unchanged`,
  `test_out_of_order_parts_merge_from_the_free_end_of_the_first_part`.
- **Scartato:** seguire sempre l'ordine ricevuto anche con le parti fuori sequenza: cambiava in
  modo arbitrario il verso dei percorsi in cui la prima parte non è un capo.
- **Testo nuovo:**
  > `POST /api/v1/track`, con una MultiLineString di più parti, orienta le parti prima di unirle, qualunque sia il verso in cui ogni parte è disegnata. Se le parti sono elencate in sequenza (ognuna tocca la successiva), seguono l'ordine ricevuto: la linea restituita parte dal capo libero della prima parte e arriva al capo libero dell'ultima, e i dati tecnici sono calcolati in quel verso; se entrambi i capi della prima parte toccano la seconda (per esempio in un anello di due parti), la prima parte resta com'è disegnata e le altre si orientano di conseguenza. Se le parti sono collegate ma non elencate in sequenza, la partenza è il capo libero della prima parte e le parti si concatenano seguendo i contatti; se la prima parte non è un capo del percorso, se in un punto si può proseguire in più modi o se alcune parti non si raggiungono, la geometria resta com'è e il risultato è quello di prima.

## Divergenze dal piano

- Task 1: un test in più, `test_geometry_with_an_empty_part_is_returned_unchanged` (10 invece di
  9), aggiunto dopo la review per il bug sulle parti vuote (vedi «Bug trovati»).
- Task 2: un test in più, `test_parts_that_do_not_merge_into_one_line_fall_back_to_original_geometry`
  (5 invece di 4): il test sulle parti staccate del piano non esercitava il ritorno alla
  geometria originale, perché lì l'orientamento non gira nulla.
- «Moduli toccati» dell'overview non nomina `app/Services/TrackGeometryOrienter.php`, che il piano
  prevede (Task 1).

## Bug trovati

- Una MultiLineString con una parte vuota mandava `orient()` in TypeError: `/api/v1/track`
  avrebbe risposto 500 dove prima rispondeva 200. Trovato dalla review finale; ora una geometria
  con parti vuote passa invariata.

## Decisioni

- 2026-12-10, su decisione del dev: tolti dall'overview i dati interni (conteggi di produzione,
  nomi delle applicazioni che usano il DEM, riferimenti a riunioni), perché il repository è
  pubblico. Nessun requisito è cambiato; l'impronta in testa a questo file è quella dell'overview
  ripulita, e la storia del branch è stata riscritta perché i dati non restino nei commit.

- Verifica del caso segnalato (Task 2, passo 5), senza un DEM locale con dati di quota: con la
  geometria a 27 parti della relazione OSM 7670035, l'unione di oggi parte dal capo di Valvogna,
  quella con le parti orientate dal capo del Rifugio Rivetti. Le quote (`ele_from` ≈ 2192,
  `ele_to` ≈ 1379) erano state verificate in analisi chiamando il servizio con le parti orientate.
- Il GeoJSON passa a PostGIS come parametro di bind invece di essere concatenato nella query: la
  riga andava comunque riscritta, e il risultato è lo stesso.
- I test nuovi girano contro un database PostGIS vuoto: non usano `dem:delete` né `dem:import`.

## Follow-up

- Minor dalla review, non corretti: manca un test con coordinate con e senza Z nella stessa
  geometria; `ST_LineMerge` è calcolato due volte per query (WKT e tipo); la seconda query si
  potrebbe evitare quando l'orientamento non gira nulla.
- Negli anelli il punto di partenza lo sceglie PostGIS (nodo con coordinate minori), non l'inizio
  della prima parte: comportamento preesistente, [R1](overview.md#r1) copre solo il verso.
- Difetti di stile preesistenti in `CalculateTrackTechDataController.php` (Pint non applicato al
  file intero).
