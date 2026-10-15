<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ExamCatalogueController;
use App\Http\Controllers\StudentWorkspaceController;

Route::view('/', 'welcome')->name('home');
Route::get('/dashboard', [StudentWorkspaceController::class, 'index'])->name('dashboard');
Route::get('/workspace/{section}', [StudentWorkspaceController::class, 'section'])
    ->whereIn('section', ['mock-exams', 'ai-tutor', 'study-resources', 'progress', 'subscriptions'])
    ->name('workspace.section');
Route::get('/exams', [ExamCatalogueController::class, 'index'])->name('exams.index');
Route::get('/exams/{examBody:code}/{examCode}', [ExamCatalogueController::class, 'show'])->name('exams.show');
