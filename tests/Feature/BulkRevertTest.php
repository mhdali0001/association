<?php

use App\Models\BulkRevertItem;
use App\Models\BulkRevertSession;
use App\Models\FieldVisit;
use App\Models\Member;
use App\Models\MemberScore;
use App\Models\PaymentInfo;
use App\Models\User;
use App\Services\BulkRevertService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        $table->unsignedBigInteger('region_id')->nullable();
        $table->unsignedBigInteger('sector_id')->nullable();
        $table->unsignedBigInteger('final_status_id')->nullable();
        $table->integer('score')->nullable();
        $table->decimal('estimated_amount', 12, 2)->nullable();
        $table->text('notes')->nullable();
        $table->timestamps();
    });
    Schema::create('regions', function (Blueprint $table) { // the member's sector follows its region
        $table->id();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->unsignedBigInteger('sector_id')->nullable();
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
    Schema::create('field_visits', function (Blueprint $table) {
        $table->id();
        $table->foreignId('member_id');
        $table->string('client_id', 36)->nullable();
        $table->foreignId('created_by')->nullable();
        $table->unsignedBigInteger('field_visit_status_id')->nullable();
        $table->date('visit_date')->nullable();
        $table->string('visitor')->nullable();
        $table->decimal('estimated_amount', 12, 2)->nullable();
        $table->text('notes')->nullable();
        $table->timestamps();
    });
    Schema::create('payment_info', function (Blueprint $table) {
        $table->id();
        $table->foreignId('member_id');
        $table->string('data_entry_name')->nullable();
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
    Schema::create('pending_changes', function (Blueprint $table) { // badge in the layout
        $table->id();
        $table->string('status')->default('pending');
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

    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

function bulkEdit(array $ids, array $fields)
{
    return test()->patch(route('members.bulk-update'), [
        'ids'          => $ids,
        'apply_fields' => array_keys($fields),
        'fields'       => $fields,
    ]);
}

function undo(BulkRevertSession $session)
{
    return test()->postJson(route('bulk-revert.revert', $session), [], ['X-Requested-With' => 'XMLHttpRequest']);
}

it('undoes a field visit status change: restores the old status and removes the visits it created', function () {
    $visited = Member::create(['full_name' => 'سمر']);
    $noVisit = Member::create(['full_name' => 'ايمان']);
    $visit   = FieldVisit::create(['member_id' => $visited->id, 'field_visit_status_id' => 1, 'visit_date' => '2026-11-01', 'visitor' => 'هناء']);

    bulkEdit([$visited->id, $noVisit->id], ['field_visit_status_id' => 10])->assertRedirect();
    expect($visit->fresh()->field_visit_status_id)->toBe(10)
        ->and(FieldVisit::where('member_id', $noVisit->id)->value('field_visit_status_id'))->toBe(10);

    $session = BulkRevertSession::sole();
    expect($session->description)->toContain('حالة الجولة الميدانية');

    undo($session)->assertOk()->assertJson(['success' => true, 'restored' => 2, 'skipped' => 0]);

    expect($visit->fresh()->field_visit_status_id)->toBe(1)
        ->and($visit->fresh()->visitor)->toBe('هناء')
        ->and(FieldVisit::where('member_id', $noVisit->id)->exists())->toBeFalse()
        ->and($session->fresh()->isReverted())->toBeTrue();
});

it('does not create empty visits when the status is cleared', function () {
    $noVisit = Member::create(['full_name' => 'ايمان']);

    bulkEdit([$noVisit->id], ['field_visit_status_id' => ''])->assertRedirect();

    expect(FieldVisit::count())->toBe(0);
});

it('restores only the changed field and keeps edits made after the operation', function () {
    $a = Member::create(['full_name' => 'أ', 'region_id' => 1, 'notes' => 'قديم']);
    $b = Member::create(['full_name' => 'ب', 'region_id' => 2]);

    bulkEdit([$a->id, $b->id], ['region_id' => 9]);
    $session = BulkRevertSession::sole();

    $a->update(['region_id' => 5, 'notes' => 'ملاحظة أحدث']); // edited by hand afterwards
    $b->update(['notes' => 'ملاحظة أحدث']);                    // a different field

    undo($session)->assertOk()->assertJson(['restored' => 1, 'skipped' => 1]);

    expect($a->fresh()->region_id)->toBe(5)
        ->and($b->fresh()->region_id)->toBe(2)
        ->and($b->fresh()->notes)->toBe('ملاحظة أحدث');
});

it('undoes the payment entry name and visitor too', function () {
    $m = Member::create(['full_name' => 'أ']);
    PaymentInfo::create(['member_id' => $m->id, 'data_entry_name' => 'رنا']);
    $visit = FieldVisit::create(['member_id' => $m->id, 'visitor' => 'هناء']);

    bulkEdit([$m->id], ['payment_data_entry_name' => 'سارة', 'fv_visitor' => 'علي']);
    expect(PaymentInfo::sole()->data_entry_name)->toBe('سارة')->and($visit->fresh()->visitor)->toBe('علي');

    undo(BulkRevertSession::sole())->assertOk();

    expect(PaymentInfo::sole()->data_entry_name)->toBe('رنا')->and($visit->fresh()->visitor)->toBe('هناء');
});

it('keeps a created visit that was filled in after the operation', function () {
    $m = Member::create(['full_name' => 'أ']);
    bulkEdit([$m->id], ['field_visit_status_id' => 10]);

    $this->travel(1)->minutes();
    FieldVisit::sole()->update(['visit_date' => '2026-11-28', 'visitor' => 'هناء']);

    undo(BulkRevertSession::sole())->assertOk()->assertJson(['restored' => 0, 'skipped' => 1]);
    expect(FieldVisit::count())->toBe(1);
});

it('asks to undo the newer operation first when both changed the same field for the same people', function () {
    $m = Member::create(['full_name' => 'أ', 'region_id' => 1]);
    bulkEdit([$m->id], ['region_id' => 2]);
    bulkEdit([$m->id], ['region_id' => 3]);
    [$older, $newer] = BulkRevertSession::orderBy('id')->get()->all();

    undo($older)->assertStatus(422)->assertJson(['success' => false])
        ->assertJsonPath('message', fn ($msg) => str_contains($msg, "#{$newer->id}"));
    expect($m->fresh()->region_id)->toBe(3);

    undo($newer)->assertOk();
    undo($older)->assertOk();
    expect($m->fresh()->region_id)->toBe(1);
});

it('does not block an older operation on a different field', function () {
    $m = Member::create(['full_name' => 'أ', 'region_id' => 1, 'final_status_id' => 4]);
    bulkEdit([$m->id], ['region_id' => 2]);
    bulkEdit([$m->id], ['final_status_id' => 5]);

    undo(BulkRevertSession::orderBy('id')->first())->assertOk();

    expect($m->fresh()->region_id)->toBe(1)->and($m->fresh()->final_status_id)->toBe(5);
});

it('refuses old field visit operations that never saved the previous statuses', function () {
    $m = Member::create(['full_name' => 'أ']);
    $session = legacySession('تعديل جماعي على 1 مستفيد: field_visit_status_id', [$m->id => ['full_name' => 'أ']]);

    undo($session)->assertStatus(422)->assertJsonPath('message', fn ($msg) => str_contains($msg, 'للجولات الميدانية'));
    expect($session->fresh()->isReverted())->toBeFalse();
});

it('restores only the listed field from an old full snapshot', function () {
    $m = Member::create(['full_name' => 'أ', 'final_status_id' => 7, 'notes' => 'أحدث', 'score' => 30]);
    $session = legacySession('تعديل جماعي على 1 مستفيد: final_status_id', [$m->id => ['full_name' => 'أ', 'final_status_id' => 3, 'notes' => 'قديم', 'score' => 10]]);

    undo($session)->assertOk();

    expect($m->fresh()->final_status_id)->toBe(3)
        ->and($m->fresh()->notes)->toBe('أحدث')
        ->and($m->fresh()->score)->toBe(30);
});

it('undoes a points operation, removing a scores record it created', function () {
    $withScores = Member::create(['full_name' => 'أ', 'score' => 10, 'estimated_amount' => 5000]);
    MemberScore::create(['member_id' => $withScores->id, 'work_score' => 10, 'total_score' => 10]);
    $without = Member::create(['full_name' => 'ب']);

    BulkRevertService::run([$withScores->id, $without->id], 'score_addition', 'إضافة جماعية للنقاط', function () use ($withScores, $without) {
        MemberScore::where('member_id', $withScores->id)->update(['score_addition' => 2, 'total_score' => 12]);
        MemberScore::create(['member_id' => $without->id, 'score_addition' => 2, 'total_score' => 2]);
        Member::whereKey($withScores->id)->update(['score' => 12, 'estimated_amount' => 6000]);
        Member::whereKey($without->id)->update(['score' => 2, 'estimated_amount' => 1000]);
    });

    undo(BulkRevertSession::sole())->assertOk()->assertJson(['restored' => 2]);

    expect($withScores->fresh()->score)->toBe(10)
        ->and((float) $withScores->fresh()->estimated_amount)->toBe(5000.0)
        ->and(MemberScore::where('member_id', $withScores->id)->value('score_addition'))->toBe(0)
        ->and(MemberScore::where('member_id', $without->id)->exists())->toBeFalse()
        ->and($without->fresh()->score)->toBeNull();
});

it('shows what each undo restores and why it is unavailable', function () {
    $m = Member::create(['full_name' => 'أ']);
    legacySession('تعديل جماعي على 1 مستفيد: field_visit_status_id', [$m->id => ['full_name' => 'أ']]);
    bulkEdit([$m->id], ['region_id' => 2]);

    $this->get(route('bulk-revert.index'))->assertOk()
        ->assertSee('تعديل جماعي على 1 مستفيد: حالة الجولة الميدانية')
        ->assertSee('يعيد التراجع: المنطقة')
        ->assertSee('التراجع غير متاح')
        ->assertDontSee('field_visit_status_id');
});

/** An operation recorded the old way: full member snapshot, no saved related records or "after" values */
function legacySession(string $description, array $snapshots): BulkRevertSession
{
    $session = BulkRevertSession::create(['user_id' => auth()->id(), 'operation' => 'bulk_update', 'description' => $description, 'affected_count' => count($snapshots)]);
    foreach ($snapshots as $memberId => $snapshot) {
        BulkRevertItem::insert(['session_id' => $session->id, 'member_id' => $memberId, 'member_snapshot' => json_encode($snapshot), 'created_at' => now()]);
    }

    return $session;
}

it('writes the new value in the operation description', function () {
    Schema::create('final_statuses', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    $kamel = \App\Models\FinalStatus::create(['name' => 'كامل1']);
    $m = Member::create(['full_name' => 'أ']);

    bulkEdit([$m->id], ['final_status_id' => $kamel->id, 'region_id' => '']);

    expect(BulkRevertSession::sole()->description)->toBe('تعديل جماعي على 1 مستفيد: الحالة النهائية ← كامل1، المنطقة ← بدون');
});

it('previews an undo without changing anything', function () {
    $a = Member::create(['full_name' => 'سمر', 'region_id' => 1]);
    $b = Member::create(['full_name' => 'ايمان', 'region_id' => 2]);
    bulkEdit([$a->id, $b->id], ['region_id' => 9]);
    $b->update(['region_id' => 5]); // changed after the operation
    $session = BulkRevertSession::sole();

    $this->getJson(route('bulk-revert.preview', $session))->assertOk()
        ->assertJson(['blocker' => null, 'restore' => 1, 'skip' => 1])
        ->assertJsonPath('samples.0.name', 'سمر')
        ->assertJsonPath('samples.0.changes.0.label', 'المنطقة')
        ->assertJsonPath('samples.0.changes.0.now', '#9')
        ->assertJsonPath('samples.0.changes.0.before', '#1')
        ->assertJsonPath('skipped.0.name', 'ايمان')
        ->assertJsonPath('skipped.0.status', 'changed');

    expect($a->fresh()->region_id)->toBe(9)->and($session->fresh()->isReverted())->toBeFalse();
});

it('undoes the operation for selected people only, then for the rest', function () {
    $a = Member::create(['full_name' => 'أ', 'region_id' => 1]);
    $b = Member::create(['full_name' => 'ب', 'region_id' => 2]);
    bulkEdit([$a->id, $b->id], ['region_id' => 9]);
    $session = BulkRevertSession::sole();

    $this->postJson(route('bulk-revert.revert', $session), ['member_ids' => [$a->id]], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJson(['restored' => 1, 'skipped' => 0]);

    expect($a->fresh()->region_id)->toBe(1)->and($b->fresh()->region_id)->toBe(9)
        ->and($session->fresh()->isReverted())->toBeFalse();
    $this->get(route('bulk-revert.index'))->assertSee('تراجع جزئي')->assertSee('أُعيد 1 من 2');
    $this->get(route('bulk-revert.index', ['status' => 'partial']))->assertSee('تراجع جزئي');

    undo($session)->assertOk()->assertJson(['restored' => 1]); // the rest; A is not touched again

    expect($a->fresh()->region_id)->toBe(1)->and($b->fresh()->region_id)->toBe(2)->and($session->fresh()->isReverted())->toBeTrue();
});

it('undoes the people a newer operation did not change, keeps the others with the reason, and finishes later', function () {
    $a = Member::create(['full_name' => 'سمر', 'region_id' => 1]);
    $b = Member::create(['full_name' => 'ايمان', 'region_id' => 1]);
    bulkEdit([$a->id, $b->id], ['region_id' => 2]);
    bulkEdit([$b->id], ['region_id' => 3]);
    [$older, $newer] = BulkRevertSession::orderBy('id')->get()->all();

    $this->get(route('bulk-revert.index'))->assertSee('تراجع عن المتاحين (1)')->assertSee("غيّرتهم عمليات أحدث (#{$newer->id})", false);
    $this->getJson(route('bulk-revert.preview', $older))->assertOk()
        ->assertJson(['blocker' => null, 'restore' => 1, 'skip' => 1, 'held' => 1])
        ->assertJsonPath('skipped.0.name', 'ايمان')
        ->assertJsonPath('skipped.0.reason', fn ($r) => str_contains($r, "غيّرته العملية الأحدث #{$newer->id}"));

    undo($older)->assertOk()
        ->assertJson(['restored' => 1, 'held' => 1, 'skipped' => 1])
        ->assertJsonPath('report_url', route('bulk-revert.show', [$older, 'status' => 'not_restored']));
    expect($a->fresh()->region_id)->toBe(1)->and($b->fresh()->region_id)->toBe(3)
        ->and($older->fresh()->isReverted())->toBeFalse(); // stays open for ايمان

    // the report: who was not undone, and why
    $this->get(route('bulk-revert.show', [$older, 'status' => 'not_restored']))->assertOk()
        ->assertSee('ايمان')->assertDontSee('سمر')
        ->assertSee("غيّرته العملية الأحدث #{$newer->id}", false);

    undo($newer)->assertOk();
    undo($older)->assertOk()->assertJson(['restored' => 1, 'held' => 0]);
    expect($b->fresh()->region_id)->toBe(1)->and($older->fresh()->isReverted())->toBeTrue();
});

it('names what changed a person after the operation', function () {
    $m = Member::create(['full_name' => 'لميس', 'region_id' => 1]);
    bulkEdit([$m->id], ['region_id' => 2]);
    $session = BulkRevertSession::sole();
    $this->travel(1)->minutes();
    $m->update(['region_id' => 5]);
    \App\Services\ActivityLogger::log('updated', 'تعديل بيانات المستفيد: لميس', $m);

    $this->getJson(route('bulk-revert.preview', $session))->assertOk()
        ->assertJson(['restore' => 0, 'changed' => 1])
        ->assertJsonPath('skipped.0.reason', fn ($r) => str_contains($r, 'عُدّل بعد العملية: تعديل بيانات المستفيد'));
});

it('shows the people of an operation with their values, filters them, and exports them', function () {
    $a = Member::create(['full_name' => 'سمر عدنان', 'region_id' => 1]);
    $b = Member::create(['full_name' => 'ايمان', 'region_id' => 2]);
    bulkEdit([$a->id, $b->id], ['region_id' => 9]);
    $b->update(['region_id' => 5]);
    $session = BulkRevertSession::sole();

    $this->get(route('bulk-revert.show', $session))->assertOk()
        ->assertSee('سمر عدنان')->assertSee('ايمان')
        ->assertSee('سيُعاد 1')->assertSee('تغيّرت بياناته بعد العملية 1')
        ->assertSee('#1')->assertSee('#9')->assertSee('#5')
        ->assertSee('تراجع عن المحددين');

    $this->get(route('bulk-revert.show', [$session, 'status' => 'changed']))->assertOk()
        ->assertSee('ايمان')->assertDontSee('سمر عدنان');
    $this->get(route('bulk-revert.show', [$session, 'q' => 'سمر']))->assertOk()
        ->assertSee('سمر عدنان')->assertDontSee('ايمان');

    $this->get(route('bulk-revert.export', $session))->assertOk()->assertDownload("bulk-operation-{$session->id}.xlsx");
});

it('finds the operations that touched a person', function () {
    $a = Member::create(['full_name' => 'سمر عدنان', 'region_id' => 1]);
    $b = Member::create(['full_name' => 'ايمان', 'region_id' => 1]);
    bulkEdit([$a->id], ['region_id' => 2]);
    bulkEdit([$b->id], ['final_status_id' => 4]);

    $this->get(route('bulk-revert.index', ['q' => 'سمر']))->assertOk()
        ->assertSee('المنطقة ← #2')->assertDontSee('الحالة النهائية ← #4');
});

it('marks old operations: unknown "after" values, and old undos that never restored visits', function () {
    $m = Member::create(['full_name' => 'سمر']);
    FieldVisit::create(['member_id' => $m->id, 'field_visit_status_id' => null]);
    $visits = legacySession('تعديل جماعي على 1 مستفيد: field_visit_status_id', [$m->id => ['full_name' => 'سمر']]);
    $visits->update(['reverted_at' => now(), 'reverted_by' => auth()->id()]);
    $region = legacySession('تعديل جماعي على 1 مستفيد: region_id', [$m->id => ['full_name' => 'سمر', 'region_id' => 3]]);

    $this->get(route('bulk-revert.show', $visits))->assertOk()
        ->assertSee('لم يُعَد (التراجع القديم لم يشمل الجولات)')->assertSee('عملية قديمة');
    $this->getJson(route('bulk-revert.preview', $region))->assertOk()->assertJson(['legacy' => true, 'restore' => 1]);
});

it('sets the final amount by adjusting each person\'s estimated amount to their latest visit, and undoes it', function () {
    $a = Member::create(['full_name' => 'أ', 'estimated_amount' => 5000]);
    FieldVisit::create(['member_id' => $a->id, 'estimated_amount' => 9000]);   // older visit: ignored
    $this->travel(1)->minutes();
    FieldVisit::create(['member_id' => $a->id, 'estimated_amount' => -1500]);  // latest visit
    $b = Member::create(['full_name' => 'ب', 'estimated_amount' => 1000]);     // no visit
    $c = Member::create(['full_name' => 'ج', 'estimated_amount' => 2000]);
    FieldVisit::create(['member_id' => $c->id, 'estimated_amount' => 8000]);   // visit alone is above the target

    bulkEdit([$a->id, $b->id, $c->id], ['final_amount' => '6000'])
        ->assertSessionHas('success', fn ($msg) => str_contains($msg, '1 منهم'));

    expect((float) $a->fresh()->estimated_amount)->toBe(7500.0)
        ->and($a->fresh()->final_amount)->toBe(6000.0)
        ->and((float) $b->fresh()->estimated_amount)->toBe(6000.0)
        ->and((float) $c->fresh()->estimated_amount)->toBe(0.0)
        ->and(FieldVisit::where('member_id', $a->id)->pluck('estimated_amount')->map(fn ($v) => (float) $v)->sort()->values()->all())->toBe([-1500.0, 9000.0]);

    $session = BulkRevertSession::sole();
    expect($session->description)->toBe('تعديل جماعي على 3 مستفيد: المبلغ النهائي ← 6,000 ل.س');

    undo($session)->assertOk()->assertJson(['restored' => 3]);
    expect((float) $a->fresh()->estimated_amount)->toBe(5000.0)
        ->and((float) $b->fresh()->estimated_amount)->toBe(1000.0)
        ->and((float) $c->fresh()->estimated_amount)->toBe(2000.0);
});

it('refuses the estimated amount and the final amount together, or an empty final amount', function () {
    $m = Member::create(['full_name' => 'أ', 'estimated_amount' => 1000]);

    bulkEdit([$m->id], ['estimated_amount' => '2000', 'final_amount' => '3000'])->assertSessionHas('error');
    bulkEdit([$m->id], ['final_amount' => ''])->assertSessionHas('error');

    expect((float) $m->fresh()->estimated_amount)->toBe(1000.0)->and(BulkRevertSession::count())->toBe(0);
});

it('clearing the visit status deletes visits left with nothing in them, keeps real visits, and undo brings them back', function () {
    $a = Member::create(['full_name' => 'أ']);                       // gets a status-only visit from the bulk edit below
    $b = Member::create(['full_name' => 'ب']);                       // a real visit
    $real = FieldVisit::create(['member_id' => $b->id, 'field_visit_status_id' => 10, 'visit_date' => '2026-11-01', 'visitor' => 'هناء']);
    $c = Member::create(['full_name' => 'ج']);                       // an old real visit, then a status-only one
    $old = FieldVisit::create(['member_id' => $c->id, 'field_visit_status_id' => 1, 'visit_date' => '2026-10-01']);
    $this->travel(1)->minutes();
    bulkEdit([$a->id], ['field_visit_status_id' => 10]);              // «لازم زيارة»
    FieldVisit::create(['member_id' => $c->id, 'field_visit_status_id' => 10]);
    $this->travel(1)->minutes();

    bulkEdit([$a->id, $b->id, $c->id], ['field_visit_status_id' => ''])  // «بدون»
        ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'حُذفت 2 جولة'));

    expect(FieldVisit::where('member_id', $a->id)->count())->toBe(0)
        ->and($real->fresh()->field_visit_status_id)->toBeNull()
        ->and($real->fresh()->visitor)->toBe('هناء')
        ->and(FieldVisit::where('member_id', $c->id)->pluck('id')->all())->toBe([$old->id])
        ->and($old->fresh()->field_visit_status_id)->toBe(1);

    undo(BulkRevertSession::orderByDesc('id')->first())->assertOk()->assertJson(['restored' => 3]);

    expect(FieldVisit::where('member_id', $a->id)->value('field_visit_status_id'))->toBe(10)
        ->and($real->fresh()->field_visit_status_id)->toBe(10)
        ->and(FieldVisit::where('member_id', $c->id)->count())->toBe(2)
        ->and(FieldVisit::where('member_id', $c->id)->orderByDesc('id')->value('field_visit_status_id'))->toBe(10)
        ->and($old->fresh()->field_visit_status_id)->toBe(1);
});

function visitStatuses(): void
{
    Schema::create('field_visit_statuses', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('color')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    \App\Models\FieldVisitStatus::insert([['id' => 1, 'name' => 'تمت الزيارة'], ['id' => 10, 'name' => 'لازم زيارة']]);
}

it('«لازم زيارة» is a label: never written over a real visit, not counted as a visit, removed by «بدون», and undoable', function () {
    visitStatuses();
    $a = Member::create(['full_name' => 'أ', 'estimated_amount' => 1000]);   // no visit
    $b = Member::create(['full_name' => 'ب', 'estimated_amount' => 1000]);   // a real visit
    $real = FieldVisit::create(['member_id' => $b->id, 'field_visit_status_id' => 1, 'visit_date' => '2026-11-01', 'estimated_amount' => 2000]);
    $this->travel(1)->minutes();

    bulkEdit([$a->id, $b->id], ['field_visit_status_id' => 10]);
    expect($real->fresh()->field_visit_status_id)->toBe(1)                     // the visit result is kept
        ->and($a->fieldVisits()->count())->toBe(0)->and($a->labelVisits()->count())->toBe(1)
        ->and($b->fieldVisits()->count())->toBe(1)->and($b->labelVisits()->count())->toBe(1)
        ->and($b->fresh()->final_amount)->toBe(3000.0);                        // the label has no amount and is skipped

    bulkEdit([$a->id, $b->id], ['field_visit_status_id' => 10]);                // again: no second label
    expect(FieldVisit::where('field_visit_status_id', 10)->count())->toBe(2);

    bulkEdit([$a->id, $b->id], ['field_visit_status_id' => '']);                // «بدون»: the labels go, the visit stays
    expect(FieldVisit::where('field_visit_status_id', 10)->count())->toBe(0)
        ->and($real->fresh()->field_visit_status_id)->toBe(1);

    undo(BulkRevertSession::orderByDesc('id')->first())->assertOk()->assertJson(['restored' => 2]);
    expect(FieldVisit::where('field_visit_status_id', 10)->count())->toBe(2)->and($real->fresh()->field_visit_status_id)->toBe(1);
});

it('undoing «لازم زيارة» removes only the labels it added', function () {
    visitStatuses();
    $b = Member::create(['full_name' => 'ب']);
    $real = FieldVisit::create(['member_id' => $b->id, 'field_visit_status_id' => 1, 'visit_date' => '2026-11-01']);
    $this->travel(1)->minutes();
    bulkEdit([$b->id], ['field_visit_status_id' => 10]);

    undo(BulkRevertSession::sole())->assertOk()->assertJson(['restored' => 1]);

    expect(FieldVisit::where('member_id', $b->id)->pluck('id')->all())->toBe([$real->id])
        ->and($real->fresh()->field_visit_status_id)->toBe(1);
});

it('a recorded real visit clears the «لازم زيارة» label', function () {
    visitStatuses();
    $m = Member::create(['full_name' => 'أ']);
    bulkEdit([$m->id], ['field_visit_status_id' => 10]);
    FieldVisit::create(['member_id' => $m->id, 'field_visit_status_id' => 1, 'visit_date' => '2026-11-29']);

    expect(FieldVisit::clearLabelsFor($m->id))->toBe(1)
        ->and($m->labelVisits()->count())->toBe(0)->and($m->fieldVisits()->count())->toBe(1);
});

it('moves the sector with the region and restores both on undo', function () {
    $douma = \App\Models\Region::create(['name' => 'دوما', 'sector_id' => 3]);
    $rokn  = \App\Models\Region::create(['name' => 'ركن دين', 'sector_id' => 7]);
    $m = Member::create(['full_name' => 'أ', 'region_id' => $douma->id]);
    expect($m->fresh()->sector_id)->toBe(3);

    bulkEdit([$m->id], ['region_id' => $rokn->id])->assertRedirect();
    expect($m->fresh()->region_id)->toBe($rokn->id)->and($m->fresh()->sector_id)->toBe(7);

    undo(BulkRevertSession::sole())->assertOk()->assertJson(['success' => true, 'restored' => 1]);
    expect($m->fresh()->region_id)->toBe($douma->id)->and($m->fresh()->sector_id)->toBe(3);
});
