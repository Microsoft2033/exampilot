<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('about:exampilot', function () {
    $this->comment('ExamPilot application foundation is ready for MVP development.');
})->purpose('Show ExamPilot project status');
