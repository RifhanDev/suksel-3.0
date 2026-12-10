<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Excel;
use App\Exports\VendorCodes;
use App\Vendor;
use App\Code;
use App\VendorCode;

use App\Http\Controllers\Concerns\AuthorizesReportAccess;

class ReportVendorCodeController extends Controller
{
	use AuthorizesReportAccess;

	public function index()
	{
		if ($denied = $this->denyUnlessReport('Report:view:vendor_code')) {
			return $denied;
		}

		return view('reports.vendor.code.index');
	}

	public function excel(Request $request)
	{
		if ($denied = $this->denyUnlessReport('Report:view:vendor_code')) {
			return $denied;
		}

		[
			$mof_codes,
			$cidb_codes,
			$cidb_grades,
			$mof_empty,
			$cidb_empty,
			$grade_empty,
			$vendors,
			$district,
			$district_id,
			$selectedMofCodeIds,
			$selectedCidbCodeIds,
			$selectedCidbGradeIds,
		] = $this->resolveReport($request);

		return Excel::download(new VendorCodes(
			$vendors,
			$selectedMofCodeIds,
			$selectedCidbCodeIds,
			$selectedCidbGradeIds
		), 'Senarai Syarikat Mengikut Kod Bidang.xlsx');
	}

	public function view(Request $request)
	{
		if ($denied = $this->denyUnlessReport('Report:view:vendor_code')) {
			return $denied;
		}

		[
			$mof_codes,
			$cidb_codes,
			$cidb_grades,
			$mof_empty,
			$cidb_empty,
			$grade_empty,
			$vendors,
			$district,
			$district_id,
			$selectedMofCodeIds,
			$selectedCidbCodeIds,
			$selectedCidbGradeIds,
		] = $this->resolveReport($request);

		if ($mof_empty && $cidb_empty && $grade_empty) {
			$title = 'Senarai Syarikat Mengikut Kod Bidang';
			$error = 'Sila pastikan pilihan medan adalah betul.';

			return view('reports.error', compact('title', 'error'));
		}

		return view('reports.vendor.code.view', compact(
			'mof_empty',
			'cidb_empty',
			'grade_empty',
			'mof_codes',
			'cidb_codes',
			'cidb_grades',
			'selectedMofCodeIds',
			'selectedCidbCodeIds',
			'selectedCidbGradeIds',
			'vendors',
			'district',
			'district_id'
		));
	}

