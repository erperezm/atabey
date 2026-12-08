<?php

namespace Tests\Feature\Audit;

use App\Audit\Activity;
use App\Audit\Audited;
use App\Audit\AuditedModels;
use App\Audit\AuditLogIsAppendOnly;
use App\Models\DailyRate;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The automatic audit log: what it records, who can read it, and that it cannot be altered (ATB-9.3). */
class AuditLogTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['name' => 'Cibao']);
        $this->admin = User::factory()->create(['name' => 'Ana']);
        app(Members::class)->add($this->project, $this->admin, ProjectRole::Admin);
    }

    /** Runs the callback as the admin, inside the project, as a request would. */
    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function asAdmin(\Closure $callback): mixed
    {
        $this->actingAs($this->admin, 'web');

        return app(CurrentProject::class)->runAs($this->project, $callback);
    }

    /** @return Collection<int, Activity> */
    private function entries(): Collection
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Activity::query()->orderBy('id')->get());
    }

    public function test_creating_a_record_is_logged_with_user_project_and_values(): void
    {
        $this->asAdmin(fn () => DailyRate::query()->create(['rate_date' => '2026-12-08', 'dop_per_usd' => '58.5']));

        $entry = $this->entries()->where('subject_type', 'daily_rate')->firstWhere('event', 'created');
        $this->assertSame($this->project->id, $entry->project_id);
        $this->assertTrue($entry->causer->is($this->admin));
        $this->assertSame('daily_rate', $entry->subject_type, 'models are stored by short name');
        $this->assertEquals(58.5, $entry->attribute_changes['attributes']['dop_per_usd'] ?? null);
    }

    public function test_a_change_keeps_the_value_before_and_after(): void
    {
        $rate = $this->asAdmin(fn () => DailyRate::query()->create(['rate_date' => '2026-12-08', 'dop_per_usd' => '58']));

        $this->asAdmin(fn () => $rate->update(['dop_per_usd' => '60']));

        $entry = $this->entries()->firstWhere('event', 'updated');
        $this->assertEquals(60, $entry->attribute_changes['attributes']['dop_per_usd']);
        $this->assertEquals(58, $entry->attribute_changes['old']['dop_per_usd']);
        $this->assertCount(1, $entry->attribute_changes['attributes'], 'only what changed is stored');
    }

    public function test_a_save_that_changes_nothing_logs_nothing(): void
    {
        $rate = $this->asAdmin(fn () => DailyRate::query()->create(['rate_date' => '2026-12-08', 'dop_per_usd' => '58']));
        $before = $this->entries()->count();

        $this->asAdmin(fn () => $rate->save());

        $this->assertSame($before, $this->entries()->count());
    }

    public function test_a_delete_is_logged_with_the_deleted_content(): void
    {
        $rate = $this->asAdmin(fn () => DailyRate::query()->create(['rate_date' => '2026-12-08', 'dop_per_usd' => '58']));

        $this->asAdmin(fn () => $rate->delete());

        $entry = $this->entries()->firstWhere('event', 'deleted');
        $this->assertEquals(58, $entry->attribute_changes['old']['dop_per_usd']);
    }

    public function test_passwords_and_tokens_never_reach_the_log(): void
    {
        $user = User::factory()->create(['name' => 'Luis']);
        $user->update(['password' => 'a-new-secret-1']);

        $all = Activity::query()->withoutGlobalScopes()->get()->toJson();

        $this->assertStringNotContainsString('a-new-secret-1', $all);
        $this->assertStringNotContainsString($user->fresh()->password, $all);
        $this->assertStringNotContainsString('remember_token', $all);
    }

    public function test_membership_changes_are_logged_with_the_old_and_new_role(): void
    {
        $user = User::factory()->create(['name' => 'Bea']);
        $this->actingAs($this->admin, 'web');
        $members = app(Members::class);

        $members->add($this->project, $user, ProjectRole::Viewer);
        $members->changeRole($this->project, $user, ProjectRole::Operator);
        $members->remove($this->project, $user);

        $events = $this->entries()->whereIn('log_name', ['members'])->values();
        $this->assertSame(
            ['member_added', 'member_role_changed', 'member_removed'],
            $events->skip(1)->pluck('event')->values()->all(), // the first one is the admin of setUp
        );
        $this->assertSame('viewer', $events[2]->properties['old_role']);
        $this->assertSame('operator', $events[2]->properties['role']);
        $this->assertSame('Bea', $events[1]->properties['user']);
        $this->assertTrue($events[3]->causer->is($this->admin));
    }

    public function test_deactivating_a_user_is_logged_for_the_platform(): void
    {
        $platform = User::factory()->platformAdmin()->create();
        $user = User::factory()->create();

        $this->actingAs($platform, 'web')->postJson("/api/admin/users/{$user->id}/deactivate")->assertOk();

        $entry = Activity::query()->withoutGlobalScopes()->where('event', 'updated')
            ->where('subject_id', $user->id)->latest('id')->first();
        $this->assertNull($entry->project_id);
        $this->assertTrue($entry->causer->is($platform));
        $this->assertFalse($entry->attribute_changes['attributes']['is_active']);
    }

    public function test_project_settings_changes_are_logged_to_that_project(): void
    {
        $this->actingAs($this->admin, 'web')
            ->patchJson("/api/projects/{$this->project->id}/settings", ['itbis_rate' => 16])->assertOk();

        $entry = $this->entries()->where('subject_type', 'project')->where('event', 'updated')->last();
        $this->assertEquals(16, $entry->attribute_changes['attributes']['itbis_rate']);
        $this->assertEquals(18, $entry->attribute_changes['old']['itbis_rate']);
    }

    public function test_each_project_sees_only_its_own_entries(): void
    {
        $other = Project::factory()->create();
        app(CurrentProject::class)->runAs($other, fn () => DailyRate::query()->create(['rate_date' => '2026-12-08', 'dop_per_usd' => '59']));

        $mine = $this->entries();

        $this->assertSame([], $mine->where('subject_type', 'daily_rate')->all());
        $this->assertSame([], Activity::query()->get()->all(), 'with no current project nothing is visible');
    }

    public function test_an_entry_cannot_be_changed(): void
    {
        $entry = $this->entries()->first();

        $this->expectException(AuditLogIsAppendOnly::class);
        app(CurrentProject::class)->set($this->project);
        $entry->update(['description' => 'tampered']);
    }

    public function test_an_entry_cannot_be_deleted(): void
    {
        $entry = $this->entries()->first();

        $this->expectException(AuditLogIsAppendOnly::class);
        app(CurrentProject::class)->set($this->project);
        $entry->delete();
    }

    public function test_mass_updates_and_deletes_are_refused(): void
    {
        $count = Activity::query()->withoutGlobalScopes()->count();

        foreach ([
            fn () => Activity::query()->withoutGlobalScopes()->delete(),
            fn () => Activity::query()->withoutGlobalScopes()->update(['description' => 'x']),
            fn () => Activity::query()->withoutGlobalScopes()->forceDelete(),
            fn () => Activity::query()->withoutGlobalScopes()->upsert([['id' => 1, 'description' => 'x']], ['id']),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A mass change of the audit log must be refused.');
            } catch (AuditLogIsAppendOnly) {
                // expected
            }
        }

        $this->assertSame($count, Activity::query()->withoutGlobalScopes()->count());
    }

    public function test_the_clean_command_removes_nothing(): void
    {
        DB::table('activity_log')->update(['created_at' => now()->subYears(5)]);
        $count = DB::table('activity_log')->count();

        Artisan::call('activitylog:clean', ['--force' => true]);

        $this->assertSame($count, DB::table('activity_log')->count());
    }

    public function test_every_project_owned_model_is_audited_or_listed_here_as_exempt(): void
    {
        $offenders = [];

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $reflection = new ReflectionClass($class);

            if (! $reflection->isSubclassOf(Model::class) || $reflection->isAbstract()) {
                continue;
            }

            $model = $reflection->newInstance();
            $projectOwned = Schema::hasColumn($model->getTable(), 'project_id');

            if (($projectOwned || $class === User::class || $class === Project::class)
                && ! in_array(Audited::class, class_uses_recursive($class), true)) {
                $offenders[] = $class;
            }

            // Every audited model needs a short name, or its entries could not be shown (ATB-9.4).
            if (in_array(Audited::class, class_uses_recursive($class), true) && ! in_array($class, AuditedModels::MAP, true)) {
                $offenders[] = $class.' (missing from AuditedModels::MAP)';
            }
        }

        $this->assertSame([], $offenders, 'These models must use App\Audit\Audited (ATB-9.3).');
    }
}
