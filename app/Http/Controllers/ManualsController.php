<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\User;

class ManualsController extends Controller
{

   public function index() {
        	
     	$user = auth()->user();
     	$content = '';
     	return view('documentation.default', compact('user', 'content'));
   }

	public function show($file) {

     	$user = auth()->user();

     	// Not logged in and vendors get the company manuals list
     	if ($file == 'pendaftaran' && (!$user || $user->hasRole('Vendor'))) {
     		$manuals = [
     			['title' => 'Syarikat', 'version' => null, 'file' => 'manual-pengguna-syarikat.pdf'],
     			['title' => 'Pengurusan Akaun Syarikat', 'version' => '1.0', 'file' => '11-pengurusan-akaun-syarikat.pdf'],
     		];

     		return view('documentation.agensi', compact('manuals'));
     	}

     	// Agency staff and Admin get the module manuals list
     	if ($file == 'pendaftaran') {
     		$manuals = [
     			['title' => 'Modul Tender Sebut Harga Bekalan & Perkhidmatan', 'version' => '1.1', 'file' => '1-modul-tender-sebut-harga-bekalan-perkhidmatan.pdf'],
     			['title' => 'Modul Tender Sebut Harga Kerja', 'version' => '1.1', 'file' => '2-modul-tender-sebut-harga-kerja.pdf'],
     			['title' => 'Modul Pembelian Terus', 'version' => '1.1', 'file' => '3-modul-pembelian-terus.pdf'],
     			['title' => 'Modul Lantikan Terus', 'version' => '1.1', 'file' => '4-modul-lantikan-terus.pdf'],
     			['title' => 'Bidaan', 'version' => '1.1', 'file' => '5-bidaan.pdf'],
     		];

     		// Super admin also sees the Syarikat manual
     		if ($user->hasRole('Admin')) {
     			$manuals[] = ['title' => 'Syarikat', 'version' => null, 'file' => 'manual-pengguna-syarikat.pdf'];
     			$manuals[] = ['title' => 'Pengurusan Akaun Syarikat', 'version' => '1.0', 'file' => '11-pengurusan-akaun-syarikat.pdf'];
     		}

     		$manuals[] = ['title' => 'Pentadbir', 'version' => null, 'file' => '7-pentadbir.pdf'];

     		// Company approvers (old PENGESAHAN menu rule)
     		if ($user->ability(['Admin'], ['Vendor:approve'])) {
     			$manuals[] = ['title' => 'Pengesahan Syarikat', 'version' => '1.0', 'file' => '8-pengesahan-syarikat.pdf'];
     		}

     		// Old SEMAK AKSES PENGGUNA and PENGURUSAN TENDER menu rule
     		if ($user->ability(['Admin', 'Agency Admin'], [])) {
     			$manuals[] = ['title' => 'Semakan Akaun Pengguna', 'version' => '1.0', 'file' => '9-semakan-akaun-pengguna.pdf'];
     			$manuals[] = ['title' => 'Senarai Hitam & Berita', 'version' => '1.0', 'file' => '10-senarai-hitam-berita.pdf'];
     		}

     		return view('documentation.agensi', compact('manuals'));
     	}

     	// $content = file_get_contents('app/views/documentation/'. $file . '.md');
     	$content = file_get_contents('../resources/views/documentation/'. $file . '.md');

     	return view('documentation.default', compact('user', 'content'));
   }

    // public function __construct()
    // {
    //     parent::__construct();
    //     View::share('controller', 'manuals');
    // }
}
