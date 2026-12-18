<?php

namespace App\Contracts;

interface SubjectCatalogProvider
{
    /** @return list<array{name: string, display_name: string, aliases: list<string>, exam_types: list<string>}> */
    public function subjectCatalog(): array;
}
