<?php

namespace App\Models;

use App\Tender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PerakuanJabatanPengesyoranPembekal extends Model
{
    public const JK_SEBUT_HARGA = 'jawatankuasa_sebut_harga_agency';
    public const LEMBAGA_AGENSI = 'lembaga_perolehan_agency';
    public const LEMBAGA_NEGERI = 'lembaga_perolehan_negeri_selangor';

    public const AUTHORITY_ROLES = [
        self::JK_SEBUT_HARGA => 'Jawatankuasa Sebut Harga Agensi',
        self::LEMBAGA_AGENSI => 'Agency Lembaga Perolehan',
        self::LEMBAGA_NEGERI => 'Lembaga Perolehan Negeri Selangor',
    ];

    public static function authorityOptions(): array
    {
        $options = self::AUTHORITY_ROLES;
        $options[self::LEMBAGA_AGENSI] = 'Lembaga Perolehan Agensi';

        return $options;
    }

    protected $table = 'perakuan_jabatan_pengesyoran_pembekals';

    protected $fillable = [
        'tender_id',
        'pihak_berkuasa_melulus',
        'catatan',
        'sahkan_petender_layak',
        'pengesahan_bidaan',
        'submitted_at',
    ];

    protected $casts = [
        'sahkan_petender_layak' => 'boolean',
        'pengesahan_bidaan' => 'boolean',
        'submitted_at' => 'datetime',
    ];

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class, 'tender_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PerakuanJabatanPengesyoranPembekalItem::class, 'pengesyoran_pembekal_id');
    }
}
