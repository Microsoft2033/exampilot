<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamBody extends Model
{
    protected $fillable = ['name', 'code', 'description', 'website_url', 'status'];

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }
}
