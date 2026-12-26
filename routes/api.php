<?php

declare(strict_types=1);

use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\RazorpayWebhookController;
use App\Http\Controllers\Api\RewardController;
use App\Http\Controllers\Api\ShiprocketWebhookController;
use App\Http\Controllers\Api\StorefrontAuthController;
use App\Http\Controllers\Api\StorefrontContentController;
use App\Http\Controllers\BillingDocumentController;
use Illuminate\Support\Facades\Route;

// Public Storefront Configuration, Catalog & Utilities
Route::get('/storefront/config', [CheckoutController::class, 'config'])->name('api.storefront.config');
Route::get('/products', [StorefrontContentController::class, 'products'])->name('api.products.index');
Route::get('/check-pincode', [StorefrontContentController::class, 'checkPincode'])->name('api.check-pincode');
Route::get('/referral/validate', [StorefrontContentController::class, 'validateReferral'])->name('api.referral.validate');
Route::get('/rewards/catalog', [RewardController::class, 'catalog'])->name('api.rewards.catalog');
Route::post('/contact', [StorefrontContentController::class, 'contact'])->name('api.contact.store');
Route::post('/newsletter', [StorefrontContentController::class, 'newsletter'])->name('api.newsletter.store');

// Customer Authentication & Account APIs
Route::prefix('auth')->group(function (): void {
    Route::post('/register', [StorefrontAuthController::class, 'register'])->name('api.auth.register');
    Route::post('/login', [StorefrontAuthController::class, 'login'])->name('api.auth.login');
    Route::post('/otp/send', [StorefrontAuthController::class, 'sendOtp'])->name('api.auth.otp.send');
    Route::post('/otp/verify', [StorefrontAuthController::class, 'verifyOtp'])->name('api.auth.otp.verify');
    Route::get('/me', [StorefrontAuthController::class, 'me'])->name('api.auth.me');
    Route::patch('/me', [StorefrontAuthController::class, 'updateProfile'])->name('api.auth.update');
    Route::post('/logout', [StorefrontAuthController::class, 'logout'])->name('api.auth.logout');
});

// Account Dashboard, Referral Code & Addresses
Route::prefix('account')->group(function (): void {
    Route::get('/dashboard', [StorefrontAuthController::class, 'dashboard'])->name('api.account.dashboard');
    Route::post('/referral-code', [StorefrontAuthController::class, 'updateReferralCode'])->name('api.account.referral-code');
    Route::post('/addresses', [StorefrontAuthController::class, 'storeAddress'])->name('api.account.addresses.store');
    Route::get('/invoices/{invoice}/print', [BillingDocumentController::class, 'printInvoice'])->name('api.account.invoices.print');
    Route::get('/invoices/{invoice}/pdf', [BillingDocumentController::class, 'downloadInvoicePdf'])->name('api.account.invoices.pdf');
    Route::get('/credit-notes/{creditNote}/print', [BillingDocumentController::class, 'printCreditNote'])->name('api.account.credit-notes.print');
    Route::get('/credit-notes/{creditNote}/pdf', [BillingDocumentController::class, 'downloadCreditNotePdf'])->name('api.account.credit-notes.pdf');
    Route::get('/rewards', [RewardController::class, 'accountSummary'])->name('api.account.rewards.summary');
    Route::post('/rewards/claim-qr', [RewardController::class, 'claimQr'])->name('api.account.rewards.claim-qr');
    Route::post('/rewards/redeem', [RewardController::class, 'redeem'])->name('api.account.rewards.redeem');
});

// Checkout, Order Tracking & Razorpay Payment Gateway
Route::prefix('checkout')->group(function (): void {
    Route::post('/create-order', [CheckoutController::class, 'createOrder'])->name('api.checkout.create-order');
    Route::post('/verify-payment', [CheckoutController::class, 'verifyPayment'])->name('api.checkout.verify-payment');
    Route::post('/payment-failed', [CheckoutController::class, 'paymentFailed'])->name('api.checkout.payment-failed');
});

Route::get('/orders/track', [CheckoutController::class, 'trackOrder'])->name('api.orders.track');

// Razorpay Server-to-Server Webhook (HMAC-SHA256 verified)
Route::post('/webhooks/razorpay', [RazorpayWebhookController::class, 'handle'])->name('api.webhooks.razorpay');

// Shiprocket Live Delivery Status Webhook
Route::post('/webhooks/shiprocket', [ShiprocketWebhookController::class, 'handle'])->name('api.webhooks.shiprocket');
