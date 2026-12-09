<?php

namespace App\Services;

/**
 * Orienta le parti di una MultiLineString secondo l'ordine in cui arrivano (oc:8931).
 *
 * Nelle relazioni OSM il verso del percorso è dato dall'ordine dei membri, mentre il verso in
 * cui è disegnata ogni way non ha significato. ST_LineMerge invece ignora l'ordine e, con parti
 * disegnate in versi diversi, sceglie da sé il verso della linea unita. Orientare le parti prima
 * dell'unione fa sì che la linea vada dalla prima parte all'ultima.
 *
 * Due punti si toccano quando hanno le stesse coordinate X e Y (la Z si ignora), come per
 * ST_LineMerge. Una parte che non tocca la vicina (buco) resta com'è disegnata.
 *
 * Se le parti si collegano ma non sono elencate in sequenza, la partenza è il capo libero
 * della prima parte (quello che non tocca nessun'altra parte) e le parti si concatenano
 * seguendo i contatti. Se la prima parte non è un capo del percorso, o i contatti non
 * portano a una sola linea, la geometria resta com'è.
 */
class TrackGeometryOrienter
{
    /**
     * @param  array  $geometry  campo `geometry` di un GeoJSON
     * @return array la stessa geometria, con le parti orientate se è una MultiLineString di più parti
     */
    public function orient(array $geometry): array
    {
        $parts = $geometry['coordinates'] ?? null;
        if (($geometry['type'] ?? null) !== 'MultiLineString' || ! is_array($parts) || count($parts) < 2) {
            return $geometry;
        }

        // Una parte vuota o non valida non permette di orientare: la geometria passa com'è e
        // PostGIS la tratta come prima.
        foreach ($parts as $part) {
            if (! is_array($part) || $part === [] || ! is_array(reset($part)) || ! is_array(end($part))) {
                return $geometry;
            }
        }

        if (! $this->isInReceivedSequence($parts)) {
            $chained = $this->chainFromFirstPart($parts);

            if ($chained !== null) {
                $geometry['coordinates'] = $chained;
            }

            return $geometry;
        }

        // Prima parte: si gira solo se è il suo inizio a toccare la seconda. Se la toccano
        // entrambi i capi (anello) o nessuno (buco), resta com'è disegnata.
        $second = $parts[1];
        $startTouches = $this->touchesEnds(reset($parts[0]), $second);
        $endTouches = $this->touchesEnds(end($parts[0]), $second);
        if ($startTouches && ! $endTouches) {
            $parts[0] = array_reverse($parts[0]);
        }

        // Parti successive: ognuna deve partire dalla fine della precedente.
        for ($i = 1, $n = count($parts); $i < $n; $i++) {
            $previousEnd = end($parts[$i - 1]);
            if (! $this->samePoint(reset($parts[$i]), $previousEnd)
                && $this->samePoint(end($parts[$i]), $previousEnd)) {
                $parts[$i] = array_reverse($parts[$i]);
            }
        }

        $geometry['coordinates'] = $parts;

        return $geometry;
    }

    /**
     * Vero se ogni parte tocca la successiva con uno dei suoi capi.
     */
    private function isInReceivedSequence(array $parts): bool
    {
        for ($i = 1, $n = count($parts); $i < $n; $i++) {
            if (! $this->touchesEnds(reset($parts[$i - 1]), $parts[$i])
                && ! $this->touchesEnds(end($parts[$i - 1]), $parts[$i])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Concatena le parti partendo dal capo libero della prima e seguendo i contatti.
     *
     * @return array|null le parti orientate e in sequenza, oppure null se la prima parte non ha
     *                    un solo capo libero, se in un punto si può proseguire in più modi o se
     *                    alcune parti non si raggiungono
     */
    private function chainFromFirstPart(array $parts): ?array
    {
        $others = array_slice($parts, 1);
        $startIsFree = ! $this->touchesAny(reset($parts[0]), $others);
        $endIsFree = ! $this->touchesAny(end($parts[0]), $others);
        if ($startIsFree === $endIsFree) {
            return null;
        }

        $chain = [$startIsFree ? $parts[0] : array_reverse($parts[0])];
        $remaining = $others;
        while ($remaining !== []) {
            $tail = end($chain[count($chain) - 1]);
            $next = array_keys(array_filter($remaining, fn (array $part) => $this->touchesEnds($tail, $part)));
            if (count($next) !== 1) {
                return null;
            }

            $part = $remaining[$next[0]];
            unset($remaining[$next[0]]);
            $chain[] = $this->samePoint(reset($part), $tail) ? $part : array_reverse($part);
        }

        return $chain;
    }

    private function touchesAny(array $point, array $parts): bool
    {
        foreach ($parts as $part) {
            if ($this->touchesEnds($point, $part)) {
                return true;
            }
        }

        return false;
    }

    private function touchesEnds(array $point, array $part): bool
    {
        return $this->samePoint($point, reset($part)) || $this->samePoint($point, end($part));
    }

    private function samePoint(array $a, array $b): bool
    {
        return $a[0] == $b[0] && $a[1] == $b[1];
    }
}
