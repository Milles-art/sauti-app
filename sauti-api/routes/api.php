<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AuthorController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\EmailCodeController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\FollowController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\OAuthController;
use App\Http\Controllers\Api\LearningPathController;
use App\Http\Controllers\Api\LikeController;
use App\Http\Controllers\Api\MediaDeliveryController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\PublishController;
use App\Http\Controllers\Api\SavedItemController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\SummaryController;
use App\Http\Controllers\Api\TagController;
use App\Http\Controllers\Api\ThumbnailController;
use App\Http\Controllers\Api\TelemetryController;
use App\Http\Controllers\Api\TrendingController;
use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    try {
        DB::connection()->getPdo();

        return response()->json(['status' => 'ok', 'database' => 'ok']);
    } catch (\Throwable) {
        return response()->json(['status' => 'degraded', 'database' => 'unavailable'], 503);
    }
});

Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/{post}', [PostController::class, 'show']);
Route::post('/posts', [PostController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/uploads', [UploadController::class, 'store'])->middleware(['auth:sanctum', 'throttle:20,1']);
Route::get('/authors', [AuthorController::class, 'index']);
Route::get('/authors/{author}', [AuthorController::class, 'show']);
Route::get('/authors/{author}/posts', [AuthorController::class, 'posts']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/trending', [TrendingController::class, 'index']);

// Free, credited subject catalog — public, browseable without an account.
Route::get('/subjects', [SubjectController::class, 'index']);
Route::get('/subjects/{subject}', [SubjectController::class, 'show']);

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Passwordless email-code sign-in and OAuth (Phase 3).
Route::get('/auth/providers', [OAuthController::class, 'providers']);
Route::post('/auth/email-code', [EmailCodeController::class, 'send'])->middleware('throttle:5,1');
Route::post('/auth/email-code/verify', [EmailCodeController::class, 'verify'])->middleware('throttle:10,1');
Route::get('/auth/{provider}', [OAuthController::class, 'redirect'])
    ->whereIn('provider', ['google', 'apple', 'microsoft']);
Route::get('/auth/{provider}/callback', [OAuthController::class, 'callback'])
    ->whereIn('provider', ['google', 'apple', 'microsoft']);
Route::post('/logout', [AuthController::class, 'logout'])->middleware(['auth:sanctum', 'throttle:10,1']);
Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');
Route::delete('/user', [AuthController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:10,1']);

Route::post('/posts/{post}/like', [LikeController::class, 'store'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::delete('/posts/{post}/like', [LikeController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::post('/authors/{author}/follow', [FollowController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::delete('/authors/{author}/follow', [FollowController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:30,1']);

Route::get('/posts/{post}/comments', [CommentController::class, 'index']);
Route::post('/posts/{post}/comments', [CommentController::class, 'store'])
    ->middleware(['auth:sanctum', 'throttle:30,1']);
Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:30,1']);

// Library — specific paths before the {savedItem} binding.
Route::get('/saves', [SavedItemController::class, 'index'])->middleware('auth:sanctum');
Route::get('/saves/usage', [SavedItemController::class, 'usage'])->middleware('auth:sanctum');
Route::get('/saves/search', [SavedItemController::class, 'search'])->middleware('auth:sanctum');
Route::post('/saves', [SavedItemController::class, 'store'])->middleware(['auth:sanctum', 'throttle:60,1']);
// Resolve a URL's metadata before saving, so the client can send a real title/kind.
Route::post('/saves/preview', [SavedItemController::class, 'preview'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::get('/saves/{savedItem}', [SavedItemController::class, 'show'])->middleware('auth:sanctum');
Route::post('/saves/{savedItem}/retry', [SavedItemController::class, 'retry'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::get('/saves/{savedItem}/media', [MediaDeliveryController::class, 'download'])->middleware('auth:sanctum');
Route::post('/saves/{savedItem}/media/received', [MediaDeliveryController::class, 'received'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::post('/saves/{savedItem}/open', [SavedItemController::class, 'open'])->middleware(['auth:sanctum', 'throttle:120,1']);
Route::get('/saves/{savedItem}/summary', [SummaryController::class, 'show'])->middleware('auth:sanctum');
Route::put('/settings/summaries', [SummaryController::class, 'toggle'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::put('/saves/{savedItem}/tags', [TagController::class, 'sync'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::delete('/saves/{savedItem}', [SavedItemController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::put('/saves/{savedItem}', [SavedItemController::class, 'update'])->middleware(['auth:sanctum', 'throttle:60,1']);

Route::get('/collections', [CollectionController::class, 'index'])->middleware('auth:sanctum');
Route::post('/collections', [CollectionController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::put('/collections/{collection}', [CollectionController::class, 'update'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::delete('/collections/{collection}', [CollectionController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:30,1']);

Route::get('/tags', [TagController::class, 'index'])->middleware('auth:sanctum');
Route::post('/tags', [TagController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::delete('/tags/{tag}', [TagController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:30,1']);

// Export and import — the portability promise.
Route::post('/imports', [ImportController::class, 'store'])->middleware(['auth:sanctum', 'throttle:10,1']);
Route::post('/exports', [ExportController::class, 'store'])->middleware(['auth:sanctum', 'throttle:10,1']);
Route::get('/exports/{export}', [ExportController::class, 'show'])->middleware('auth:sanctum');
Route::get('/exports/{export}/download', [ExportController::class, 'download'])->middleware('auth:sanctum');

// Learning shelves — an ordered, progress-tracked view over the library.
Route::get('/communities/{community}/shelves', [LearningPathController::class, 'communityShelves'])->middleware('auth:sanctum');
Route::get('/learn', [LearningPathController::class, 'dashboard'])->middleware('auth:sanctum');
Route::get('/learn/discover', [LearningPathController::class, 'discover'])->middleware('auth:sanctum');
Route::get('/learn/revisit', [LearningPathController::class, 'revisit'])->middleware('auth:sanctum');
Route::post('/learn', [LearningPathController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::get('/learn/{path}', [LearningPathController::class, 'show'])->middleware('auth:sanctum');
Route::put('/learn/{path}', [LearningPathController::class, 'update'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::delete('/learn/{path}', [LearningPathController::class, 'destroy'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/learn/{path}/items', [LearningPathController::class, 'addItem'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::put('/learn/{path}/items/{item}', [LearningPathController::class, 'updateItem'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::delete('/learn/{path}/items/{item}', [LearningPathController::class, 'removeItem'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::post('/learn/{path}/publish', [LearningPathController::class, 'publish'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/learn/{path}/enroll', [LearningPathController::class, 'enroll'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/learn/{path}/fork', [LearningPathController::class, 'fork'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/learn/{path}/lessons/{item}/progress', [LearningPathController::class, 'progress'])->middleware(['auth:sanctum', 'throttle:120,1']);
Route::get('/learn/{path}/next', [LearningPathController::class, 'next'])->middleware('auth:sanctum');
Route::get('/learn/{path}/lessons/{item}/notes', [LearningPathController::class, 'notes'])->middleware('auth:sanctum');
Route::put('/learn/{path}/lessons/{item}/notes', [LearningPathController::class, 'saveNote'])->middleware(['auth:sanctum', 'throttle:60,1']);
Route::get('/learn/{path}/stats', [LearningPathController::class, 'stats'])->middleware('auth:sanctum');

// Product KPIs.
Route::get('/thumbnails/{sha256}', [ThumbnailController::class, 'show']);
Route::get('/telemetry/capture', [TelemetryController::class, 'capture'])->middleware('auth:sanctum');
Route::get('/telemetry/retrieval', [TelemetryController::class, 'retrieval'])->middleware('auth:sanctum');

// Publishing with locked credit.
Route::post('/publish', [PublishController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::get('/publications', [PublishController::class, 'index']);
Route::get('/publications/{publication}', [PublishController::class, 'show']);
Route::post('/publications/{publication}/reshare', [PublishController::class, 'reshare'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/publications/{publication}/save', [PublishController::class, 'save'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/publications/{publication}/report', [PublishController::class, 'report'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/publications/{publication}/hide', [PublishController::class, 'hide'])->middleware(['auth:sanctum', 'throttle:30,1']);

// Communities — curated, member-gated shelves.
Route::get('/community-categories', [CommunityController::class, 'categories']);
Route::post('/community-categories', [CommunityController::class, 'storeCategory'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::get('/communities', [CommunityController::class, 'index']);
Route::post('/communities', [CommunityController::class, 'store'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::get('/communities/mine', [CommunityController::class, 'mine'])->middleware('auth:sanctum');
Route::get('/communities/{community}/members', [CommunityController::class, 'members']);
Route::get('/communities/{community}', [CommunityController::class, 'show'])->middleware('auth:sanctum');
Route::post('/communities/{community}/join', [CommunityController::class, 'join'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::get('/communities/{community}/requests', [CommunityController::class, 'requests'])->middleware('auth:sanctum');
Route::post('/communities/{community}/memberships/{membership}/decide', [CommunityController::class, 'decide'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/communities/{community}/memberships/{membership}/remove', [CommunityController::class, 'removeMember'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::get('/communities/{community}/posts', [CommunityController::class, 'posts'])->middleware('auth:sanctum');
Route::post('/communities/{community}/posts', [CommunityController::class, 'storePost'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/communities/{community}/posts/{post}/comments', [CommunityController::class, 'comment'])->middleware(['auth:sanctum', 'throttle:30,1']);
Route::post('/communities/{community}/posts/{post}/hide', [CommunityController::class, 'hidePost'])->middleware(['auth:sanctum', 'throttle:30,1']);
