<?php

namespace Tests\Unit;

use App\Services\TrackGeometryOrienter;
use PHPUnit\Framework\TestCase;

/**
 * Orientamento delle parti di una MultiLineString secondo l'ordine ricevuto (oc:8931).
 *
 * Punti di comodo: A=[0,0], B=[1,0], C=[2,0], D=[3,0]; E=[1,1] e F=[1,5] fuori dalla retta.
 */
class TrackGeometryOrienterTest extends TestCase
{
    private const A = [0, 0];

    private const B = [1, 0];

    private const C = [2, 0];

    private const D = [3, 0];

    private const E = [1, 1];

    private const F = [1, 5];

    private function orient(array $geometry): array
    {
        return (new TrackGeometryOrienter)->orient($geometry);
    }

    private function multi(array $parts): array
    {
        return ['type' => 'MultiLineString', 'coordinates' => $parts];
    }

    public function test_line_string_is_returned_unchanged(): void
    {
        $geometry = ['type' => 'LineString', 'coordinates' => [self::B, self::A]];

        $this->assertSame($geometry, $this->orient($geometry));
    }

    public function test_single_part_multi_line_string_is_returned_unchanged(): void
    {
        $geometry = $this->multi([[self::B, self::A]]);

        $this->assertSame($geometry, $this->orient($geometry));
    }

    public function test_chain_in_received_order_is_unchanged(): void
    {
        $geometry = $this->multi([[self::A, self::B], [self::B, self::C], [self::C, self::D]]);

        $this->assertSame($geometry, $this->orient($geometry));
    }

    public function test_parts_drawn_in_mixed_directions_follow_received_order(): void
    {
        $geometry = $this->multi([[self::B, self::A], [self::B, self::C], [self::D, self::C]]);

        $this->assertSame(
            $this->multi([[self::A, self::B], [self::B, self::C], [self::C, self::D]]),
            $this->orient($geometry)
        );
    }

    public function test_first_part_reversed_when_its_start_touches_the_second(): void
    {
        $geometry = $this->multi([[self::B, self::A], [self::C, self::B]]);

        $this->assertSame(
            $this->multi([[self::A, self::B], [self::B, self::C]]),
            $this->orient($geometry)
        );
    }

    public function test_parts_listed_in_reverse_order_follow_received_order(): void
    {
        $geometry = $this->multi([[self::B, self::C], [self::A, self::B]]);

        $this->assertSame(
            $this->multi([[self::C, self::B], [self::B, self::A]]),
            $this->orient($geometry)
        );
    }

    public function test_two_part_loop_keeps_first_part_as_drawn(): void
    {
        $expected = $this->multi([[self::A, self::B, self::C], [self::C, self::D, self::A]]);

        $this->assertSame(
            $expected,
            $this->orient($this->multi([[self::A, self::B, self::C], [self::C, self::D, self::A]]))
        );
        $this->assertSame(
            $expected,
            $this->orient($this->multi([[self::A, self::B, self::C], [self::A, self::D, self::C]]))
        );
    }

    public function test_coordinates_with_z_are_compared_on_x_and_y_only(): void
    {
        $geometry = $this->multi([[[1, 0, 5], [0, 0, 7]], [[1, 0, 9], [2, 0, 1]]]);

        $this->assertSame(
            $this->multi([[[0, 0, 7], [1, 0, 5]], [[1, 0, 9], [2, 0, 1]]]),
            $this->orient($geometry)
        );
    }

    public function test_disconnected_parts_are_left_as_drawn(): void
    {
        $geometry = $this->multi([[self::A, self::B], [self::C, self::D]]);

        $this->assertSame($geometry, $this->orient($geometry));
    }

    public function test_geometry_with_an_empty_part_is_returned_unchanged(): void
    {
        $withEmptyMiddle = $this->multi([[self::B, self::A], [], [self::B, self::C]]);
        $withEmptyFirst = $this->multi([[], [self::B, self::A]]);

        $this->assertSame($withEmptyMiddle, $this->orient($withEmptyMiddle));
        $this->assertSame($withEmptyFirst, $this->orient($withEmptyFirst));
    }

    public function test_out_of_order_parts_start_from_the_free_end_of_the_first_part(): void
    {
        $geometry = $this->multi([[self::B, self::A], [self::D, self::C], [self::C, self::B]]);

        $this->assertSame(
            $this->multi([[self::A, self::B], [self::B, self::C], [self::C, self::D]]),
            $this->orient($geometry)
        );
    }

    public function test_out_of_order_parts_whose_first_part_is_not_an_end_are_returned_unchanged(): void
    {
        $geometry = $this->multi([[self::B, self::C], [self::A, self::B], [self::C, self::D]]);

        $this->assertSame($geometry, $this->orient($geometry));
    }

    public function test_out_of_order_parts_with_a_branch_are_returned_unchanged(): void
    {
        $geometry = $this->multi([[self::A, self::B], [self::C, self::D], [self::B, self::C], [self::B, self::E]]);

        $this->assertSame($geometry, $this->orient($geometry));
    }

    public function test_out_of_order_parts_that_cannot_all_be_reached_are_returned_unchanged(): void
    {
        $geometry = $this->multi([[self::A, self::B], [self::C, self::D], [self::B, self::F]]);

        $this->assertSame($geometry, $this->orient($geometry));
    }
}
