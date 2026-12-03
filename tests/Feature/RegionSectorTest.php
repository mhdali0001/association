<?php

use App\Models\Member;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\BulkMemberUpdater;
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
    Schema::create('sectors', function (Blueprint $table) {
        $table->id();
        $table->string('name')->unique();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::create('regions', function (Blueprint $table) {
        $table->id();
        $table->string('name')->unique();
        $table->boolean('is_active')->default(true);
        $table->unsignedBigInteger('sector_id')->nullable();
        $table->decimal('latitude', 10, 7)->nullable();
        $table->decimal('longitude', 10, 7)->nullable();
        $table->timestamps();
    });
    Schema::create('members', function (Blueprint $table) {
        $table->id();
        $table->string('full_name');
        $table->unsignedBigInteger('region_id')->nullable();
        $table->unsignedBigInteger('sector_id')->nullable();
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

    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->user  = User::factory()->create(['role' => 'user']);

    $this->east  = Sector::create(['name' => 'غوطة شرقية']);
    $this->qasy  = Sector::create(['name' => 'دمشق جبل قاسيون']);
    $this->douma = Region::create(['name' => 'دوما', 'sector_id' => $this->east->id]);
    $this->rokn  = Region::create(['name' => 'ركن دين', 'sector_id' => $this->qasy->id]);
    $this->loose = Region::create(['name' => 'ماعص']); // بلا قطاع
});

it('gives a member the sector of its region and ignores a different sector picked by hand', function () {
    $m = Member::create(['full_name' => 'أ', 'region_id' => $this->douma->id, 'sector_id' => $this->qasy->id]);
    expect($m->fresh()->sector_id)->toBe($this->east->id);

    $m->update(['region_id' => $this->rokn->id]);
    expect($m->fresh()->sector_id)->toBe($this->qasy->id);

    $m->update(['sector_id' => $this->east->id]); // the region decides
    expect($m->fresh()->sector_id)->toBe($this->qasy->id);
});

it('lets a region without a sector take a sector by hand, and clears the old one when moving there', function () {
    $m = Member::create(['full_name' => 'أ', 'region_id' => $this->douma->id]);

    $m->update(['region_id' => $this->loose->id]);
    expect($m->fresh()->sector_id)->toBeNull();

    $m->update(['sector_id' => $this->qasy->id]);
    expect($m->fresh()->sector_id)->toBe($this->qasy->id);

    $other = Member::create(['full_name' => 'ب', 'region_id' => $this->douma->id]);
    $other->update(['region_id' => $this->loose->id, 'sector_id' => $this->qasy->id]);
    expect($other->fresh()->sector_id)->toBe($this->qasy->id);
});

it('moves the members with their region when regions are linked to a sector', function () {
    $inLoose = Member::create(['full_name' => 'أ', 'region_id' => $this->loose->id]);
    $inRokn  = Member::create(['full_name' => 'ب', 'region_id' => $this->rokn->id]);
    $inDouma = Member::create(['full_name' => 'ج', 'region_id' => $this->douma->id]);

    // ماعص (بلا قطاع) وركن دين (من قطاع آخر) تُضافان، ودوما تُزال
    $this->actingAs($this->admin)
        ->post(route('sectors.update-regions', $this->east), ['region_ids' => [$this->loose->id, $this->rokn->id]])
        ->assertRedirect(route('sectors.show', $this->east))
        ->assertSessionHas('success');

    expect($this->loose->fresh()->sector_id)->toBe($this->east->id)
        ->and($this->rokn->fresh()->sector_id)->toBe($this->east->id)
        ->and($this->douma->fresh()->sector_id)->toBeNull()
        ->and($inLoose->fresh()->sector_id)->toBe($this->east->id)
        ->and($inRokn->fresh()->sector_id)->toBe($this->east->id)
        ->and($inDouma->fresh()->sector_id)->toBeNull();
});

it('moves the members when the admin changes a region\'s sector from the regions page', function () {
    $m = Member::create(['full_name' => 'أ', 'region_id' => $this->douma->id]);

    $this->actingAs($this->admin)
        ->put(route('regions.update', $this->douma), ['name' => 'دوما', 'is_active' => 1, 'sector_id' => $this->qasy->id])
        ->assertRedirect(route('regions.index'));

    expect($this->douma->fresh()->sector_id)->toBe($this->qasy->id)
        ->and($m->fresh()->sector_id)->toBe($this->qasy->id);
});

it('carries the region\'s sector in a bulk region change and skips a bulk sector change for linked regions', function () {
    $a = Member::create(['full_name' => 'أ', 'region_id' => $this->loose->id]);
    $b = Member::create(['full_name' => 'ب', 'region_id' => $this->douma->id]);

    BulkMemberUpdater::apply([$a->id], ['region_id' => $this->rokn->id]);
    expect($a->fresh()->sector_id)->toBe($this->qasy->id);

    $c = Member::create(['full_name' => 'ج', 'region_id' => $this->loose->id]);
    $result = BulkMemberUpdater::apply([$b->id, $c->id], ['sector_id' => $this->qasy->id]);

    expect($result['sector_locked'])->toBe(1)
        ->and($b->fresh()->sector_id)->toBe($this->east->id) // دوما مرتبطة بقطاع
        ->and($c->fresh()->sector_id)->toBe($this->qasy->id)
        ->and(BulkMemberUpdater::changedFields(['region_id']))->toBe(['region_id', 'sector_id']);
});

it('fixes members whose region was changed by a direct query', function () {
    $m = Member::create(['full_name' => 'أ', 'region_id' => $this->loose->id, 'sector_id' => $this->qasy->id]);
    Member::whereKey($m->id)->update(['region_id' => $this->douma->id]); // no model events

    expect(Member::syncSectorsFromRegions([$m->id]))->toBe(1)
        ->and($m->fresh()->sector_id)->toBe($this->east->id);
});

it('lets only the admin set a member\'s sector, and only when its region has no sector', function () {
    $linked = Member::create(['full_name' => 'أ', 'region_id' => $this->douma->id]);
    $loose  = Member::create(['full_name' => 'ب', 'region_id' => $this->loose->id]);

    $this->actingAs($this->user)
        ->patch(route('members.sector.update', $loose), ['sector_id' => $this->qasy->id])
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->patch(route('members.sector.update', $linked), ['sector_id' => $this->qasy->id])
        ->assertSessionHas('error');
    expect($linked->fresh()->sector_id)->toBe($this->east->id);

    $this->actingAs($this->admin)
        ->patch(route('members.sector.update', $loose), ['sector_id' => $this->qasy->id])
        ->assertSessionHas('success');
    expect($loose->fresh()->sector_id)->toBe($this->qasy->id);
});

it('keeps sector creation and the region import to admins', function () {
    $this->actingAs($this->user)->postJson(route('sectors.quick-store'), ['name' => 'جديد'])->assertForbidden();
    $this->actingAs($this->user)->get(route('members.import-region.show'))->assertForbidden();

    expect(Sector::where('name', 'جديد')->exists())->toBeFalse();
});

it('treats Arabic spellings of the same region name as one region', function () {
    expect(Region::normalizeName('جديدة الخاص'))->toBe(Region::normalizeName('جديده خاص'))
        ->and(Region::normalizeName('ركن الدين'))->toBe('ركن دين')
        ->and(Region::normalizeName(' أشرفيّة  صحنايا '))->toBe('اشرفيه صحنايا')
        ->and(Region::findSimilar('ركن الدين')?->id)->toBe($this->rokn->id)
        ->and(Region::findSimilar('دمر'))->toBeNull();

    $this->actingAs($this->admin)
        ->post(route('regions.store'), ['name' => 'ركن الدين'])
        ->assertSessionHasErrors('name');
    expect(Region::count())->toBe(3);

    // editing a region without renaming it is never blocked
    $this->actingAs($this->admin)
        ->put(route('regions.update', $this->rokn), ['name' => 'ركن دين', 'is_active' => 1, 'sector_id' => $this->qasy->id])
        ->assertSessionHasNoErrors();
});
