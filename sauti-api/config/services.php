<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ytdlp' => [
        'binary' => env('YTDLP_BINARY', 'yt-dlp'),
        'timeout' => (int) env('YTDLP_TIMEOUT', 60),
        // Best video up to 1080p; merged with the best audio. ffmpeg normalises it afterwards.
        'format' => env('YTDLP_FORMAT', 'bv*[height<=1080]+ba/b[height<=1080]/b'),
        'download_timeout' => (int) env('YTDLP_DOWNLOAD_TIMEOUT', 1800),
    ],

    'ffmpeg' => [
        'binary' => env('FFMPEG_BINARY', 'ffmpeg'),
        'timeout' => (int) env('FFMPEG_TIMEOUT', 1800),
    ],

    'pdf' => [
        'binary' => env('PDFTOTEXT_BINARY', 'pdftotext'),
    ],

    'media' => [
        // Largest source download and largest normalised file we will keep.
        'max_bytes' => (int) env('MEDIA_MAX_BYTES', 2 * 1024 ** 3),
        // Staged files are kept this long while waiting for the device (A8).
        'staged_hours' => (int) env('MEDIA_STAGED_HOURS', 24),
    ],

];
