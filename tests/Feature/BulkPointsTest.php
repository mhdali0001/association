<?php

use App\Models\BulkRevertSession;
use App\Models\Member;
use App\Models\MemberScore;
use App\Models\PendingChange;
use App\Models\User;
use App\Services\BulkScoreAdjuster;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// «إضافة وانقاص النقاط» و«تعيين» من تعديلات النقاط، مباشرة من المسؤول أو بالموافقة على طلب موظف.
// Some older migrations use MySQL-only SQL, so the in-memory SQLite test DB gets just the columns these checks touch.
beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password');
        $table->string('role')->default('user');
        $table->rememberToken();
        $table->timestamps();
    });
    Schema::create('members', function (Blueprint $table) {
        $table->id();
        $table->string('full_name');
        $table->string('dossier_number')->nullable();
        $table->string('phone')->nullable();
        $table->integer('score')->nullable();
        $table->decimal('estimated_amount', 12, 2)->nullable();
        $table->timestamps();
    });
    Schema::create('member_scores', function (Blueprint $table) {
        $table->id();
        $table->foreignId('member_id');
        foreach (['work_score', 'housing_score', 'dependents_score', 'dependent_status_score', 'illness_score', 'special_cases_score', 'total_score', 'score_deduction', 'score_addition'] as $column) {
            $table->integer($column)->default(0);
        }
        $table->string('score_deduction_reason')->nullable();
        $table->string('score_addition_reason')->nullable();
        $table->timestamps();
    });
    Schema::create('bulk_revert_sessions', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id');
        $table->string('operation', 100);
        $table->string('description', 500);
        $table->unsignedInteger('affected_count')->default(0);
        $table->timestamp('reverted_at')->nullable();
        $table->foreignId('reverted_by')->nullable();
        $table->timestamps();
    });
    Schema::create('bulk_revert_items', function (Blueprint $table) {
        $table->id();
        $table->foreignId('session_id');
        $table->unsignedBigInteger('member_id');
        $table->json('member_snapshot')->nullable();
        $table->json('scores_snapshot')->nullable();
        $table->timestamp('created_at')->useCurrent();
    });
    Schema::create('pending_changes', function (Blueprint $table) {
        $table->id();
        $table->string('model_type');
        $table->unsignedBigInteger('model_id')->nullable();
        $table->string('action');
        $table->json('payload')->nullable();
        $table->json('original')->nullable();
        $table->foreignId('requested_by');
        $table->string('status')->default('pending');
        $table->foreignId('reviewed_by')->nullable();
        $table->timestamp('reviewed_at')->nullable();
        $table->text('reviewer_notes')->nullable();
        $table->timestamps();
    });
    Schema::create('pending_change_members', function (Blueprint $table) {
        $table->id();
        $table->foreignId('pending_change_id');
        $table->unsignedBigInteger('member_id')->nullable();
        $table->string('full_name');
        $table->string('dossier_number')->nullable();
        $table->json('before')->nullable();
        $table->json('after')->nullable();
        $table->timestamps();
    });
    Schema::create('activity_logs', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->nullable();
        $table->string('action');
        $table->string('subject_type')->nullable();
        $table->unsignedBigInteger('subject_id')->nullable();
        $table->string('subject_label')->nullable();
        $table->text('description');
        $table->json('properties')->nullable();
        $table->string('ip_address', 45)->nullable();
        $table->string('user_agent')->nullable();
        $table->timestamps();
    });

    $this->admin    = User::factory()->create(['role' => 'admin']);
    $this->employee = User::factory()->create(['role' => 'user']);
    $this->actingAs($this->admin);
});

/** عضو نقاطه الخام $raw، مع إضافة/انقاص سابقين، ومبلغ مقدر (افتراضياً = النقاط × 500). */
function pointsMember(int $raw, int $deduction = 0, int $addition = 0, ?float $estimated = null, ?string $deductionReason = null, ?string $dossier = null): Member
{
    $total  = max(0, $raw + $addition - $deduction);
    $member = Member::create([
        'full_name'        => 'عضو',
        'dossier_number'   => $dossier,
        'score'            => $total,
        'estimated_amount' => $estimated ?? $total * 500,
    ]);
    MemberScore::create([
        'member_id'              => $member->id,
        'work_score'             => $raw,
        'score_deduction'        => $deduction,
        'score_deduction_reason' => $deductionReason,
        'score_addition'         => $addition,
        'total_score'            => $total,
    ]);

    return $member;
}

