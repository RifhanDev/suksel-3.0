<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithTitle;

class VendorCodes implements FromView, WithTitle
{
	public function __construct(
		private $vendors,
		private array $selectedMofCodeIds = [],
		private array $selectedCidbCodeIds = [],
		private array $selectedCidbGradeIds = []
	) {
	}

   public function view(): View {
        	return view('reports.vendor.code.excel', [
				'vendors'  => $this->vendors,
				'selectedMofCodeIds' => $this->selectedMofCodeIds,
				'selectedCidbCodeIds' => $this->selectedCidbCodeIds,
				'selectedCidbGradeIds' => $this->selectedCidbGradeIds,
        	]);
   }

   public function title(): string {
      return 'Senarai';
   }
}
