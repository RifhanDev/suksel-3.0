<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CATEGORY = 'technical';
    private const TYPE = 'borang_atas_talian';
    private const TITLE = 'Skop Kerja (SOW)';

    public function up(): void
    {
        if (! Schema::hasTable('standard_checklist_items')) {
            return;
        }

        $query = DB::table('standard_checklist_items')
            ->where('category', self::CATEGORY)
            ->where('type', self::TYPE)
            ->where('title', self::TITLE);

        if ($query->exists()) {
            $query->update([
                'mechanism_default' => null,
                'vendor_action_default' => null,
                'action_url' => '/skop-kerja',
                'is_active' => true,
                'sort_order' => 13,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('standard_checklist_items')->insert([
            'uuid' => (string) Str::uuid(),
            'category' => self::CATEGORY,
            'type' => self::TYPE,
            'title' => self::TITLE,
            'mechanism_default' => null,
            'vendor_action_default' => null,
            'action_url' => '/skop-kerja',
            'is_active' => true,
            'sort_order' => 13,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('standard_checklist_items')) {
            return;
        }

        DB::table('standard_checklist_items')
            ->where('category', self::CATEGORY)
            ->where('type', self::TYPE)
            ->where('title', self::TITLE)
            ->update(['is_active' => false, 'updated_at' => now()]);
    }
};
