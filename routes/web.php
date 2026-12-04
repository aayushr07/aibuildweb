<?php

use App\Http\Controllers\ClarificationController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\StudioAuthController;
use App\Http\Controllers\WebsiteController;
use App\Http\Middleware\StudioAuthMiddleware;
use Illuminate\Support\Facades\Route;

// Public main page (shows showcase of published websites + intake form; AI generation & studio actions require admin login)
Route::get('/', [WebsiteController::class, 'index'])->name('home');

// Admin login / logout routes (only enforced when STUDIO_PASSWORD is set)
Route::get('/admin/login', [StudioAuthController::class, 'showLogin'])->name('studio.login');
Route::post('/admin/login', [StudioAuthController::class, 'login'])->middleware('throttle:10,1')->name('studio.login.submit');
Route::post('/admin/logout', [StudioAuthController::class, 'logout'])->name('studio.logout');

// Protected Studio & AI Generation routes
Route::middleware([StudioAuthMiddleware::class])->group(function () {
    Route::post('/settings/ai-key', [WebsiteController::class, 'storeSessionAiKey'])->name('settings.ai-key');

    Route::post('/websites', [WebsiteController::class, 'store'])->name('websites.store');
    Route::get('/websites/{website}', [WebsiteController::class, 'show'])->name('websites.show');
    Route::delete('/websites/{website}', [WebsiteController::class, 'destroy'])->name('websites.destroy');

    Route::post('/websites/{website}/sources', [WebsiteController::class, 'addSource'])->name('websites.sources.add');
    Route::post('/websites/{website}/clarifications/{clarification}/resolve', [ClarificationController::class, 'resolve'])->name('websites.clarifications.resolve');

    Route::post('/websites/{website}/generate', [WebsiteController::class, 'generate'])->name('websites.generate');
    Route::patch('/websites/{website}/theme', [WebsiteController::class, 'updateTheme'])->name('websites.theme.update');

    Route::patch('/websites/{website}/sections/{section}', [SectionController::class, 'update'])->name('websites.sections.update');
    Route::post('/websites/{website}/sections/{section}/regenerate', [SectionController::class, 'regenerate'])->name('websites.sections.regenerate');
    Route::post('/websites/{website}/sections/{section}/move', [SectionController::class, 'move'])->name('websites.sections.move');

    Route::post('/websites/{website}/publish', [WebsiteController::class, 'publish'])->name('websites.publish');
    Route::post('/websites/{website}/unpublish', [WebsiteController::class, 'unpublish'])->name('websites.unpublish');
    Route::get('/websites/{website}/preview', [WebsiteController::class, 'preview'])->name('websites.preview');
});

// Public published business websites remain accessible to all visitors
Route::get('/site/{slug}', [PublicSiteController::class, 'show'])->name('sites.public');