function applyPoints(string $mode, int $points, array $ids, ?string $reason = null, array $extra = [])
{
    $field = $mode === 'add' ? 'score_addition' : 'score_deduction';

    return test()->post(route('members.bulk-amount.apply'), array_merge([
        'ba_mode'         => $mode,
        'score_deduction' => 0,
        'score_addition'  => 0,
        $field            => $points,
        "{$field}_reason" => $reason,
        'apply_to'        => 'selected',
        'member_ids'      => $ids,
    ], $extra));
}

function pointsState(Member $member): array
{
    $member->refresh()->load('scores');

    return [
        'score'     => (int) $member->score,
        'estimated' => (float) $member->estimated_amount,
        'deduction' => (int) $member->scores->score_deduction,
        'addition'  => (int) $member->scores->score_addition,
        'total'     => (int) $member->scores->total_score,
        'reason'    => $member->scores->score_deduction_reason,
    ];
}

it('deducts on top of the existing deduction, moves the amount by the points only, and keeps the old reason', function () {
    $a = pointsMember(10, deduction: 2, deductionReason: 'غياب');   // 8 نقاط، 4000
    $b = pointsMember(6, estimated: 2500);                           // مبلغ معدّل يدوياً (النقاط تعطي 3000)

    applyPoints('deduct', 1, [$a->id, $b->id], 'تأخر')->assertSessionHas('success');

    expect(pointsState($a))->toMatchArray(['score' => 7, 'total' => 7, 'deduction' => 3, 'estimated' => 3500.0, 'reason' => 'غياب؛ تأخر'])
        ->and(pointsState($b))->toMatchArray(['score' => 5, 'deduction' => 1, 'estimated' => 2000.0, 'reason' => 'تأخر'])
        ->and(BulkRevertSession::sole())->operation->toBe('score_deduction')->affected_count->toBe(2);

    applyPoints('deduct', 1, [$a->id]); // بلا سبب: لا يمسح السبب القديم
    expect(pointsState($a))->toMatchArray(['deduction' => 4, 'estimated' => 3000.0, 'reason' => 'غياب؛ تأخر']);
});

it('adds points on top of the existing addition and raises the amount by 500 a point', function () {
    $m = pointsMember(4, addition: 1, estimated: 2000);

    applyPoints('add', 2, [$m->id], 'مرض')->assertSessionHas('success');

    expect(pointsState($m))->toMatchArray(['score' => 7, 'addition' => 3, 'estimated' => 3000.0])
        ->and($m->scores->fresh()->score_addition_reason)->toBe('مرض');
});

it('an approved employee request gives the same result as the admin doing it', function () {
    $m = pointsMember(10, deduction: 2);

    $this->actingAs($this->employee);
    applyPoints('deduct', 1, [$m->id])->assertSessionHas('success');
    $request = PendingChange::sole();
    expect($request->payload['mode'])->toBe('add')
        ->and(pointsState($m)['deduction'])->toBe(2); // لم يتغير شيء قبل الموافقة

    $preview = DB::table('pending_change_members')->sole();
    expect(json_decode($preview->after, true))->toBe(['score' => 7, 'score_deduction' => 3]);

    $this->actingAs($this->admin)->post(route('pending-changes.approve', $request))->assertRedirect();

    expect(pointsState($m))->toMatchArray(['score' => 7, 'deduction' => 3, 'estimated' => 3500.0]);
});

it('«تعيين» on the adjustments page sets the value, for the admin and for an approved request', function () {
    $m = pointsMember(10, deduction: 2, deductionReason: 'غياب'); // 8 نقاط، 4000

    $this->post(route('members.bulk-set-score'), ['member_ids' => [$m->id], 'mode' => 'deduction', 'amount' => 5])
        ->assertSessionHas('success');
    expect(pointsState($m))->toMatchArray(['deduction' => 5, 'score' => 5, 'estimated' => 2500.0]);

    $this->actingAs($this->employee)
        ->post(route('members.bulk-set-score'), ['member_ids' => [$m->id], 'mode' => 'deduction', 'amount' => 0]);
    $request = PendingChange::sole();
    expect($request->payload['mode'])->toBe('set');

    $this->actingAs($this->admin)->post(route('pending-changes.approve', $request));
    expect(pointsState($m))->toMatchArray(['deduction' => 0, 'score' => 10, 'estimated' => 5000.0, 'reason' => null]);
});

