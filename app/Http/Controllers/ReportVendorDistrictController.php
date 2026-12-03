<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Excel;
use App\Exports\VendorDistrict;
use App\Vendor;

use App\Http\Controllers\Concerns\AuthorizesReportAccess;

class ReportVendorDistrictController extends Controller
{
	use AuthorizesReportAccess;

	public function index() {
		if ($denied = $this->denyUnlessReport('Report:view:vendor_district')) {
			return $denied;
		}

       
      return view('reports.vendor.district.index');
   }

   public function view(Request $request) {
		if ($denied = $this->denyUnlessReport('Report:view:vendor_district')) {
			return $denied;
		}


		$district   = $request->input('district', []);
		$perPageOptions = [10, 25, 50, 100];
		$perPage = (int) $request->input('per_page', 100);
		if (!in_array($perPage, $perPageOptions, true)) {
			$perPage = 100;
		}
		$districtOpts = array_keys(array_merge(['all' => 'Semua'] + Vendor::$districts));
		
		$validator = Validator::make([
			'district'  => $district
		],[
			'district'  => 'required|in:' . implode(',', $districtOpts)
		]);
		$validator->setAttributeNames([
			'district'  => 'Daerah'
		]);
		
		if($validator->fails()) {
			$title = 'Senarai Syarikat Mengikut Daerah';
			$error = 'Sila pastikan pilihan medan adalah betul.';
			return view('reports.error', compact('title', 'error'));
		}
		
		$vendors = Vendor::orderBy('name', 'asc');
		
		if($district != 'all') {
			if($district > 0) {
				$vendors    = $vendors->where('district_id', $district);
			} else {
				$vendors    = $vendors->whereNull('district_id')->orWhere('district_id', '=', 0);
			}
		}
		
		$vendors = $vendors->paginate($perPage);
		
		return view('reports.vendor.district.view', compact('vendors', 'district', 'perPage', 'perPageOptions'));
	}

   public function excel(Request $request) {
		if ($denied = $this->denyUnlessReport('Report:view:vendor_district')) {
			return $denied;
		}

        	$district = $request->input('district', []);
        	$vendors    = Vendor::orderBy('name', 'asc');

        	if($district != 'all') {
            if($district > 0) {
                	$vendors = $vendors->where('district_id', $district);
            } else {
                	$vendors = $vendors->whereNull('district_id')->orWhere('district_id', '=', 0);
            }
        	}

        	$vendors = $vendors->get();

        	return Excel::download(new VendorDistrict($district, $vendors), 'Senarai Syarikat Mengikut Daerah.xlsx');
   }

}
