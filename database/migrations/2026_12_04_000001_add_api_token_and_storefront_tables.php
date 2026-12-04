<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'api_token')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('api_token', 80)->nullable()->unique()->after('remember_token');
            });
        }

        if (! Schema::hasTable('contact_inquiries')) {
            Schema::create('contact_inquiries', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->index();
                $table->string('subject')->default('General Inquiry');
                $table->text('message');
                $table->string('status')->default('new')->index();
                $table->timestampsTz();
            });
        }

        if (! Schema::hasTable('newsletter_subscribers')) {
            Schema::create('newsletter_subscribers', function (Blueprint $table): void {
                $table->id();
                $table->string('email')->unique();
                $table->string('source')->default('storefront');
                $table->timestampTz('subscribed_at')->useCurrent();
                $table->timestampsTz();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('contact_inquiries');

        if (Schema::hasColumn('users', 'api_token')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('api_token');
            });
        }
    }
};
