<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\ProductUnitLabelController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\BillingDocumentController;
use App\Http\Controllers\UnitScanController;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\OtpLogin;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Storefront\AccountPage;
use App\Livewire\Storefront\CollectionsPage;
use App\Livewire\Storefront\HomePage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Storefront Home
Route::get('/', HomePage::class)->name('home');

// Storefront Browse & Collections Catalogue
Route::get('/collections/{slug?}', CollectionsPage::class)->name('collections.index');
Route::get('/shop', CollectionsPage::class)->name('shop');
Route::get('/search', CollectionsPage::class)->name('search');

Route::get('/products/{slug}', function (string $slug) {
    $product = \App\Models\Product::where('slug', $slug)->first();
    if ($product && $category = $product->categories->first()) {
        return redirect()->route('collections.index', ['cat' => $category->slug]);
    }
    return redirect()->route('collections.index');
})->name('products.show');

Route::get('/about', function () {
    return redirect('/#story-band');
})->name('about');

Route::get('/story', function () {
    return redirect('/#story-band');
})->name('story');

Route::get('/journal/{slug?}', function (?string $slug = null) {
    return redirect()->route('home');
})->name('journal.index');

Route::get('/cart', function () {
    return redirect()->route('home');
})->name('cart');

Route::get('/account', AccountPage::class)->name('account');

// Admin & Vendor Panel Subdomain Shortcuts (only when subdomain routing is active)
if (config('domains.panel_mode', 'domain') !== 'path') {
    Route::get('/admin', function () {
        return redirect('http://' . config('domains.admin', 'admin.henley.com'));
    })->name('admin.redirect');

    Route::get('/vendor', function () {
        return redirect('http://' . config('domains.vendor', 'vendor.henley.com'));
    })->name('vendor.redirect');
}

// Serialized Piece QR Scan & Admin Printable Label Sheets
Route::get('/u/{code}', [UnitScanController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('units.scan');

Route::middleware('auth')->group(function (): void {
    Route::get('/admin/unit-labels/print', [ProductUnitLabelController::class, 'print'])
        ->name('admin.unit-labels.print');
    Route::get('/admin/unit-labels/csv', [ProductUnitLabelController::class, 'csv'])
        ->name('admin.unit-labels.csv');

    Route::get('/billing/invoices/{invoice}/print', [BillingDocumentController::class, 'printInvoice'])
        ->name('billing.invoices.print');
    Route::get('/billing/invoices/{invoice}/pdf', [BillingDocumentController::class, 'downloadInvoicePdf'])
        ->name('billing.invoices.pdf');
    Route::get('/billing/credit-notes/{creditNote}/print', [BillingDocumentController::class, 'printCreditNote'])
        ->name('billing.credit-notes.print');
    Route::get('/billing/credit-notes/{creditNote}/pdf', [BillingDocumentController::class, 'downloadCreditNotePdf'])
        ->name('billing.credit-notes.pdf');
});

// Guest Storefront Authentication Routes
Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
    Route::get('/login/otp', OtpLogin::class)->name('login.otp');
    Route::get('/register', Register::class)->name('register');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

// Authenticated Customer Routes
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::get('/email/verify', VerifyEmail::class)->name('verification.notice');
});

// Signed Email Verification Route
Route::get('/email/verify/{id}/{hash}', EmailVerificationController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// Guest Checkout Session Marker (for Phase 09 checkout flow)
Route::post('/guest/continue', function (Request $request) {
    $request->session()->put('checkout.as_guest', true);

    return response()->json(['success' => true, 'guest' => true]);
})->name('guest.continue');

// Living Component Gallery (Guarded to local/staging/testing)
if (app()->environment(['local', 'staging', 'testing'])) {
    Route::get('/design', function () {
        return view('pages.design-gallery');
    })->name('design.gallery');
}

Route::get('/referral', function () {
    return redirect()->route('home');
})->name('referral');