it('old requests without a mode: «تعيين» requests set the value, the others add to it', function () {
    $set = pointsMember(10, deduction: 4);
    $add = pointsMember(10, deduction: 4);

    foreach ([[$set, 'تعيين انقاص 1 نقطة لـ 1 عضو'], [$add, 'انقاص 1 نقطة من 1 عضو']] as [$member, $label]) {
        PendingChange::create([
            'model_type' => 'member', 'action' => 'bulk_score_deduction', 'requested_by' => $this->employee->id,
            'payload'    => ['score_deduction' => 1, 'member_ids' => [$member->id], 'count' => 1, 'label' => $label],
        ])->apply();
    }

    expect(pointsState($set)['deduction'])->toBe(1)
        ->and(pointsState($add)['deduction'])->toBe(5);
});

it('refuses zero points, a missing mode and a too-long reason, and says why', function () {
    $m = pointsMember(10);

    applyPoints('deduct', 0, [$m->id])->assertSessionHas('error', 'عدد النقاط يجب أن يكون 1 على الأقل.');
    applyPoints('deduct', 1, [$m->id], str_repeat('س', 256))->assertSessionHas('error');
    $this->post(route('members.bulk-amount.apply'), ['score_deduction' => 1, 'apply_to' => 'selected', 'member_ids' => [$m->id]])
        ->assertSessionHas('error');

    expect(pointsState($m)['deduction'])->toBe(0)
        ->and(BulkRevertSession::count())->toBe(0);
});

it('stops at zero points and says how many could not lose the full amount', function () {
    $m = pointsMember(3, estimated: 1200);

    applyPoints('deduct', 5, [$m->id])
        ->assertSessionHas('success', fn ($msg) => str_contains($msg, '1 عضو وصلت نقاطهم إلى الصفر'));

    expect(pointsState($m))->toMatchArray(['score' => 0, 'deduction' => 5, 'estimated' => 0.0]);
});

it('does not run twice while another points operation is still running', function () {
    $m    = pointsMember(10);
    $lock = Cache::lock('bulk-points-apply', 300);
    $lock->get();

    applyPoints('deduct', 1, [$m->id])->assertSessionHas('error', fn ($msg) => str_contains($msg, 'عملية نقاط جارية'));
    expect(pointsState($m)['deduction'])->toBe(0);

    $lock->release();
    applyPoints('deduct', 1, [$m->id])->assertSessionHas('success');
    expect(pointsState($m)['deduction'])->toBe(1);
});

it('applies to everyone matching the filter, and the undo restores them', function () {
    $in  = [pointsMember(10, dossier: '1'), pointsMember(8, dossier: '2')];
    $out = pointsMember(10, dossier: '3');

    $this->post(route('members.bulk-amount.apply') . '?dossier_from=1&dossier_to=2', [
        'ba_mode' => 'deduct', 'score_deduction' => 2, 'apply_to' => 'filtered', 'member_ids' => [$out->id],
    ])->assertSessionHas('success');

    expect(pointsState($in[0])['score'])->toBe(8)
        ->and(pointsState($in[1])['score'])->toBe(6)
        ->and(pointsState($out)['score'])->toBe(10);

    $this->postJson(route('bulk-revert.revert', BulkRevertSession::sole()), [], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk();
    expect(pointsState($in[0]))->toMatchArray(['score' => 10, 'deduction' => 0, 'estimated' => 5000.0]);
});

it('updates hundreds of members with a handful of queries', function () {
    $ids = collect(range(1, 300))->map(fn ($i) => pointsMember(10 + $i % 5)->id)->all();

    DB::enableQueryLog();
    $result = BulkScoreAdjuster::apply($ids, 'deduction', 1, 'تجربة');
    $queries = count(DB::getQueryLog());

    expect($result)->toBe(['updated' => 300, 'clamped' => 0])
        ->and($queries)->toBeLessThan(15)
        ->and(MemberScore::where('score_deduction', 1)->count())->toBe(300);
});

it('joins reasons without repeating one, and drops the oldest when the column is full', function () {
    expect(BulkScoreAdjuster::mergeReason(null, 'أ'))->toBe('أ')
        ->and(BulkScoreAdjuster::mergeReason('أ', ''))->toBe('أ')
        ->and(BulkScoreAdjuster::mergeReason('أ', 'أ'))->toBe('أ')
        ->and(BulkScoreAdjuster::mergeReason('أ', 'ب'))->toBe('أ؛ ب');

    $long = BulkScoreAdjuster::mergeReason(str_repeat('ق', 200), str_repeat('ج', 100));
    expect($long)->toBe(str_repeat('ج', 100));
});
