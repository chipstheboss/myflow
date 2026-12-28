<?php

use App\Http\Controllers\DemoController;
use App\Http\Controllers\PageController;
use App\Http\Middleware\DemoOnly;
use App\Http\Middleware\NotBlocked;
use App\Http\Middleware\RefuseSellers;
use App\Http\Middleware\ShowSite;
use App\Livewire\Admin;
use App\Livewire\AutomationEditor;
use App\Livewire\Automations;
use App\Livewire\ConnectCourier;
use App\Livewire\ConnectStore;
use App\Livewire\ConnectWhatsapp;
use App\Livewire\CourierChoice;
use App\Livewire\CourierCities;
use App\Livewire\ImportOrders;
use App\Livewire\Login;
use App\Livewire\NewAutomation;
use App\Livewire\NewOrder;
use App\Livewire\OrderPage;
use App\Livewire\Orders;
use App\Livewire\Register;
use App\Livewire\Setup;
use App\Livewire\TestAutomation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// The public website. Its home page is "/", below: see ShowSite.
Route::view('/tarifs', 'site.pricing')->name('pricing');

Route::middleware('guest')->group(function () {
    Route::get('/inscription', Register::class)->name('register');
    Route::get('/connexion', Login::class)->name('login');
});

Route::middleware(['auth:web', NotBlocked::class])->group(function () {
    Route::get('/', [PageController::class, 'home'])->middleware(ShowSite::class)->name('home');
    Route::get('/resultats', [PageController::class, 'results'])->name('results');
    Route::get('/suivi', Orders::class)->name('orders');
    Route::get('/suivi/nouvelle', NewOrder::class)->name('orders.new');
    Route::get('/suivi/{order}', OrderPage::class)->whereNumber('order')->name('orders.show');
    Route::get('/automatisations', Automations::class)->name('automations');
    Route::get('/automatisations/nouvelle', NewAutomation::class)->name('automations.new');
    Route::get('/automatisations/{automation}', AutomationEditor::class)->whereNumber('automation')->name('automations.edit');
    Route::get('/automatisations/{automation}/test', TestAutomation::class)->whereNumber('automation')->name('automations.test');
    Route::post('/a-faire/{alert}', [PageController::class, 'alertDone'])->whereNumber('alert')->name('alerts.done');
    Route::get('/messages', [PageController::class, 'messages'])->name('messages');
    Route::get('/reglages', [PageController::class, 'settings'])->name('settings');
    Route::get('/reglages/connexions', [PageController::class, 'connections'])->name('settings.connections');
    Route::get('/reglages/boutiques/ajouter', ConnectStore::class)->name('settings.stores');
    Route::get('/reglages/boutiques/exemple.csv', fn () => response()->download(resource_path('exemple-commandes.csv'), 'commandes-exemple.csv', ['Content-Type' => 'text/csv; charset=UTF-8']))->name('stores.example');
    Route::get('/reglages/boutiques/{store}', ConnectStore::class)->whereNumber('store')->name('settings.store');
    Route::get('/reglages/boutiques/{store}/fichier', ImportOrders::class)->whereNumber('store')->name('stores.file');
    Route::get('/reglages/livreurs', CourierChoice::class)->name('settings.couriers');
    Route::get('/reglages/livreurs/connecter', ConnectCourier::class)->name('settings.connect');
    Route::get('/reglages/whatsapp', ConnectWhatsapp::class)->name('settings.whatsapp');
    Route::get('/reglages/villes', CourierCities::class)->name('settings.cities');
    // For fake orders only. Off in production unless DEMO_PAGE says otherwise.
    Route::middleware(DemoOnly::class)->prefix('demonstration')->controller(DemoController::class)->group(function () {
        Route::get('/', 'show')->name('demo');
        Route::post('/commande', 'order')->name('demo.order');
        Route::post('/commande/{order}/oui', 'confirm')->whereNumber('order')->name('demo.confirm');
        Route::post('/colis/{parcel}', 'move')->whereNumber('parcel')->name('demo.move');
    });
    Route::get('/configuration/{step?}', Setup::class)->whereNumber('step')->name('setup');
    Route::post('/deconnexion', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});

// The admin has another login and another table: a seller's account never opens these pages.
Route::prefix('administration')->name('admin.')->group(function () {
    Route::get('/connexion', Admin\Login::class)->middleware('guest:admin')->name('login');
    Route::middleware([RefuseSellers::class, 'auth:admin'])->group(function () {
        Route::get('/', Admin\Clients::class)->name('clients');
        Route::get('/clients/{client}', Admin\Client::class)->where('client', '[0-9]{1,18}')->name('client');
        Route::get('/erreurs', Admin\Errors::class)->name('errors');
        Route::post('/deconnexion', function (Request $request) {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login');
        })->name('logout');
    });
});

// Every component on one page, to check them. It does not exist in production.
Route::get('/composants', function () {
    abort_unless(app()->environment('local', 'testing'), 404);

    return view('pages.components');
});
