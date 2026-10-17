<?php

namespace App\Contracts;

use App\DataTransferObjects\ProviderFetchResult;
use App\DataTransferObjects\QuestionSearchCriteria;

interface PastQuestionProvider
{
    public function key(): string;

    public function search(QuestionSearchCriteria $criteria, ?string $cursor = null): ProviderFetchResult;
}
