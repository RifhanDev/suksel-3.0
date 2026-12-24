<?php

namespace Tests\Feature;

use App\Http\Controllers\JawatankuasaPerolehanController;
use App\Http\Controllers\PerakuanJabatanController;
use App\Models\PerakuanJabatanKertasTaklimat;
use App\Models\PerakuanJabatanPengesyoranPembekal as Recommendation;
use App\Models\TenderTeknikalKerjaLampiran;
use App\Role;
use App\Support\TenderProcessStatus;
use App\Tender;
use App\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MeetingDecisionAuthorityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'decision_test', 'database.connections.decision_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::statement('CREATE TABLE tenders (id INTEGER PRIMARY KEY, uuid TEXT, name TEXT, no_tender TEXT,
            ref_number TEXT, submission_datetime TEXT, organization_unit_id INTEGER, status_process_id INTEGER,
            type TEXT, kaedah_perolehan_id INTEGER, anggaran_jabatan REAL, updated_at TEXT)');
        DB::statement('CREATE TABLE ref_kaedah_perolehans (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement("INSERT INTO ref_kaedah_perolehans VALUES (1, 'Tender'), (2, 'Sebut Harga')");
        DB::statement('CREATE TABLE jawatankuasa_perolehan_pemilihan_headers (tender_id INTEGER, kaedah_memuktamadkan_pembekal TEXT)');
        DB::statement('CREATE TABLE tender_kewangan_laporans (tender_id INTEGER)');
        DB::statement('CREATE TABLE tender_vendors (id INTEGER, tender_id INTEGER, participate INTEGER,
            eliminated_at TEXT, eliminated_process_id INTEGER, cancel_fg INTEGER)');

        foreach ([
            '2027_04_07_000001_create_perakuan_jabatan_kertas_taklimat_tables',
            '2027_04_07_000002_create_perakuan_jabatan_pengesyoran_pembekal_table',
            '2027_09_04_000001_create_perakuan_jabatan_pengesyoran_pembekal_items_table',
            '2027_12_19_000001_add_pihak_berkuasa_melulus_to_perakuan_jabatan',
        ] as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
    }

    public function test_only_submitted_assignments_for_each_role_and_unit_are_visible(): void
    {
        $this->tender(1, 10, Recommendation::LEMBAGA_AGENSI);
        $this->tender(2, 20, Recommendation::LEMBAGA_AGENSI);
        $this->tender(3, 10, Recommendation::LEMBAGA_NEGERI, 'quotation');
        $this->tender(4, 20, Recommendation::LEMBAGA_NEGERI);
        $this->tender(5, 10, Recommendation::JK_SEBUT_HARGA, 'quotation');
        $this->tender(6, 20, Recommendation::JK_SEBUT_HARGA, 'quotation');
        $this->tender(7, 10, null);
        $this->tender(8, 10, Recommendation::LEMBAGA_AGENSI, 'quotation');
        $this->tender(9, 10, Recommendation::JK_SEBUT_HARGA);
        $this->tender(10, 10, Recommendation::LEMBAGA_NEGERI, submitted: false);
        $this->tender(11, 20, Recommendation::JK_SEBUT_HARGA);
        DB::table('tenders')->where('id', 11)->update(['kaedah_perolehan_id' => 1]);
        DB::table('tenders')->where('id', 1)->update(['anggaran_jabatan' => 9000000]);

        foreach ([
            [10, ['Agency Lembaga Perolehan'], [8, 1]],
            [20, ['Agency Lembaga Perolehan'], [2]],
            [null, ['Lembaga Perolehan Negeri Selangor'], [4, 3]],
            [10, ['Jawatankuasa Sebut Harga Agensi'], [9, 5]],
            [20, ['Jawatankuasa Sebut Harga Agensi'], [11, 6]],
            [10, ['Lembaga Perolehan Negeri Selangor', 'Agency Lembaga Perolehan'], [8, 4, 3, 1]],
            [10, ['Admin', 'Jawatankuasa Sebut Harga Agensi', 'Agency Lembaga Perolehan'], [9, 8, 5, 1]],
            [null, ['Agency Lembaga Perolehan', 'Jawatankuasa Sebut Harga Agensi'], []],
            [10, ['Admin'], []],
        ] as [$unit, $roles, $expected]) {
            $this->loginWithRoles($unit, $roles);
            $list = (new JawatankuasaPerolehanController)->index()->getData()['tenders'];
            $this->assertSame($expected, $list->pluck('id')->all(), implode(', ', $roles));
        }
    }

    #[TestWith(['tender', Recommendation::LEMBAGA_NEGERI, 20])]
    #[TestWith(['tender', Recommendation::JK_SEBUT_HARGA, 10])]
    #[TestWith(['quotation', Recommendation::JK_SEBUT_HARGA, 10])]
    public function test_draft_round_trip_and_hantar_route_the_decision_and_lock_the_authority(
        string $type, string $authority, int $unit
    ): void
    {
        $tender = $this->tender(1, 10, null, $type, submitted: false);
        DB::table('tenders')->update(['status_process_id' => TenderProcessStatus::PENILAIAN_KEWANGAN]);
        $tender->refresh();
        $controller = new PerakuanJabatanController;
        $controller->pengesyoranPembekalSimpan(new Request([
            'pihak_berkuasa_melulus' => Recommendation::LEMBAGA_AGENSI,
        ]), $tender);
        $record = Recommendation::firstOrFail();
        $this->assertNull($record->submitted_at);
        $html = view('newModule.perakuanJabatan.pengesyoran_pembekal', [
            'tender' => $tender, 'pengesyoranPembekal' => $record,
        ])->render();
        $this->assertStringContainsString('value="lembaga_perolehan_agency" selected', $html);
        $this->assertStringContainsString('value="' . $authority . '"', $html);
        $header = PerakuanJabatanKertasTaklimat::create(['tender_id' => 1]);
        $header->items()->create(['slot_key' => 'ringkasan', 'kandungan' => 'Ringkasan'])
            ->files()->create(['file_path' => 'test.pdf', 'file_original_name' => 'test.pdf']);
        $controller->pengesyoranPembekalHantar(new Request([
            'pihak_berkuasa_melulus' => $authority,
        ]), $tender);
        $this->assertSame(TenderProcessStatus::jawatankuasaPerolehanListStatus(), $tender->fresh()->status_process_id);
        $this->loginWithRoles($unit, [Recommendation::AUTHORITY_ROLES[$authority]]);
        $this->assertTrue($tender->isVisibleToLembaga(auth()->user()));
        if ($authority === Recommendation::JK_SEBUT_HARGA) {
            $this->loginWithRoles(20, ['Jawatankuasa Sebut Harga Agensi']);
            $this->assertFalse($tender->isVisibleToLembaga(auth()->user()));
        }
        $this->expectException(ValidationException::class);
        $controller->pengesyoranPembekalSimpan(new Request([
            'pihak_berkuasa_melulus' => Recommendation::LEMBAGA_AGENSI,
        ]), $tender);
    }

    public function test_submission_requires_a_valid_authority(): void
    {
        $tender = $this->tender(1, 10, null, submitted: false);
        $controller = new PerakuanJabatanController;
        foreach ([null, 'unknown'] as $value) {
            try {
                $controller->pengesyoranPembekalHantar(new Request(['pihak_berkuasa_melulus' => $value]), $tender);
                $this->fail('Invalid authority accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('pihak_berkuasa_melulus', $e->errors());
            }
        }
    }

    public function test_direct_form_writes_and_reports_enforce_the_same_authority(): void
    {
        $tender = $this->tender(1, 10, Recommendation::LEMBAGA_AGENSI);
        $this->loginWithRoles(10, ['Lembaga Perolehan Negeri Selangor']);
        $controller = new JawatankuasaPerolehanController;
        $file = (new TenderTeknikalKerjaLampiran)->setRelation('tender', $tender);
        request()->merge(['tender' => $tender->uuid]);
        foreach ([
            'form' => [],
            'store' => [new Request(['tender' => 1])],
            'hantarPemilihanPembekal' => [new Request(['tender' => $tender->uuid])],
            'muatTurunLaporanTeknikal' => [$tender],
            'muatTurunLaporanKewangan' => [$tender],
            'muatTurunLampiranTeknikalKerja' => [$file],
        ] as $action => $args) {
            try {
                $controller->$action(...$args);
                $this->fail("Unexpected access to $action");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), $action);
            }
        }
    }

    private function tender(int $id, int $unit, ?string $authority, string $type = 'tender', bool $submitted = true): Tender
    {
        DB::table('tenders')->insert([
            'id' => $id, 'uuid' => "tender-$id", 'type' => $type, 'organization_unit_id' => $unit,
            'status_process_id' => TenderProcessStatus::jawatankuasaPerolehanListStatus(),
        ]);
        Recommendation::create([
            'tender_id' => $id, 'pihak_berkuasa_melulus' => $authority, 'submitted_at' => $submitted ? now() : null,
        ]);

        return Tender::findOrFail($id);
    }

    private function loginWithRoles(?int $unit, array $roles): void
    {
        $user = new User(['organization_unit_id' => $unit]);
        $user->setRelation('roles', new Collection(array_map(fn ($name) => new Role(['name' => $name]), $roles)));
        $this->actingAs($user);
    }
}
