<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->renameValue('perakuan_jabatan_pengesyoran_pembekal_items', 'syor_urusetia', 'Ditolak', 'Tidak Dipertimbangkan');
        $this->renameValue('tender_vendors', 'keputusan_urusetia', 'Ditolak', 'Tidak Dipertimbangkan');
    }

    public function down(): void
    {
        $this->renameValue('perakuan_jabatan_pengesyoran_pembekal_items', 'syor_urusetia', 'Tidak Dipertimbangkan', 'Ditolak');
        $this->renameValue('tender_vendors', 'keputusan_urusetia', 'Tidak Dipertimbangkan', 'Ditolak');
    }

    private function renameValue(string $table, string $column, string $from, string $to): void
    {
        if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
            DB::table($table)->where($column, $from)->update([$column => $to]);
        }
    }
};
