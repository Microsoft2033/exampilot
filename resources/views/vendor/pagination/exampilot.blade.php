@if ($paginator->hasPages())
    <nav class="exam-pagination" role="navigation" aria-label="{{ __('Pagination Navigation') }}">
        <div class="exam-pagination-controls">
            @if ($paginator->onFirstPage())
                <span class="exam-pagination-control is-disabled" aria-disabled="true">{{ __('pagination.previous') }}</span>
            @else
                <a class="exam-pagination-control" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('pagination.previous') }}</a>
            @endif

            @isset($elements)
                <div class="exam-pagination-pages">
                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <span class="exam-pagination-gap" aria-hidden="true">{{ $element }}</span>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <span class="exam-pagination-page is-current" aria-current="page">{{ $page }}</span>
                                @else
                                    <a class="exam-pagination-page" href="{{ $url }}">{{ $page }}</a>
                                @endif
                            @endforeach
                        @endif
                    @endforeach
                </div>
            @endisset

            @if ($paginator->hasMorePages())
                <a class="exam-pagination-control" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('pagination.next') }}</a>
            @else
                <span class="exam-pagination-control is-disabled" aria-disabled="true">{{ __('pagination.next') }}</span>
            @endif
        </div>
    </nav>
@endif
