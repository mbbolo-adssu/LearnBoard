<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A quiz score typed by the teacher in the class record. It replaces the student's best attempt. */
class QuizManualScore extends Model
{
    protected $fillable = ['quiz_id', 'user_id', 'score', 'entered_by'];
}
