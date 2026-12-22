<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecom_subscription', function (Blueprint $table) {
            $table->string('description', 2000)->change();
        });

        Schema::table('subscription_plan', function (Blueprint $table) {
            $table->string('description', 2000)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Retain descriptions longer than 255 characters on rollback.
    }
};
