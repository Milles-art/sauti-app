<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AuthorController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\FollowController;
use App\Http\Controllers\Api\LikeController;
use App\Http\Controllers\Api\MediaDeliveryController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\SavedItemController;
use App\Http\Controllers\Api\TrendingController;
use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\Route;

Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/{post}', [PostController::class, 'show']);
Route::post('/posts', [PostController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/uploads', [UploadController::class, 'store'])->middleware(['auth:sanctum', 'throttle:20,1']);
Route::get('/authors', [AuthorController::class, 'index']);
Route::get('/authors/{author}', [AuthorController::class, 'show']);
Route::get('/authors/{author}/posts', [AuthorController::class, 'posts']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/trending', [TrendingController::class, 'index']);

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->middleware(['auth:sanctum', 'throttle:10,1']);
Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');

Route::post('/posts/{post}/like', [LikeController::class, 'store'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::delete('/posts/{post}/like', [LikeController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::post('/authors/{author}/follow', [FollowController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::delete('/authors/{author}/follow', [FollowController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:30,1']);

Route::get('/posts/{post}/comments', [CommentController::class, 'index']);
Route::post('/posts/{post}/comments', [CommentController::class, 'store'])
    ->middleware(['auth:sanctum', 'throttle:30,1']);
Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:30,1']);

Route::get('/saves', [SavedItemController::class, 'index'])->middleware('auth:sanctum');
Route::get('/saves/usage', [SavedItemController::class, 'usage'])->middleware('auth:sanctum');
Route::get('/saves/search', [SavedItemController::class, 'search'])->middleware('auth:sanctum');
Route::post('/saves', [SavedItemController::class, 'store'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::delete('/saves/{savedItem}', [SavedItemController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::put('/saves/{savedItem}', [SavedItemController::class, 'update'])->middleware(['auth:sanctum', 'throttle:60,1']);

Route::get('/collections', [CollectionController::class, 'index'])->middleware('auth:sanctum');
Route::post('/collections', [CollectionController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::put('/collections/{collection}', [CollectionController::class, 'update'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::delete('/collections/{collection}', [CollectionController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::get('/saves/{savedItem}/media', [MediaDeliveryController::class, 'download'])->middleware('auth:sanctum');
Route::post('/saves/{savedItem}/media/received', [MediaDeliveryController::class, 'received'])->middleware(['auth:sanctum', 'throttle:60,1']);
