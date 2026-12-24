<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('perakuan_jabatan_pengesyoran_pembekals', function (Blueprint $table) {
            // Drafts and older submissions have no recorded authority.
            $table->string('pihak_berkuasa_melulus', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('perakuan_jabatan_pengesyoran_pembekals', function (Blueprint $table) {
            $table->dropColumn('pihak_berkuasa_melulus');
        });
    }
};
