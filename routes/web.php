<?php

use App\Http\Controllers\FieldReportExportController;
use App\Http\Controllers\ProjectRecordExportController;
use App\Http\Controllers\PwaController;
use App\Http\Middleware\RedirectInsecurePwaRequests;
use App\Livewire\Account\Tokens;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Catalogs\Index as CatalogsIndex;
use App\Livewire\Catalogs\Show as CatalogShow;
use App\Livewire\Dashboard;
use App\Livewire\Devices\Index as DevicesIndex;
use App\Livewire\FieldRecords\Index as FieldRecordsIndex;
use App\Livewire\Projects\CreateWizard;
use App\Livewire\Projects\Form as ProjectForm;
use App\Livewire\Projects\ImportCyberTracker;
use App\Livewire\Projects\Index as ProjectsIndex;
use App\Livewire\Projects\Show as ProjectShow;
use App\Livewire\Roles\Index as RolesIndex;
use App\Livewire\Users\Index as UsersIndex;
use App\Livewire\Workers\Index as WorkersIndex;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware(RedirectInsecurePwaRequests::class)->group(function () {
    Route::get('/app/sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.sw');
    Route::get('/app/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
    Route::get('/app/{any?}', [PwaController::class, 'index'])
        ->where('any', '.*')
        ->name('pwa.index');
});

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::livewire('/login', Login::class)->name('login');
    Route::livewire('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::livewire('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

Route::middleware('auth')->group(function () {
    Route::livewire('/account/tokens', Tokens::class)->name('account.tokens');
    Route::livewire('/dashboard', Dashboard::class)->name('dashboard');
    Route::livewire('/field-records', FieldRecordsIndex::class)
        ->name('field-records.index')
        ->middleware('can:viewAny,App\Models\FieldReport');
    Route::get('/field-reports/{fieldReport}/export.csv', FieldReportExportController::class)
        ->name('field-reports.export');
    Route::livewire('/users', UsersIndex::class)
        ->name('users.index')
        ->middleware('can:viewAny,App\Models\User');
    Route::livewire('/roles', RolesIndex::class)
        ->name('roles.index')
        ->middleware('can:viewAny,App\Models\Role');
    Route::livewire('/workers', WorkersIndex::class)
        ->name('workers.index')
        ->middleware('can:viewAny,App\Models\Worker');
    Route::livewire('/devices', DevicesIndex::class)
        ->name('devices.index')
        ->middleware('can:viewAny,App\Models\Device');
    Route::livewire('/projects', ProjectsIndex::class)
        ->name('projects.index')
        ->middleware('can:viewAny,App\Models\Project');
    Route::livewire('/projects/create', CreateWizard::class)
        ->name('projects.create')
        ->middleware('can:create,App\Models\Project');
    Route::livewire('/projects/import', ImportCyberTracker::class)
        ->name('projects.import')
        ->middleware('can:create,App\Models\Project');
    Route::livewire('/projects/{project}/edit', ProjectForm::class)
        ->name('projects.edit')
        ->middleware('can:viewAny,App\Models\Project');
    Route::livewire('/projects/{project}', ProjectShow::class)
        ->name('projects.show')
        ->middleware('can:viewAny,App\Models\Project');
    Route::get('/projects/{project}/records/export/{format}', [ProjectRecordExportController::class, 'export'])
        ->whereIn('format', ['csv', 'geojson', 'kml'])
        ->name('projects.records.export');
    Route::get('/projects/{project}/records/{record}/photos/{photo}', [ProjectRecordExportController::class, 'photo'])
        ->name('projects.records.photo');
    Route::livewire('/catalogs', CatalogsIndex::class)
        ->name('catalogs.index')
        ->middleware('can:viewAny,App\Models\Catalog');
    Route::livewire('/catalogs/{catalog}', CatalogShow::class)
        ->name('catalogs.show')
        ->middleware('can:viewAny,App\Models\Catalog');
});

if (app()->environment('local')) {
    Route::view('/estilos', 'style-guide')->name('style-guide');
}
