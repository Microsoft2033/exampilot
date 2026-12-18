<?php

namespace App\Contracts;

use App\DataTransferObjects\SyllabusCriteria;
use App\DataTransferObjects\SyllabusResult;

interface SyllabusProvider
{
    public function key(): string;

    public function syllabus(SyllabusCriteria $criteria): SyllabusResult;
}
