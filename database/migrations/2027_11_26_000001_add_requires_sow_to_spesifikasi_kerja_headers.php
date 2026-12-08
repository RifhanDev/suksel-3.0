<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('spesifikasi_kerja_headers')
            || Schema::hasColumn('spesifikasi_kerja_headers', 'requires_sow')) {
            return;
        }

        Schema::table('spesifikasi_kerja_headers', function (Blueprint $table) {
            $table->boolean('requires_sow')->default(false)->after('status');
        });

        if (Schema::hasTable('spesifikasi_kerja_files')) {
            DB::table('spesifikasi_kerja_headers')
                ->whereIn('id', DB::table('spesifikasi_kerja_files')
                    ->select('spesifikasi_kerja_header_id')
                    ->whereNull('spesifikasi_kerja_item_id')
                    ->where('file_type', 'sow'))
                ->update(['requires_sow' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('spesifikasi_kerja_headers')
            && Schema::hasColumn('spesifikasi_kerja_headers', 'requires_sow')) {
            Schema::table('spesifikasi_kerja_headers', function (Blueprint $table) {
                $table->dropColumn('requires_sow');
            });
        }
    }
};
