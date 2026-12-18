<?php

use App\Filament\Resources\CaseResource\Pages\ViewCase;
use App\Http\Controllers\EvidenceFileController;
use App\Models\CaseModel;
use App\Models\User;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Evidence files are served only here, after authentication and MFA enforcement.
Route::get('/evidence/cases/{case}/media/{media}/{index}', EvidenceFileController::class)
    ->whereNumber(['case', 'media', 'index'])
    ->name('cases.media.file')
    ->middleware(['auth', EnsureMultiFactorAuthenticationIsEnabled::class, 'throttle:120,1']);

Route::get('/admin/cases/{case}/exhibit/preview', function (Request $request, CaseModel $case) {
    $user = Auth::user();
    abort_unless($user instanceof User && $user->isAdmin() && $user->is_active === true, 403);

    $validated = $request->validate(['photos' => ['nullable', 'string', 'max:1024']]);
    $selectedPhotos = array_values(array_filter(explode(',', $validated['photos'] ?? '')));
    abort_if(count($selectedPhotos) > 20, 422);
    $exhibits = ViewCase::getExhibitData($case, $selectedPhotos);
    ViewCase::logExhibit($case, $exhibits, 'EXHIBIT_PREVIEWED');

    return view('filament.pages.case-exhibit-report', [
        'case' => $case,
        'exhibits' => $exhibits,
        'preview' => true,
        'photos' => implode(',', $selectedPhotos),
    ]);
})->name('cases.exhibit.preview')->middleware([
    'auth',
    EnsureMultiFactorAuthenticationIsEnabled::class,
    'throttle:10,1',
]);

Route::get('/admin/cases/{case}/exhibit/pdf', function (Request $request, CaseModel $case) {
    $user = Auth::user();
    abort_unless($user instanceof User && $user->isAdmin() && $user->is_active === true, 403);

    $validated = $request->validate(['photos' => ['nullable', 'string', 'max:1024']]);
    $selectedPhotos = array_values(array_filter(explode(',', $validated['photos'] ?? '')));
    abort_if(count($selectedPhotos) > 20, 422);

    return ViewCase::generateExhibitPdf($case, $selectedPhotos);
})->name('cases.exhibit.pdf')->middleware([
    'auth',
    EnsureMultiFactorAuthenticationIsEnabled::class,
    'throttle:10,1',
]);
