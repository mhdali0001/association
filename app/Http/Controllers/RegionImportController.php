<?php

namespace App\Http\Controllers;

use App\Imports\RegionImport;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class RegionImportController extends Controller
{
    /** يغيّر مناطق المستفيدين مباشرة وينشئ مناطق جديدة — للمسؤول فقط (غيره يمرّ بطلبات الموافقة) */
    private function adminOnly(): void
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'استيراد المناطق مخصص للمسؤولين فقط.');
    }

    public function show()
    {
        $this->adminOnly();

        return view('members.import-region');
    }

    public function store(Request $request)
    {
        $this->adminOnly();

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], [
            'file.required' => 'يرجى اختيار ملف.',
            'file.mimes'    => 'يجب أن يكون الملف من نوع xlsx أو xls أو csv.',
            'file.max'      => 'حجم الملف لا يتجاوز 10 ميغابايت.',
        ]);

        $import = new RegionImport();
        Excel::import($import, $request->file('file'));

        ActivityLogger::log(
            'updated',
            'استيراد بيانات المناطق من Excel — '
                . count($import->updated) . ' عضو محدّث، '
                . count($import->created) . ' منطقة جديدة'
        );

        return redirect()->route('members.import-region.show')
            ->with('import_updated', $import->updated)
            ->with('import_skipped', $import->skipped)
            ->with('import_errors',  $import->errors)
            ->with('import_created', $import->created);
    }
}
