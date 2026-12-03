<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('keys', function (Blueprint $table): void {
            $table->string('code', 40)->nullable();
            $table->foreignId('space_id')->nullable()->constrained('spaces')->restrictOnDelete();
            $table->json('rules')->nullable();
            $table->string('block_kind', 20)->nullable();
            $table->string('block_reason', 255)->nullable();
            $table->timestamp('block_starts_at')->nullable();
            $table->timestamp('block_ends_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->boolean('active')->default(true)->change();
        });

        foreach (DB::table('keys')->whereNull('code')->pluck('id') as $id) {
            DB::table('keys')->where('id', $id)->update(['code' => 'CH-'.str_pad((string) $id, 3, '0', STR_PAD_LEFT)]);
        }

        Schema::table('keys', function (Blueprint $table): void {
            $table->string('code', 40)->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        Schema::table('keys', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->dropConstrainedForeignId('space_id');
            $table->dropColumn(['code', 'rules', 'block_kind', 'block_reason', 'block_starts_at', 'block_ends_at', 'archived_at']);
        });
    }
};
