<?php

namespace App\Http\Controllers;

use App\Exports\BulkRevertSessionExport;
use App\Models\BulkRevertItem;
use App\Models\BulkRevertSession;
use App\Models\Member;
use App\Models\User;
use App\Services\BulkRevertService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class BulkRevertController extends Controller
{
    public function index(Request $request)
    {
        abort_if(Auth::user()?->role !== 'admin', 403);

        $search    = trim((string) $request->get('q', ''));
        $operation = (string) $request->get('operation', '');
        $userId    = (string) $request->get('user_id', '');
        $status    = (string) $request->get('status', '');
        $from      = (string) $request->get('from', '');
        $to        = (string) $request->get('to', '');
        $flagged   = BulkRevertItem::select('session_id')->where('member_snapshot', 'like', '%"__reverted"%');

        $sessions = BulkRevertSession::with(['user', 'revertedByUser'])
            // كل العمليات التي شملت مستفيداً بالاسم أو رقم الإضبارة
            ->when($search !== '', fn ($q) => $q->whereIn('id', BulkRevertItem::select('session_id')->whereIn('member_id',
                Member::where('full_name', 'like', "%{$search}%")->orWhere('dossier_number', $search)->select('id'))))
            ->when($operation !== '', fn ($q) => $q->where('operation', $operation))
            ->when($userId !== '', fn ($q) => $q->where('user_id', $userId))
            ->when($status === 'reverted', fn ($q) => $q->whereNotNull('reverted_at'))
            ->when($status === 'partial', fn ($q) => $q->whereNull('reverted_at')->whereIn('id', $flagged))
            ->when($status === 'active', fn ($q) => $q->whereNull('reverted_at')->whereNotIn('id', $flagged))
            ->when($from !== '', fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to !== '', fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        // ما يعيده التراجع عن كل عملية، ولماذا لا يمكن (إن تعذّر)، وكم أُعيد منها جزئياً
        $overview = BulkRevertService::overview($sessions->getCollection());
        $partial  = BulkRevertItem::whereIn('session_id', $sessions->getCollection()->modelKeys())
            ->where('member_snapshot', 'like', '%"__reverted"%')
            ->selectRaw('session_id, COUNT(*) as reverted')->groupBy('session_id')->pluck('reverted', 'session_id');

        $operations = BulkRevertSession::distinct()->orderBy('operation')->pluck('operation')
            ->mapWithKeys(fn ($op) => [$op => BulkRevertSession::OPERATION_LABELS[$op] ?? $op]);
        $users = User::whereIn('id', BulkRevertSession::select('user_id'))->orderBy('name')->pluck('name', 'id');

        return view('bulk-revert.index', compact('sessions', 'overview', 'partial', 'operations', 'users', 'search', 'operation', 'userId', 'status', 'from', 'to'));
    }

    /** المستفيدون الذين غيّرتهم العملية: القيم قبلها وبعدها والآن، ومن سيُعاد ومن سيُترك */
    public function show(Request $request, BulkRevertSession $session)
    {
        abort_if(Auth::user()?->role !== 'admin', 403);

        $session->load(['user', 'revertedByUser']);
        $info   = BulkRevertService::overview([$session])[$session->id];
        $all    = BulkRevertService::rows($session);
        $counts = $all->countBy('status');

        $status = (string) $request->get('status', '');
        $search = trim((string) $request->get('q', ''));
        $rows   = $all
            // «لم يُعَد»: كل من تُرك، لأي سبب — تفتح عليه الصفحة بعد التراجع
            ->when($status === 'not_restored', fn ($c) => $c->whereIn('status', BulkRevertService::NOT_RESTORED))
            ->when($status !== '' && $status !== 'not_restored', fn ($c) => $c->where('status', $status))
            ->when($search !== '', fn ($c) => $c->filter(fn ($r) => str_contains($r['name'], $search) || (string) $r['dossier'] === $search))
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        // سبب عدم الإعادة يُحسب للصفحة المعروضة فقط
        $rows = new LengthAwarePaginator(collect(BulkRevertService::explain($session, $rows->forPage($page, 50)->values()->all())), $rows->count(), 50, $page, [
            'path'  => $request->url(),
            'query' => $request->query(),
        ]);

        $legacy = BulkRevertService::isLegacy($session->items()->first());

        return view('bulk-revert.show', compact('session', 'info', 'rows', 'counts', 'status', 'search', 'legacy'));
    }

    /** ما سيحدث عند التراجع — يُعرض في نافذة قبل التنفيذ */
    public function preview(Request $request, BulkRevertSession $session)
    {
        abort_if(Auth::user()?->role !== 'admin', 403);

        return response()->json(BulkRevertService::preview($session, $this->memberIds($request)));
    }

    public function revert(Request $request, BulkRevertSession $session)
    {
        abort_if(Auth::user()?->role !== 'admin', 403);

        $memberIds = $this->memberIds($request);
        if ($memberIds === []) {
            return $request->ajax()
                ? response()->json(['success' => false, 'message' => 'لم تحدد أي مستفيد.'], 422)
                : back()->with('error', 'لم تحدد أي مستفيد.');
        }
        try {
            $result = BulkRevertService::revert($session, $memberIds);
        } catch (\DomainException $e) {
            return $request->ajax()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        $msg = ($memberIds === null ? "تم التراجع عن العملية #{$session->id}" : "تم التراجع جزئياً عن العملية #{$session->id}")
            . ": أُعيدت بيانات {$result['restored']} مستفيد.";
        $why = array_filter([
            $result['held'] ? "{$result['held']} غيّرتهم عمليات أحدث (يمكن إعادتهم بعد التراجع عنها)" : null,
            $result['changed'] ? "{$result['changed']} تغيّرت بياناتهم بعد العملية" : null,
            $result['missing'] ? "{$result['missing']} حُذفوا" : null,
        ]);
        if ($why) {
            $msg .= ' ولم يُعَد ' . $result['skipped'] . ': ' . implode('، و', $why) . ' — القائمة أدناه مع سبب كل مستفيد.';
        }
        session()->flash('success', $msg);

        // من لم يُعَد يُعرض بعد التراجع مع السبب؛ وإلا تُحدَّث الصفحة (قد يصبح التراجع عن عمليات أقدم ممكناً)
        $report = $result['skipped'] ? route('bulk-revert.show', [$session, 'status' => 'not_restored']) : null;

        return $request->ajax()
            ? response()->json(['success' => true, 'message' => $msg, 'report_url' => $report] + $result)
            : ($report ? redirect($report) : back());
    }

    public function export(BulkRevertSession $session)
    {
        abort_if(Auth::user()?->role !== 'admin', 403);

        return Excel::download(new BulkRevertSessionExport($session, BulkRevertService::rows($session)), "bulk-operation-{$session->id}.xlsx");
    }

    /** للتراجع الجزئي: المستفيدون المحددون، أو null للعملية كلها */
    private function memberIds(Request $request): ?array
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('member_ids', []))));

        return $request->has('member_ids') ? $ids : null;
    }
}
