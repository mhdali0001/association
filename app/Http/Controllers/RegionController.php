<?php

namespace App\Http\Controllers;

use App\Models\PendingChange;
use App\Models\Region;
use App\Models\Sector;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RegionController extends Controller
{
    private function isAdmin(): bool
    {
        return Auth::user()?->role === 'admin';
    }

    /** لا تُضاف منطقة باسم موجود بإملاء آخر («جديدة الخاص» و«جديده خاص») — تتكرر المنطقة ويتوزع مستفيدوها */
    private function similarNameRule(?Region $except = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($except) {
            if (! is_string($value) || ($except && trim($value) === $except->name)) {
                return; // تعديل منطقة دون تغيير اسمها
            }
            if (! ($similar = Region::findSimilar($value, $except?->id))) {
                return;
            }
            if ($similar->name !== trim($value)) { // الاسم نفسه تماماً ترفضه قاعدة unique برسالتها
                $fail("توجد منطقة بالاسم نفسه تقريباً: «{$similar->name}»" . ($similar->is_active ? '' : ' (معطّلة)') . ' — استخدمها بدل إضافة منطقة مكررة.');
            }
        };
    }

    public function index()
    {
        $regions = Region::withCount('members')->with('sector:id,name')->orderBy('name')->get();
        // كل القطاعات (والمعطّلة أيضاً): لو غاب قطاع المنطقة من القائمة لأُزيل عند الحفظ
        $sectors = $this->isAdmin() ? Sector::orderBy('name')->get(['id', 'name', 'is_active']) : collect();

        return view('regions.index', compact('regions', 'sectors'));
    }

    public function quickStore(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:regions,name', $this->similarNameRule()],
        ]);

        if (!$this->isAdmin()) {
            PendingChange::create([
                'model_type'   => 'region',
                'model_id'     => null,
                'action'       => 'create',
                'payload'      => ['name' => $data['name'], 'is_active' => true],
                'original'     => null,
                'requested_by' => Auth::id(),
                'status'       => 'pending',
            ]);
            return response()->json([
                'pending' => true,
                'message' => 'تم إرسال طلب إضافة المنطقة "' . $data['name'] . '" — بانتظار موافقة المسؤول.',
            ]);
        }

        $region = Region::create(['name' => $data['name'], 'is_active' => true]);
        ActivityLogger::log('created', "إضافة منطقة: {$data['name']}");

        return response()->json(['id' => $region->id, 'name' => $region->name]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:regions,name', $this->similarNameRule()],
        ]);

        if (!$this->isAdmin()) {
            PendingChange::create([
                'model_type'   => 'region',
                'model_id'     => null,
                'action'       => 'create',
                'payload'      => ['name' => $data['name'], 'is_active' => true],
                'original'     => null,
                'requested_by' => Auth::id(),
                'status'       => 'pending',
            ]);
            return redirect()->route('regions.index')->with('success', 'تم إرسال الطلب وهو بانتظار موافقة المسؤول.');
        }

        Region::create(['name' => $data['name'], 'is_active' => true]);
        ActivityLogger::log('created', "إضافة منطقة: {$data['name']}");

        return redirect()->route('regions.index')->with('success', 'تمت إضافة المنطقة بنجاح.');
    }

    public function update(Request $request, Region $region)
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:100', 'unique:regions,name,' . $region->id, $this->similarNameRule($region)],
            'sector_id' => 'nullable|exists:sectors,id',
        ]);

        if (!$this->isAdmin()) {
            PendingChange::create([
                'model_type'   => 'region',
                'model_id'     => $region->id,
                'action'       => 'update',
                'payload'      => ['name' => $data['name'], 'is_active' => $request->boolean('is_active')],
                'original'     => ['name' => $region->name, 'is_active' => $region->is_active],
                'requested_by' => Auth::id(),
                'status'       => 'pending',
            ]);
            return redirect()->route('regions.index')->with('success', 'تم إرسال الطلب وهو بانتظار موافقة المسؤول.');
        }

        $region->update([
            'name'      => $data['name'],
            'is_active' => $request->boolean('is_active'),
        ]);
        ActivityLogger::log('updated', "تعديل منطقة: {$region->name}");

        $message = 'تم تحديث المنطقة بنجاح.';
        // قطاع المنطقة (للمسؤول): مستفيدوها ينتقلون معها
        $newSector = $request->has('sector_id') ? ((int) $request->input('sector_id') ?: null) : ($region->sector_id ?: null);
        if ($newSector !== ($region->sector_id ? (int) $region->sector_id : null)) {
            $members = Region::assignToSector([$region->id], $newSector);
            $sectorName = $newSector ? Sector::whereKey($newSector)->value('name') : 'بدون قطاع';
            ActivityLogger::log('updated', "نقل المنطقة {$region->name} إلى: {$sectorName} — تغيّر قطاع {$members} مستفيد");
            $message = "تم تحديث المنطقة ونقلها إلى «{$sectorName}» مع {$members} مستفيد.";
        }

        return redirect()->route('regions.index')->with('success', $message);
    }

    public function destroy(Region $region)
    {
        if (!$this->isAdmin()) {
            PendingChange::create([
                'model_type'   => 'region',
                'model_id'     => $region->id,
                'action'       => 'delete',
                'payload'      => [],
                'original'     => ['name' => $region->name],
                'requested_by' => Auth::id(),
                'status'       => 'pending',
            ]);
            return redirect()->route('regions.index')->with('success', 'تم إرسال طلب الحذف وهو بانتظار موافقة المسؤول.');
        }

        $name    = $region->name;
        $members = $region->members()->count();
        $region->delete(); // مستفيدوها يبقون بلا منطقة (nullOnDelete)
        ActivityLogger::log('deleted', "حذف منطقة: {$name}" . ($members ? " — أصبح {$members} مستفيد بلا منطقة" : ''));

        return redirect()->route('regions.index')->with('success', 'تم حذف المنطقة.');
    }
}
