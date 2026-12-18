<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $examIds = DB::table('exams')
            ->join('exam_bodies', 'exam_bodies.id', '=', 'exams.exam_body_id')
            ->where('exam_bodies.code', 'NABTEB')
            ->select('exams.id');

        DB::table('exam_subjects')->whereIn('exam_id', $examIds)->update(['status' => 'inactive']);
        DB::table('exams')->whereIn('exam_body_id', function ($query): void {
            $query->select('id')->from('exam_bodies')->where('code', 'NABTEB');
        })->update(['status' => 'inactive']);
        DB::table('exam_bodies')->where('code', 'NABTEB')->update(['status' => 'inactive']);
    }

    public function down(): void
    {
        DB::table('exam_bodies')->where('code', 'NABTEB')->update(['status' => 'active']);
        DB::table('exams')->whereIn('exam_body_id', function ($query): void {
            $query->select('id')->from('exam_bodies')->where('code', 'NABTEB');
        })->update(['status' => 'active']);
        DB::table('exam_subjects')->whereIn('exam_id', function ($query): void {
            $query->select('exams.id')
                ->from('exams')
                ->join('exam_bodies', 'exam_bodies.id', '=', 'exams.exam_body_id')
                ->where('exam_bodies.code', 'NABTEB');
        })->update(['status' => 'active']);
    }
};
