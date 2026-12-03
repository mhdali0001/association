<?php

use App\Models\ActivityLog;
use App\Models\BulkRevertSession;
use App\Models\FieldVisit;
use App\Models\Member;
use App\Models\MemberScore;
use App\Models\PendingChange;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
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
        $table->string('national_id')->nullable();
        $table->string('dossier_number')->nullable();
        $table->string('phone')->nullable();
        $table->text('notes')->nullable();
        $table->unsignedBigInteger('region_id')->nullable();
        $table->unsignedBigInteger('sector_id')->nullable();
        $table->unsignedBigInteger('final_status_id')->nullable();
        $table->integer('score')->nullable();
        $table->decimal('estimated_amount', 12, 2)->nullable();
        $table->integer('payments_count')->nullable();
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
    Schema::create('payment_info', function (Blueprint $table) {
        $table->id();
        $table->foreignId('member_id');
        foreach (['iban', 'barcode', 'iban_image', 'barcode_image', 'recipient_name', 'data_entry_name'] as $column) {
            $table->string($column)->nullable();
        }
        $table->timestamps();
    });
    Schema::create('payment_info_ai', function (Blueprint $table) {
        $table->id();
        $table->foreignId('member_id');
        $table->string('iban')->nullable();
        $table->string('barcode')->nullable();
        $table->string('recipient_name')->nullable();
        $table->timestamps();
    });
    Schema::create('field_visits', function (Blueprint $table) {
        $table->id();
        $table->foreignId('member_id');
        $table->string('client_id', 36)->nullable();
        $table->foreignId('created_by')->nullable();
        $table->unsignedBigInteger('field_visit_status_id')->nullable();
        $table->unsignedBigInteger('house_type_id')->nullable();
        $table->unsignedBigInteger('house_condition_id')->nullable();
        $table->date('visit_date')->nullable();
        $table->string('visitor')->nullable();
        $table->decimal('estimated_amount', 12, 2)->nullable();
        $table->integer('payments_count')->nullable();
        $table->string('amount_reason')->nullable();
        $table->text('notes')->nullable();
        $table->boolean('has_video')->default(false);
        $table->boolean('has_special_case')->default(false);
        $table->timestamps();
    });
    Schema::create('pending_changes', function (Blueprint $table) {
        $table->id();
        $table->string('model_type');
        $table->unsignedBigInteger('model_id')->nullable();
        $table->string('action');
        $table->longText('payload')->nullable();
        $table->longText('original')->nullable();
        $table->foreignId('requested_by')->nullable();
        $table->string('status')->default('pending');
        $table->foreignId('reviewed_by')->nullable();
        $table->timestamp('reviewed_at')->nullable();
        $table->text('reviewer_notes')->nullable();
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

/** A user's edit request for a member, as MemberController builds it: the whole form, with the member as it was when sent */
function editRequest(Member $member, array $changes, array $scores = []): PendingChange
{
    $original = $member->only(['full_name', 'national_id', 'dossier_number', 'phone', 'notes', 'region_id', 'final_status_id'])
        + ['scores' => $member->scores?->only(['work_score', 'score_addition', 'score_deduction']) ?? [], 'payment' => [], 'payment_ai' => []];

    return PendingChange::create([
        'model_type' => 'member', 'model_id' => $member->id, 'action' => 'update', 'requested_by' => auth()->id(),
        'original'   => $original,
        'payload'    => array_merge(collect($original)->except(['scores', 'payment', 'payment_ai'])->all(), $changes, [
            'scores' => array_merge($original['scores'], $scores), 'payment' => [], 'payment_ai' => [],
        ]),
    ]);
}

it('applies only what the request changed, keeping changes made after it was sent', function () {
    $member = Member::create(['full_name' => 'عمار', 'phone' => '0911', 'final_status_id' => null, 'score' => 10, 'estimated_amount' => 5000]);
    MemberScore::create(['member_id' => $member->id, 'work_score' => 10, 'total_score' => 10]);
    $request = editRequest($member, ['notes' => 'ملاحظة جديدة']);

    // after the request was sent: a bulk point addition and a final status change
    MemberScore::where('member_id', $member->id)->update(['score_addition' => 1, 'total_score' => 11]);
    $member->update(['score' => 11, 'estimated_amount' => 5500, 'final_status_id' => 3]);

    $request->apply();

    $member->refresh();
    expect($member->notes)->toBe('ملاحظة جديدة')
        ->and($member->final_status_id)->toBe(3)
        ->and($member->score)->toBe(11)
        ->and(MemberScore::where('member_id', $member->id)->value('score_addition'))->toBe(1);
});

it('recomputes points from the current scores when the request changes a score', function () {
    $member = Member::create(['full_name' => 'أ', 'score' => 11, 'estimated_amount' => 5500]);
    MemberScore::create(['member_id' => $member->id, 'work_score' => 10, 'total_score' => 10]);
    $request = editRequest($member, [], ['work_score' => 2]);
    MemberScore::where('member_id', $member->id)->update(['score_addition' => 1, 'total_score' => 11]); // added later

    $request->apply();

    expect(MemberScore::where('member_id', $member->id)->first()->only(['work_score', 'score_addition', 'total_score']))
        ->toBe(['work_score' => 2, 'score_addition' => 1, 'total_score' => 3])
        ->and($member->fresh()->score)->toBe(3)
        ->and((float) $member->fresh()->estimated_amount)->toBe(1500.0);
});

it('approving an amount adjustment does not wipe the rest of the visit', function () {
    $member = Member::create(['full_name' => 'عمر']);
    $visit  = FieldVisit::create(['member_id' => $member->id, 'field_visit_status_id' => 1, 'visit_date' => '2026-04-12', 'visitor' => 'اسامه', 'notes' => 'مريض', 'estimated_amount' => 1500]);
    $request = PendingChange::create([
        'model_type' => 'field_visit', 'model_id' => $visit->id, 'action' => 'update', 'requested_by' => auth()->id(),
        'payload'    => ['estimated_amount' => 0, 'amount_reason' => 'إنقاص 1500 ل.س', 'member_id' => $member->id, 'member_name' => 'عمر'],
        'original'   => ['estimated_amount' => '1500.00', 'amount_reason' => null, 'member_name' => 'عمر'],
    ]);

    $request->apply();

    $visit->refresh();
    expect((float) $visit->estimated_amount)->toBe(0.0)
        ->and($visit->amount_reason)->toBe('إنقاص 1500 ل.س')
        ->and($visit->field_visit_status_id)->toBe(1)
        ->and($visit->visit_date->format('Y-m-d'))->toBe('2026-04-12')
        ->and($visit->visitor)->toBe('اسامه')
        ->and($visit->notes)->toBe('مريض');
});

it('re-rejecting an approved edit undoes only its fields and keeps later edits', function () {
    $member  = Member::create(['full_name' => 'سلوى', 'phone' => '0911', 'notes' => 'قديم']);
    $request = editRequest($member, ['phone' => '0999', 'notes' => 'جديد']);
    $request->apply();

    $member->update(['notes' => 'عدّلها المسؤول بعد الموافقة', 'region_id' => 4]);

    $this->post(route('pending-changes.revoke', $request))
        ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'ملاحظة'));

    $member->refresh();
    expect($member->phone)->toBe('0911')
        ->and($member->notes)->toBe('عدّلها المسؤول بعد الموافقة')
        ->and($member->region_id)->toBe(4)
        ->and($request->fresh()->status)->toBe('rejected');
});

