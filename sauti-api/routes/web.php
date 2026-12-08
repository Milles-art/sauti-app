<?php

use App\Models\Publication;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/** Link previews: provenance in the HTML head, so credit survives the share. */
Route::get('/p/{publication}', function (Publication $publication) {
    abort_if($publication->hidden, 404);

    $title = e($publication->title.' · '.$publication->creator);
    $description = e(mb_substr($publication->note ?: 'Saved and shared with credit on Madini.', 0, 200));
    $url = e(rtrim((string) config('app.public_url'), '/').'/p/'.$publication->id);

    return response(<<<HTML
    <!doctype html>
    <html lang="en"><head><meta charset="utf-8">
    <meta property="og:type" content="article">
    <meta property="og:title" content="{$title}">
    <meta property="og:description" content="{$description}">
    <meta property="og:url" content="{$url}">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{$title}">
    <meta name="twitter:description" content="{$description}">
    <title>{$title}</title></head>
    <body><p>{$title}</p><p>{$description}</p><a href="{$url}">Open on Madini</a></body></html>
    HTML, 200)->header('Content-Type', 'text/html; charset=utf-8');
});
