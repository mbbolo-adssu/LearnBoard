<?php

return [
    // Secret for the scheduled-jobs URL (/internal/cron) when there is no always-on scheduler, e.g. on Vercel
    'cron_secret' => env('CRON_SECRET'),

    'require_staff_2fa' => (bool) env('REQUIRE_STAFF_2FA', true),
    'upload_max_kb' => (int) env('UPLOAD_MAX_KB', 20480), // Vercel: 4096, since it refuses requests over 4.5 MB
    // Allowed file types for lessons, assignments, quizzes and submissions (no programs or web pages).
    // Videos are not uploaded: they are added as links (YouTube, Vimeo, Google Drive…).
    'upload_mimes' => env('UPLOAD_MIMES', 'pdf,doc,docx,ppt,pptx,pps,ppsx,xls,xlsx,odt,odp,ods,rtf,txt,csv,md,zip,rar,7z,png,jpg,jpeg,gif,webp,mp3,wav,m4a,ogg,oga'),
    'ai' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('AI_MODEL', 'claude-opus-5-5'),
    ],
];