it('does not re-reject when everything the request changed was changed again since', function () {
    $member  = Member::create(['full_name' => 'سلوى', 'phone' => '0911']);
    $request = editRequest($member, ['phone' => '0999']);
    $request->apply();
    $member->update(['phone' => '0888']);

    $this->post(route('pending-changes.revoke', $request))->assertSessionHas('error');

    expect($member->fresh()->phone)->toBe('0888')->and($request->fresh()->status)->toBe('approved');
});

it('re-rejecting an approved bulk request undoes it through bulk undo', function () {
    $a = Member::create(['full_name' => 'أ', 'region_id' => 1]);
    $b = Member::create(['full_name' => 'ب', 'region_id' => 2]);
    $request = PendingChange::create([
        'model_type' => 'member', 'action' => 'bulk_update', 'requested_by' => auth()->id(),
        'payload'    => ['member_ids' => [$a->id, $b->id], 'count' => 2, 'fields' => ['region_id' => 9]],
    ]);
    $request->apply();

    expect($a->fresh()->region_id)->toBe(9)
        ->and(BulkRevertSession::sole()->description)->toContain("طلب #{$request->id}")
        ->and($request->fresh()->canUndo())->toBeTrue();

    $this->post(route('pending-changes.revoke', $request))->assertSessionHas('success');

    expect($a->fresh()->region_id)->toBe(1)->and($b->fresh()->region_id)->toBe(2)
        ->and(BulkRevertSession::sole()->isReverted())->toBeTrue();
});

it('says plainly when re-rejecting cannot bring the data back', function () {
    $m = Member::create(['full_name' => 'أ', 'region_id' => 9]);
    $old = PendingChange::create([ // approved before bulk requests were recorded for undo
        'model_type' => 'member', 'action' => 'bulk_update', 'requested_by' => auth()->id(), 'status' => 'approved',
        'payload'    => ['member_ids' => [$m->id], 'count' => 1, 'fields' => ['region_id' => 9]],
    ]);

    $this->post(route('pending-changes.revoke', $old))
        ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'لا تُرجَع تلقائياً'));
    expect($m->fresh()->region_id)->toBe(9);
});

