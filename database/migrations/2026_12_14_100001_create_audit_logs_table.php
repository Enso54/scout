<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Write-once audit log (App\Models\AuditLog): logins, password and two-step changes, the scout:user:* commands. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // No foreign key: entries outlive the user they name (scout:user:remove).
            $table->foreignId('user_id')->nullable()->index();
            $table->string('user_name', 100)->nullable();
            $table->string('action', 50)->index();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
