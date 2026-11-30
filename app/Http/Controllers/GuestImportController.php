<?php

namespace App\Http\Controllers;

use App\Models\Wedding;
use App\Services\GuestImporter;
use Illuminate\Http\Request;

/** Guest list from Excel/CSV: upload -> preview -> import. */
class GuestImportController extends Controller
{
    public function index(Wedding $wedding)
    {
        return view('guests.import', ['wedding' => $wedding, 'preview' => null]);
    }

    public function preview(Request $request, Wedding $wedding)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,tsv,xlsx', 'max:5120']],
            ['file.mimes' => 'Upload a CSV or Excel (.xlsx) file. Save older .xls files as .xlsx first.']);

        $preview = (new GuestImporter($wedding))->preview($request->file('file')->getRealPath());
        if ($preview['rows'] === []) {
            return back()->withErrors(['file' => $preview['errors'][0] ?? 'No rows found.']);
        }
        $request->session()->put('guest_import', ['wedding_id' => $wedding->id, 'rows' => $preview['rows']]);

        return view('guests.import', compact('wedding', 'preview'));
    }

    public function store(Request $request, Wedding $wedding)
    {
        $stash = $request->session()->pull('guest_import');
        if (! is_array($stash) || (int) ($stash['wedding_id'] ?? 0) !== $wedding->id) {
            return redirect()->route('guests.import.index', $wedding)->withErrors(['file' => 'That preview expired. Upload the file again.']);
        }

        $created = (new GuestImporter($wedding))->import($stash['rows']);

        return redirect()->route('guests.index', $wedding)->with('success', "{$created} guest(s) imported. Each has a personal invitation card and entrance QR.");
    }

    public function template(Wedding $wedding)
    {
        $csv = "Guest Name,Invitation Type,Phone,Email,Party,Side\nJohn Mwakyusa,Family,0712345678,,2,Bride\nPeter Joseph,Friend,0712345679,peter@example.com,1,Groom\n";

        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="guest-list-template.csv"']);
    }
}
