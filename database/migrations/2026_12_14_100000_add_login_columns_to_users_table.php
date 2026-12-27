<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Login (step 2): Fortify's two-step login columns, plus the first-login steps (App\Support\FirstLogin):
 * a temporary password must be changed, and the user confirms they saved the recovery codes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set whenever someone else sets the password (scout:user:create, scout:user:reset).
            $table->boolean('must_change_password')->default(false)->after('password');
            $table->text('two_factor_secret')->nullable()->after('must_change_password');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            // When the user ticked "I've saved these codes somewhere safe" (first-login step 3).
            $table->timestamp('recovery_codes_saved_at')->nullable()->after('two_factor_confirmed_at');
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['must_change_password', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
                'recovery_codes_saved_at', 'last_login_at', 'last_login_ip']);
        });
    }
};
