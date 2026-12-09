<?php

namespace Tests\Feature;

use App\Http\Controllers\V1\CalculateTrackTechDataController;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Unione orientata delle parti usata da /api/v1/track e /api/v1/feature-collection/point-matrix
 * (oc:8931). Usa solo funzioni PostGIS: non legge né cancella le tabelle DEM.
 *
 * Punti di comodo: A=[0,0], B=[1,0], C=[2,0], D=[3,0].
 */
class TrackGeometryMergeTest extends TestCase
{
    private function mergeLineWkt(array $geometry): string
    {
        $method = new ReflectionMethod(CalculateTrackTechDataController::class, 'mergeLineWkt');

        return $method->invoke(new CalculateTrackTechDataController, $geometry);
    }

    private function plainLineMergeWkt(array $geometry): string
    {
        return DB::select(
            'SELECT ST_AsText(ST_Force2D(ST_LineMerge(ST_GeomFromGeoJSON(?)))) AS wkt',
            [json_encode($geometry)]
        )[0]->wkt;
    }

    private function describe(string $wkt): object
    {
        return DB::select(
            'SELECT GeometryType(g) AS type, ST_AsText(ST_StartPoint(g)) AS start, ST_AsText(ST_EndPoint(g)) AS finish
             FROM (SELECT ?::geometry AS g) AS t',
            [$wkt]
        )[0];
    }

    private function asText(string $wkt): string
    {
        return DB::select('SELECT ST_AsText(?::geometry) AS wkt', [$wkt])[0]->wkt;
    }

    public function test_mixed_directions_merge_from_first_to_last_part(): void
    {
        $geometry = ['type' => 'MultiLineString', 'coordinates' => [[[1, 0], [0, 0]], [[1, 0], [2, 0]], [[3, 0], [2, 0]]]];

        $line = $this->describe($this->mergeLineWkt($geometry));

        $this->assertSame('LINESTRING', $line->type);
        $this->assertSame('POINT(0 0)', $line->start);
        $this->assertSame('POINT(3 0)', $line->finish);
    }

    public function test_out_of_order_parts_merge_from_the_free_end_of_the_first_part(): void
    {
        $geometry = ['type' => 'MultiLineString', 'coordinates' => [[[1, 0], [0, 0]], [[3, 0], [2, 0]], [[2, 0], [1, 0]]]];

        $line = $this->describe($this->mergeLineWkt($geometry));

        $this->assertSame('LINESTRING', $line->type);
        $this->assertSame('POINT(0 0)', $line->start);
        $this->assertSame('POINT(3 0)', $line->finish);
    }

    public function test_chain_in_received_order_gives_same_wkt_as_plain_line_merge(): void
    {
        $geometry = ['type' => 'MultiLineString', 'coordinates' => [[[0, 0], [1, 0]], [[1, 0], [2, 0]], [[2, 0], [3, 0]]]];

        $this->assertSame($this->plainLineMergeWkt($geometry), $this->asText($this->mergeLineWkt($geometry)));
    }

    public function test_line_string_gives_same_wkt_as_plain_line_merge(): void
    {
        $geometry = ['type' => 'LineString', 'coordinates' => [[1, 0], [0, 0], [0, 1]]];

        $this->assertSame($this->plainLineMergeWkt($geometry), $this->asText($this->mergeLineWkt($geometry)));
    }

    public function test_disconnected_parts_give_same_wkt_as_plain_line_merge(): void
    {
        $geometry = ['type' => 'MultiLineString', 'coordinates' => [[[1, 0], [0, 0]], [[2, 0], [3, 0]]]];

        $this->assertSame($this->plainLineMergeWkt($geometry), $this->asText($this->mergeLineWkt($geometry)));
    }

    public function test_parts_that_do_not_merge_into_one_line_fall_back_to_original_geometry(): void
    {
        // Le prime due parti si orienterebbero, ma la terza è staccata: il risultato deve essere
        // quello di oggi, non la MultiLineString con le parti orientate.
        $geometry = ['type' => 'MultiLineString', 'coordinates' => [[[1, 0], [0, 0]], [[2, 0], [1, 0]], [[5, 0], [4, 0]]]];

        $this->assertSame($this->plainLineMergeWkt($geometry), $this->asText($this->mergeLineWkt($geometry)));
    }
}
