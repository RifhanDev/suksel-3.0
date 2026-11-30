<?php

use App\Http\Controllers\MailManagerController;
use App\Http\Controllers\TendersController;
use App\Http\Controllers\TransactionsController;
use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

Route::get('fpx_queue', [TransactionsController::class, 'queue_fpx_requery'])->name('fpx_queue');
Route::post('api_fpx_requery', [TransactionsController::class, 'api_fpx_requery'])->name('api_fpx_requery');

// SEARCH USERS FOR SELECTIZE AUTOCOMPLETE (JAWATANKUASA PELANTIKAN)
Route::get('search-users', function(Request $request) {
    $q = $request->input('q', '');
    $users = App\User::where('name', 'like', '%' . $q . '%')
                     ->limit(10)
                     ->get(['id', 'name', 'email']);
    return response()->json($users);
});

Route::prefix('v1')->group(function () {
    Route::middleware('api.compat:blacklist:read,bearer,body')->post(
        'blacklist',
        [\App\Http\Controllers\API\BlacklistVendorApiController::class, 'lookup']
    )->name('blacklistApi');
    Route::middleware('api.compat:prestasi:read,bearer,body')->post(
        'prestasi',
        [\App\Http\Controllers\API\ApiController::class, 'prestasi']
    )->name('prestasiApi');
    Route::middleware('api.compat:tender_winner:read,bearer,body')->post(
        'tender_winner',
        [\App\Http\Controllers\API\ApiController::class, 'tenderWinner']
    )->name('tenderWinnerApi');

    Route::middleware('api.compat:vendor:read,bearer,body')->group(function () {
        Route::post('vendor', 'App\Http\Controllers\API\ApiController@vendorApi')->name('vendorApi');
    });
    Route::middleware('api.compat:tender:read,bearer,body')->group(function () {
        Route::post('tender', 'App\Http\Controllers\API\ApiController@tenderApi')->name('tenderApi');
    });
    Route::middleware('api.compat:transaction:read,bearer,body')->group(function () {
        Route::post('transaction', 'App\Http\Controllers\API\ApiController@transactionApi')->name('transactionApi');
    });
    Route::middleware('api.compat:tender:read,bearer,body')->post(
        'tender_agency',
        'App\Http\Controllers\API\ApiController@tenderAgency'
    )->name('tenderAgencyApi'); //10-FEB-2025  API utk tender agency AUFA & MBSA
    Route::middleware('api.compat:vendor:read,bearer,body')->post(
        'detail_vendor',
        'App\Http\Controllers\API\ApiController@detailVendor'
    )->name('detailVendorApi'); //10-FEB-2025  API utk maklumat vendor AUFA & MBSA
    Route::middleware('api.compat:transaction:read,bearer,body')->post(
        'transaction_contract',
        'App\Http\Controllers\API\ApiController@transactionContract'
    )->name('transactionContractApi'); //10-FEB-2025  API utk transaksi tender agency AUFA & MBSA
    Route::middleware('auth:sanctum')->group(function () {
        Route::match(['get', 'post'], 'blacklist_vendor', 'App\Http\Controllers\API\BlacklistVendorApiController@index')->name('blacklistVendorApi');
    });

    // Inbound webhooks from STOS-EPENILAIAN-WEB
    Route::post('stos/webhook', 'App\Http\Controllers\API\StosWebhookController@handle')
        ->middleware('stos.api')
        ->name('stos.webhook');
});

// Penyediaan Iklan API (used by StosBackendClient when STOS_BACKEND_URL points here)
Route::middleware('stos.api')->group(function () {
    Route::get('tenders/{tender}/penyediaan-iklan', 'App\Http\Controllers\API\PenyediaanIklanApiController@show');
    Route::post('tenders/{tender}/penyediaan-iklan', 'App\Http\Controllers\API\PenyediaanIklanApiController@store');
    Route::post('tenders/{tender}/penyediaan-iklan/submit', 'App\Http\Controllers\API\PenyediaanIklanApiController@submit');
});

Route::get('/mail-manager/test', [MailManagerController::class, 'test']);
Route::get('/mail-manager/unsend-today-email', [MailManagerController::class, 'resend_unsend_daily_email']);
Route::get('/mail-manager/unsend-weekly-email', [MailManagerController::class, 'resend_unsend_this_week_email']);
Route::get('/mail-manager/unsend-monthly-email', [MailManagerController::class, 'resend_unsend_this_month_email']);
Route::get('/decrypt/{string}', [MailManagerController::class, 'decrypt']);
Route::get('/encrypt/{id}', [MailManagerController::class, 'encrypt']);
Route::get('/test-email', [MailManagerController::class, 'test_email']);
Route::post('regen-tender-eligible', [TendersController::class, 'regen_tender_eligible'])
    ->middleware('stos.api');