it('re-rejecting an approved new member keeps a copy in the archive', function () {
    Schema::create('deleted_members', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('original_id');
        $table->string('full_name');
        $table->string('dossier_number')->nullable();
        $table->json('data');
        $table->foreignId('deleted_by')->nullable();
        $table->string('deleted_by_name')->nullable();
        $table->timestamp('deleted_at')->useCurrent();
    });
    foreach (['member_images', 'payment_reviews'] as $name) {
        Schema::create($name, function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id');
            $table->timestamps();
        });
    }
    Schema::create('associations', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });
    Schema::create('member_associations', function (Blueprint $table) {
        $table->foreignId('association_id');
        $table->foreignId('member_id');
    });
    $member  = Member::create(['full_name' => 'رنده']);
    $request = PendingChange::create(['model_type' => 'member', 'model_id' => $member->id, 'action' => 'create', 'status' => 'approved', 'payload' => ['full_name' => 'رنده']]);

    $this->post(route('pending-changes.revoke', $request))->assertSessionHas('success');

    expect(Member::find($member->id))->toBeNull()
        ->and(\App\Models\DeletedMember::where('original_id', $member->id)->exists())->toBeTrue();
});

/** An edit logged from the member form, with its values before and after */
function editLog(Member $member, array $old, array $new, bool $withAfter = true): ActivityLog
{
    $snapshot = fn (array $values) => ['member' => $values, 'scores' => null, 'payment' => null];

    return ActivityLog::create([
        'user_id' => auth()->id(), 'action' => 'updated', 'subject_type' => 'Member', 'subject_id' => $member->id,
        'subject_label' => $member->full_name, 'description' => "تعديل بيانات المستفيد: {$member->full_name}",
        'properties' => ['old' => $snapshot($old)] + ($withAfter ? ['new' => $snapshot($new)] : []),
    ]);
}

it('activity log undo restores only what that edit changed, once', function () {
    $member = Member::create(['full_name' => 'لميس', 'phone' => '0999', 'notes' => 'أحدث', 'region_id' => 4]);
    $log = editLog($member,
        ['full_name' => 'لميس', 'phone' => '0911', 'notes' => 'قديم', 'region_id' => 1],
        ['full_name' => 'لميس', 'phone' => '0999', 'notes' => 'جديد', 'region_id' => 1]);
    // later: notes edited again and region changed by a bulk edit

    $this->postJson(route('dashboard.revert-activity', $log))->assertOk()
        ->assertJson(['success' => true, 'kept' => 1])
        ->assertJsonPath('message', fn ($msg) => str_contains($msg, 'الهاتف') && str_contains($msg, 'ملاحظة'));

    $member->refresh();
    expect($member->phone)->toBe('0911')->and($member->notes)->toBe('أحدث')->and($member->region_id)->toBe(4);

    $this->postJson(route('dashboard.revert-activity', $log))->assertStatus(422)
        ->assertJsonPath('message', 'تم التراجع عن هذا التعديل مسبقاً.');
});

it('refuses an old activity log undo once the member changed after the edit', function () {
    $member = Member::create(['full_name' => 'لميس', 'phone' => '0999']);
    $log = editLog($member, ['full_name' => 'لميس', 'phone' => '0911'], [], withAfter: false);

    $this->travel(1)->minutes();
    $member->update(['notes' => 'تعديل لاحق']);

    $this->postJson(route('dashboard.revert-activity', $log))->assertStatus(422);
    expect($member->fresh()->phone)->toBe('0999');
});

it('allows an old activity log undo when nothing changed since', function () {
    $member = Member::create(['full_name' => 'لميس', 'phone' => '0999']);
    $log = editLog($member, ['full_name' => 'لميس', 'phone' => '0911'], [], withAfter: false);

    $this->postJson(route('dashboard.revert-activity', $log))->assertOk();
    expect($member->fresh()->phone)->toBe('0911');
});

it('approving an edit request keeps the payments count (the edit form shows it read-only and never sends it)', function () {
    $member  = Member::create(['full_name' => 'زينب', 'notes' => 'قديم', 'payments_count' => 5]);
    $request = PendingChange::create([
        'model_type' => 'member', 'model_id' => $member->id, 'action' => 'update', 'requested_by' => auth()->id(),
        'original'   => ['full_name' => 'زينب', 'notes' => 'قديم', 'payments_count' => 5, 'scores' => [], 'payment' => [], 'payment_ai' => []],
        'payload'    => ['full_name' => 'زينب', 'notes' => 'جديد', 'payments_count' => null, 'scores' => [], 'payment' => [], 'payment_ai' => []],
    ]);

    $request->apply();

    expect($member->fresh()->notes)->toBe('جديد')->and($member->fresh()->payments_count)->toBe(5);
});

it('an approved bulk request can set the final amount, and re-rejecting it undoes that', function () {
    $m = Member::create(['full_name' => 'أ', 'estimated_amount' => 1000]);
    FieldVisit::create(['member_id' => $m->id, 'estimated_amount' => 500]);
    $request = PendingChange::create([
        'model_type' => 'member', 'action' => 'bulk_update', 'requested_by' => auth()->id(),
        'payload'    => ['member_ids' => [$m->id], 'count' => 1, 'fields' => ['final_amount' => 3000]],
    ]);

    $request->apply();
    expect((float) $m->fresh()->estimated_amount)->toBe(2500.0);

    $this->post(route('pending-changes.revoke', $request))->assertSessionHas('success');
    expect((float) $m->fresh()->estimated_amount)->toBe(1000.0);
});
