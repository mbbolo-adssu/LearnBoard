<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourseEvaluation extends Model
{
    protected $fillable = ['course_id', 'respondent_hash', 'course_rating', 'instructor_rating', 'comments'];

    public static function hashFor(User $user, Course $course): string
    {
        return hash_hmac('sha256', $user->id.'|'.$course->id, config('app.key'));
    }
}