	/**
	 * @return array{
	 *     0: array,
	 *     1: array,
	 *     2: \Illuminate\Support\Collection,
	 *     3: bool,
	 *     4: bool,
	 *     5: bool,
	 *     6: \Illuminate\Support\Collection,
	 *     7: mixed,
	 *     8: mixed,
	 *     9: array<int>,
	 *     10: array<int>,
	 *     11: array<int>
	 * }
	 */
	private function resolveReport(Request $request): array
	{
		$mof_codes = $request->input('mof_codes', []);
		$mof_codes = is_array($mof_codes) ? $mof_codes : [];
		$mof_empty = count($mof_codes) === 0
			|| (count($mof_codes) === 1 && empty($mof_codes[0]['codes'] ?? null));

		$cidb_codes = $request->input('cidb_codes', []);
		$cidb_codes = is_array($cidb_codes) ? $cidb_codes : [];
		$cidb_empty = count($cidb_codes) === 0
			|| (count($cidb_codes) === 1 && empty($cidb_codes[0]['codes'] ?? null));

		$cidb_grade_ids = $request->input('cidb_grades', []);
		$cidb_grade_ids = is_array($cidb_grade_ids) ? $cidb_grade_ids : [];
		$grade_empty = count(array_filter($cidb_grade_ids, fn ($id) => (int) $id > 0)) === 0;
		$cidb_grades = $grade_empty
			? collect()
			: Code::whereIn('id', $cidb_grade_ids)->get();

		$vendor_ids = [];

		if (! $mof_empty) {
			$vendor_ids = $this->mergeVendorIdsByCodeGroups($mof_codes, 'mof', $vendor_ids);
		}

		if (! $grade_empty) {
			$gradeVendorIds = VendorCode::query()
				->where('code_type', 'cidb-g')
				->whereIn('code_id', $cidb_grades->pluck('id'))
				->groupBy('vendor_id')
				->pluck('vendor_id')
				->map(fn ($id) => (int) $id)
				->all();

			$vendor_ids = $vendor_ids === []
				? $gradeVendorIds
				: array_values(array_intersect($vendor_ids, $gradeVendorIds));
		}

		if (! $cidb_empty) {
			// Stored code_type for CIDB bidang is cidb-c (not "cidb").
			$vendor_ids = $this->mergeVendorIdsByCodeGroups($cidb_codes, 'cidb-c', $vendor_ids);
		}

		$vendors = Vendor::query()->whereIn('id', $vendor_ids)->orderBy('name');

		$district_id = $request->input('district_id', null);
		$district = null;
		if ($district_id !== null && $district_id !== '' && (int) $district_id >= 0) {
			$district_id = (int) $district_id;
			if ($district_id === 0) {
				$vendors = $vendors->where(function ($query) {
					$query->whereNull('district_id')->orWhere('district_id', 0);
				});
				$district = Vendor::$districts['0'] ?? null;
			} elseif (Vendor::isAllSelangorDistrict($district_id)) {
				$vendors = $vendors->whereIn('district_id', Vendor::selangorDistrictIds());
				$district = Vendor::$districts[$district_id] ?? null;
			} else {
				$vendors = $vendors->where('district_id', $district_id);
				$district = Vendor::$districts[$district_id] ?? null;
			}
		} else {
			$district_id = null;
		}

		$selectedMofCodeIds = $this->selectedCodeIds($mof_codes);
		$selectedCidbCodeIds = $this->selectedCodeIds($cidb_codes);
		$selectedCidbGradeIds = $cidb_grades->pluck('id')->map(fn ($id) => (int) $id)->all();
		$vendors = $vendors->with(['user', 'vendorCodes.code'])->get();

		return [
			$mof_codes,
			$cidb_codes,
			$cidb_grades,
			$mof_empty,
			$cidb_empty,
			$grade_empty,
			$vendors,
			$district,
			$district_id,
			$selectedMofCodeIds,
			$selectedCidbCodeIds,
			$selectedCidbGradeIds,
		];
	}

	/**
	 * @param  array<int, array<string, mixed>>  $groups
	 * @param  array<int, int>  $vendorIds
	 * @return array<int, int>
	 */
	private function mergeVendorIdsByCodeGroups(array $groups, string $codeType, array $vendorIds): array
	{
		$matchedGroups = [];

		foreach ($groups as $group) {
			$codes = $group['codes'] ?? null;
			if (! is_array($codes) || $codes === []) {
				continue;
			}

			$innerRule = ($group['inner_rule'] ?? 'or') === 'and' ? 'and' : 'or';
			$joinRule = ($group['join_rule'] ?? 'or') === 'and' ? 'and' : 'or';
			$ids = $this->normalizeVendorIds(Vendor::withCodes($codes, $codeType, $innerRule));

			$matchedGroups[] = [
				'ids' => $ids,
				'join_rule' => $joinRule,
			];
		}

		if ($matchedGroups === []) {
			return $vendorIds;
		}

		$merged = $matchedGroups[0]['ids'];
		for ($i = 1; $i < count($matchedGroups); $i++) {
			// join_rule on group N-1 is the connector between group N-1 and N.
			$joinRule = $matchedGroups[$i - 1]['join_rule'] ?? 'or';
			$merged = $joinRule === 'and'
				? array_values(array_intersect($merged, $matchedGroups[$i]['ids']))
				: array_values(array_unique(array_merge($merged, $matchedGroups[$i]['ids'])));
		}

		if ($vendorIds === []) {
			return $merged;
		}

		return array_values(array_intersect($vendorIds, $merged));
	}

	/**
	 * @param  mixed  $ids
	 * @return array<int, int>
	 */
	private function normalizeVendorIds($ids): array
	{
		if ($ids instanceof \Illuminate\Support\Collection) {
			$ids = $ids->all();
		}

		if (! is_array($ids)) {
			return [];
		}

		return collect($ids)
			->map(fn ($id) => (int) $id)
			->filter(fn ($id) => $id > 0)
			->unique()
			->values()
			->all();
	}

	private function selectedCodeIds($groups): array
	{
		return collect(is_array($groups) ? $groups : [])
			->flatMap(fn ($group) => is_array($group['codes'] ?? null) ? $group['codes'] : [])
			->map(fn ($id) => (int) $id)
			->filter(fn ($id) => $id > 0)
			->unique()
			->values()
			->all();
	}
}
