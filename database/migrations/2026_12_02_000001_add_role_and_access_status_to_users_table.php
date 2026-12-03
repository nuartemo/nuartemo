<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 20)->default('estudante')->index();
            $table->string('access_status', 20)->default('active')->index();
            $table->timestamp('suspended_until')->nullable();
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
        });

        // Contas existentes eram equipe vinculada manualmente; is_admin vira administrador.
        DB::table('users')->where('is_admin', true)->update(['role' => 'admin']);
        DB::table('users')->where('is_admin', false)->update(['role' => 'bolsista']);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_admin')->default(false);
        });

        DB::table('users')->where('role', 'admin')->update(['is_admin' => true]);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role']);
            $table->dropIndex(['access_status']);
            $table->dropColumn(['role', 'access_status', 'suspended_until']);
        });
    }
};
