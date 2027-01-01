<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComposerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\GuestCommentController;
use App\Http\Controllers\MemberActionController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\VideoUploadController;
use App\Http\Middleware\EnsureOwner;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/posts/{slug}', [SiteController::class, 'post'])->name('post.show');
Route::get('/category/{slug}', [SiteController::class, 'category'])->name('category.show');
Route::get('/tag/{tag}', [SiteController::class, 'hashtag'])->name('hashtag.show');
Route::get('/p/{slug}', [SiteController::class, 'page'])->name('page.show');
Route::get('/feed', [SiteController::class, 'feed'])->name('feed');
Route::get('/app', [SiteController::class, 'readerApp'])->name('reader-app');
Route::get('/get-ownbook', [SiteController::class, 'getOwnbook'])->name('get-ownbook');
Route::get('/sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SiteController::class, 'robots'])->name('robots');
Route::get('/lang/{code}', [SiteController::class, 'switchLocale'])->name('locale.switch')->where('code', '[a-z]{2,3}');
Route::get('/files/{attachment}/{name}', [FileController::class, 'show'])->name('file.show');

Route::get('/verify/{token}', [VerificationController::class, 'show'])->name('verify.show');
Route::post('/verify/{token}', [VerificationController::class, 'confirm'])->name('verify.confirm')->middleware('throttle:20,1');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/two-factor', [AuthController::class, 'showChallenge'])->name('two-factor.challenge');
    Route::post('/two-factor', [AuthController::class, 'challenge'])->middleware('throttle:login');
    Route::get('/two-factor/setup', [AuthController::class, 'showSetup'])->name('two-factor.setup');
    Route::post('/two-factor/setup', [AuthController::class, 'setup'])->middleware('throttle:login');

    Route::post('/posts/{post}/guest-comments', [GuestCommentController::class, 'store'])->name('post.guest-comment')->middleware('throttle:10,10');

    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');
    Route::get('/register/finish/{user}', [RegisterController::class, 'showFinish'])->name('register.finish')->middleware('signed');
    Route::post('/register/finish/{user}', [RegisterController::class, 'finish'])->middleware(['signed', 'throttle:login']);
});

// Signed-in members and the owner.
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::post('/account/name', [AccountController::class, 'updateName'])->name('account.name')->middleware('throttle:20,1');
    Route::post('/account/avatar', [AccountController::class, 'updateAvatar'])->name('account.avatar')->middleware('throttle:20,1');
    Route::delete('/account/avatar', [AccountController::class, 'removeAvatar'])->name('account.avatar.remove');
    Route::get('/account/recovery-codes', [AccountController::class, 'recovery'])->name('account.recovery');
    Route::post('/account/recovery-codes', [AccountController::class, 'newRecoveryCodes'])->name('account.recovery.new')->middleware('throttle:login');
    Route::post('/posts/{post}/comments', [MemberActionController::class, 'comment'])->name('post.comment')->middleware('throttle:20,10');
    Route::post('/posts/{post}/like', [MemberActionController::class, 'like'])->name('post.like')->middleware('throttle:60,1');
    Route::delete('/comments/{comment}', [MemberActionController::class, 'deleteComment'])->name('comment.delete')->middleware('throttle:30,1');
});

// The site owner only.
Route::middleware(['auth', EnsureOwner::class])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/settings', [DashboardController::class, 'settings'])->name('dashboard.settings');
    Route::post('/dashboard/profile', [DashboardController::class, 'profile'])->name('dashboard.profile');
    Route::post('/dashboard/sidebar', [DashboardController::class, 'sidebar'])->name('dashboard.sidebar');
    Route::post('/dashboard/site-icon', [DashboardController::class, 'siteIcon'])->name('dashboard.site-icon');
    Route::post('/dashboard/comments/{comment}', [DashboardController::class, 'moderate'])->name('dashboard.moderate');
    Route::post('/dashboard/apps/{client}/revoke', [DashboardController::class, 'revokeApp'])->name('dashboard.revoke');
    Route::post('/dashboard/members/{user}', [DashboardController::class, 'member'])->name('dashboard.member');
    Route::post('/dashboard/api-keys', [DashboardController::class, 'createApiKey'])->name('dashboard.api-keys')->middleware('throttle:20,1');
    Route::delete('/dashboard/api-keys/{apiKey}', [DashboardController::class, 'revokeApiKey'])->name('dashboard.api-keys.revoke');
    Route::post('/dashboard/import-token', [DashboardController::class, 'importToken'])->name('dashboard.import-token');
    Route::delete('/dashboard/import-token', [DashboardController::class, 'revokeImportToken']);

    Route::post('/dashboard/posts', [ComposerController::class, 'store'])->name('composer.store');
    Route::delete('/dashboard/posts/{post}', [DashboardController::class, 'deletePost'])->name('post.delete');
    Route::get('/dashboard/posts/{post}/edit', [ComposerController::class, 'edit'])->name('post.edit');
    Route::post('/dashboard/posts/{post}/edit', [ComposerController::class, 'update'])->name('post.update');
    Route::post('/dashboard/posts/{post}/pin', [DashboardController::class, 'pin'])->name('post.pin');
    Route::post('/dashboard/posts/{post}/publish', [DashboardController::class, 'publish'])->name('post.publish');
    Route::get('/dashboard/posts/{post}/reactions', [DashboardController::class, 'reactions'])->name('post.reactions');
    Route::delete('/dashboard/attachments/{attachment}', [DashboardController::class, 'deleteAttachment'])->name('attachment.delete');
    Route::get('/dashboard/pages', [PageController::class, 'index'])->name('pages');
    Route::post('/dashboard/pages', [PageController::class, 'store'])->name('pages.store');
    Route::get('/dashboard/pages/new', [PageController::class, 'create'])->name('pages.create');
    Route::get('/dashboard/pages/{page}/edit', [PageController::class, 'edit'])->name('pages.edit');
    Route::post('/dashboard/pages/{page}', [PageController::class, 'update'])->name('pages.update');
    Route::post('/dashboard/pages/{page}/move', [PageController::class, 'move'])->name('pages.move');
    Route::delete('/dashboard/pages/{page}', [DashboardController::class, 'deletePage'])->name('page.delete');
    Route::get('/dashboard/preview', [ComposerController::class, 'preview'])->name('composer.preview')->middleware('throttle:60,1');
    Route::post('/dashboard/uploads', [ComposerController::class, 'inlineImage'])->name('composer.upload')->middleware('throttle:120,1');
    // A video arrives in many small requests, so these have no rate limit (owner only).
    Route::post('/dashboard/videos', [VideoUploadController::class, 'start'])->name('video.start');
    Route::get('/dashboard/videos/{id}', [VideoUploadController::class, 'show']);
    Route::post('/dashboard/videos/{id}', [VideoUploadController::class, 'append']);
    Route::delete('/dashboard/videos/{id}', [VideoUploadController::class, 'destroy']);

    Route::post('/dashboard/reader-list', [DirectoryController::class, 'ask'])->name('directory.ask')->middleware('throttle:5,10');
    Route::delete('/dashboard/reader-list/{directoryRequest}', [DirectoryController::class, 'forget'])->name('directory.forget');

    Route::get('/dashboard/updates', [UpdateController::class, 'show'])->name('updates');
    Route::post('/dashboard/updates', [UpdateController::class, 'prepare'])->name('updates.prepare');
    Route::post('/dashboard/updates/caches', [UpdateController::class, 'caches'])->name('updates.caches');
});
