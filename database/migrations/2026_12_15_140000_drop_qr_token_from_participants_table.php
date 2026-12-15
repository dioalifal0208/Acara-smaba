<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('participants', 'qr_token')) {
            return;
        }

        Schema::table('participants', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('participants', 'qr_token')) {
            return;
        }

        Schema::table('participants', function (Blueprint $table) {
            $table->string('qr_token')->nullable();
        });

        DB::table('participants')->select('id')->orderBy('id')->each(function (object $row): void {
            DB::table('participants')->where('id', $row->id)->update(['qr_token' => Str::uuid()->toString()]);
        });

        Schema::table('participants', function (Blueprint $table) {
            $table->unique('qr_token');
        });
    }
};
