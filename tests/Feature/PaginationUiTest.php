<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator as SimplePaginator;
use Tests\TestCase;

class PaginationUiTest extends TestCase
{
    public function test_pagination_renders_styled_previous_next_and_current_page_controls(): void
    {
        $paginator = new LengthAwarePaginator(
            range(11, 20),
            30,
            10,
            2,
            ['path' => '/practice'],
        );

        $html = (string) $paginator->links();

        $this->assertStringContainsString('class="exam-pagination"', $html);
        $this->assertStringContainsString('rel="prev"', $html);
        $this->assertStringContainsString('rel="next"', $html);
        $this->assertStringContainsString('aria-current="page">2</span>', $html);
    }

    public function test_pagination_disables_previous_control_on_the_first_page(): void
    {
        $paginator = new LengthAwarePaginator(
            range(1, 10),
            30,
            10,
            1,
            ['path' => '/practice'],
        );

        $html = (string) $paginator->links();

        $this->assertStringContainsString('class="exam-pagination-control is-disabled" aria-disabled="true"', $html);
        $this->assertStringContainsString('Previous', $html);
        $this->assertStringContainsString('rel="next"', $html);
    }

    public function test_simple_pagination_uses_the_same_previous_and_next_controls(): void
    {
        $paginator = new SimplePaginator(
            range(11, 21),
            10,
            2,
            ['path' => '/practice'],
        );

        $html = (string) $paginator->links();

        $this->assertStringContainsString('class="exam-pagination"', $html);
        $this->assertStringContainsString('rel="prev"', $html);
        $this->assertStringContainsString('rel="next"', $html);
        $this->assertStringNotContainsString('exam-pagination-pages', $html);
    }
}
