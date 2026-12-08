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

    // Optional OCR fallback for scanned PDFs. Leave empty when not installed.
    'ocr' => [
        'binary' => env('OCR_BINARY'),
    ],

    // Summaries are local and opt-in; no source text leaves the server.
    'summaries' => [
        'sentences' => (int) env('SUMMARY_SENTENCES', 4),
    ],

    /*
    | OAuth providers for the sign-in page. Each becomes available as soon as
    | its CLIENT_ID/CLIENT_SECRET are set; see OAuthController.
    */
    'oauth' => [
        'google' => [
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CLIENT_SECRET'),
            'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_url' => 'https://oauth2.googleapis.com/token',
            'user_url' => 'https://www.googleapis.com/oauth2/v3/userinfo',
            'scopes' => 'openid email profile',
        ],
        'microsoft' => [
            'client_id' => env('MICROSOFT_CLIENT_ID'),
            'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
            'auth_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
            'token_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
            'user_url' => 'https://graph.microsoft.com/v1.0/me',
            'scopes' => 'openid email profile User.Read',
        ],
        'apple' => [
            'client_id' => env('APPLE_CLIENT_ID'),
            'client_secret' => env('APPLE_CLIENT_SECRET'),
            'auth_url' => 'https://appleid.apple.com/auth/authorize',
            'token_url' => 'https://appleid.apple.com/auth/token',
            'user_url' => null,
            'scopes' => 'name email',
        ],
    ],

    'media' => [
        // Largest source download and largest normalised file we will keep.
        'max_bytes' => (int) env('MEDIA_MAX_BYTES', 2 * 1024 ** 3),
        // Staged files are kept this long while waiting for the device (A8).
        'staged_hours' => (int) env('MEDIA_STAGED_HOURS', 24),
        // Cloud files (audio, PDFs, images) go to R2 in production and to the
        // local disk in development. Both are configured in filesystems.php.
        'cloud_disk' => env('MEDIA_CLOUD_DISK', 'local'),
    ],

];
