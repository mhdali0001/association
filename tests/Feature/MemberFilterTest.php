<?php

use App\Models\FieldVisit;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Some older migrations use MySQL-only SQL, so the in-memory SQLite test DB gets just the columns the filters touch.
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
        $table->unsignedBigInteger('final_status_id')->nullable();
        foreach (['national_id', 'phone', 'dossier_number', 'second_person'] as $column) $table->string($column)->nullable();
        $table->boolean('special_cases')->nullable();
        $table->decimal('estimated_amount', 12, 2)->nullable();
        $table->timestamps();
    });
    Schema::create('payment_info', function (Blueprint $table) {
        $table->id();
        $table->foreignId('member_id');
        $table->string('iban')->nullable();
        $table->string('recipient_name')->nullable();
        $table->timestamps();
    });
    Schema::create('field_visits', function (Blueprint $table) {
        $table->id();
        $table->foreignId('member_id');
        $table->unsignedBigInteger('field_visit_status_id')->nullable();
        $table->boolean('has_video')->nullable();
        $table->boolean('has_special_case')->nullable();
        $table->decimal('estimated_amount', 12, 2)->nullable();
        $table->timestamps();
    });

    $this->actingAs(User::factory()->create());

    $withVideo = Member::create(['full_name' => 'زارتها جولة', 'final_status_id' => 1]);
    FieldVisit::forceCreate(['member_id' => $withVideo->id, 'has_video' => true, 'has_special_case' => false]);
    Member::create(['full_name' => 'بلا جولة', 'final_status_id' => 1]);
    Member::create(['full_name' => 'حالة نهائية أخرى', 'final_status_id' => 2]);
});

// The filter form always submits these selects, empty when not chosen.
const EMPTY_FORM = 'fv_has_video=&fv_has_special_case=&special_cases=&fv_notes=&fv_count=';

function exportCount(string $query): int
{
    return test()->getJson('/members/custom-export/count?' . $query)->assertOk()->json('count');
}

it('ignores empty yes/no selects instead of keeping only members with a field visit', function () {
    expect(exportCount('final_status_id[]=1&' . EMPTY_FORM))->toBe(2)
        ->and(exportCount(EMPTY_FORM))->toBe(3);
});

it('still filters when a yes/no select is chosen', function () {
    expect(exportCount('final_status_id[]=1&fv_has_video=1'))->toBe(1)
        ->and(exportCount('final_status_id[]=1&fv_has_video=0'))->toBe(0)
        ->and(exportCount('final_status_id[]=1&fv_has_special_case=0'))->toBe(1);
});

it('filters by the final amount: the estimated amount plus the latest field visit amount', function () {
    $a = Member::create(['full_name' => 'أ', 'estimated_amount' => 5000]);
    FieldVisit::forceCreate(['member_id' => $a->id, 'estimated_amount' => 9000, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    FieldVisit::forceCreate(['member_id' => $a->id, 'estimated_amount' => -1500, 'created_at' => now(), 'updated_at' => now()]); // latest: 5000 - 1500
    Member::create(['full_name' => 'ب', 'estimated_amount' => 2000]);
    // the three members from beforeEach have no amounts: final amount 0

    expect(exportCount('final_from=3000'))->toBe(1)
        ->and(exportCount('final_from=3500&final_to=3500'))->toBe(1)
        ->and(exportCount('final_from=2000&final_to=3000'))->toBe(1)
        ->and(exportCount('final_to=1000'))->toBe(3)
        ->and(exportCount('final_from=&final_to=&' . EMPTY_FORM))->toBe(5);
});

it('finds names whatever the spelling: hamza, taa marbuta, alef maqsura, diacritics and spaces', function () {
    Member::create(['full_name' => 'أحمد عبد الرزاق']);
    Member::create(['full_name' => 'فاطمة مصطفى', 'second_person' => 'إيمان']);
    $search = fn (string $term) => exportCount('search=' . urlencode($term));

    expect($search('احمد'))->toBe(1)
        ->and($search('إحمد'))->toBe(1)
        ->and($search('أَحْمَد'))->toBe(1)
        ->and($search('عبدالرزاق'))->toBe(1)
        ->and($search('فاطمه'))->toBe(1)
        ->and($search('مصطفي'))->toBe(1)
        ->and($search('ايمان'))->toBe(1)       // second person
        ->and($search('سعيد'))->toBe(0);
});

it('treats «لازم زيارة» as a label: «بدون جولة» excludes them, the status filter finds them, visit counts ignore them', function () {
    Schema::create('field_visit_statuses', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    \App\Models\FieldVisitStatus::insert([['id' => 1, 'name' => 'تمت الزيارة'], ['id' => 10, 'name' => 'لازم زيارة']]);
    $labelOnly = Member::create(['full_name' => 'ليبل فقط']);
    FieldVisit::forceCreate(['member_id' => $labelOnly->id, 'field_visit_status_id' => 10]);
    $both = Member::create(['full_name' => 'زيارة وليبل']);
    FieldVisit::forceCreate(['member_id' => $both->id, 'field_visit_status_id' => 1]);
    FieldVisit::forceCreate(['member_id' => $both->id, 'field_visit_status_id' => 10]);
    // from beforeEach: «زارتها جولة» (a visit), «بلا جولة» and «حالة نهائية أخرى» (no visit)

    expect(exportCount('field_visit_status_id[]=10'))->toBe(2)
        ->and(exportCount('field_visit_status_id[]=none'))->toBe(2)              // بلا جولة، حالة نهائية أخرى (لا «ليبل فقط»)
        ->and(exportCount('field_visit_status_id[]=1'))->toBe(1)
        ->and(exportCount('field_visit_status_id[]=none&field_visit_status_id[]=10'))->toBe(4)   // الاثنان معاً: كل من ليس له جولة حقيقية
        ->and(exportCount('fv_count=1'))->toBe(2)                                 // زارتها جولة، زيارة وليبل
        ->and(exportCount('fv_count=0'))->toBe(3);
});

it('narrows «لازم زيارة» by the other visit filters instead of adding every real visit that matches them', function () {
    Schema::create('field_visit_statuses', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::table('field_visits', fn (Blueprint $table) => $table->string('visitor')->nullable());
    \App\Models\FieldVisitStatus::insert([['id' => 1, 'name' => 'تمت الزيارة'], ['id' => 10, 'name' => 'لازم زيارة']]);
    FieldVisit::forceCreate(['member_id' => Member::create(['full_name' => 'ليبل هناء'])->id, 'field_visit_status_id' => 10, 'visitor' => 'هناء']);
    FieldVisit::forceCreate(['member_id' => Member::create(['full_name' => 'ليبل علي'])->id, 'field_visit_status_id' => 10, 'visitor' => 'علي']);
    FieldVisit::forceCreate(['member_id' => Member::create(['full_name' => 'زارتها هناء'])->id, 'field_visit_status_id' => 1, 'visitor' => 'هناء']);
    $hana = 'fv_visitors[]=' . urlencode('هناء');

    expect(exportCount("field_visit_status_id[]=10&{$hana}"))->toBe(1)                            // ليبل هناء فقط
        ->and(exportCount('field_visit_status_id[]=10&fv_visitors[]=' . urlencode('سعيد')))->toBe(0)
        ->and(exportCount("field_visit_status_id[]=10&field_visit_status_id[]=1&{$hana}"))->toBe(2) // ليبل هناء، زارتها هناء
        ->and(exportCount($hana))->toBe(1)                                                          // فلتر الجولة وحده: الجولات الحقيقية كما كان
        ->and(exportCount('field_visit_status_id[]=10'))->toBe(2);
});
