<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\User;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Project defaults: profit, ITBIS, proration and expiry warning (ATB-2.6). */
class ProjectSettingsTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function user(ProjectRole $role): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);

        return $user;
    }

    private function url(): string
    {
        return "/api/projects/{$this->project->id}/settings";
    }

    public function test_a_new_project_starts_with_the_documented_defaults(): void
    {
        $this->actingAs($this->user(ProjectRole::Viewer), 'web')->getJson($this->url())
            ->assertOk()->assertExactJson([
                'profit_method' => 'margin',
                'profit_percent' => '30.00',
                'itbis_rate' => '18.00',
                'prices_include_itbis' => false,
                'proration_method' => 'quantity',
                'expiry_warning_days' => 30,
            ]);
    }

    public function test_the_project_admin_changes_the_defaults(): void
    {
        $admin = $this->user(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->patchJson($this->url(), [
            'profit_method' => 'markup',
            'profit_percent' => 45.5,
            'itbis_rate' => 16,
            'prices_include_itbis' => true,
            'proration_method' => 'value',
            'expiry_warning_days' => 60,
        ])->assertOk()
            ->assertJsonPath('profit_method', 'markup')
            ->assertJsonPath('profit_percent', '45.50')
            ->assertJsonPath('itbis_rate', '16.00')
            ->assertJsonPath('prices_include_itbis', true)
            ->assertJsonPath('proration_method', 'value')
            ->assertJsonPath('expiry_warning_days', 60);

        $this->assertSame('value', $this->project->fresh()->proration_method->value);
    }

    public function test_only_the_fields_sent_change(): void
    {
        $this->actingAs($this->user(ProjectRole::Admin), 'web')
            ->patchJson($this->url(), ['expiry_warning_days' => 15])->assertOk();

        $project = $this->project->fresh();
        $this->assertSame(15, $project->expiry_warning_days);
        $this->assertSame('30.00', $project->profit_percent);
    }

    public function test_the_platform_admin_changes_them_without_being_a_member(): void
    {
        $this->actingAs(User::factory()->platformAdmin()->create(), 'web')
            ->patchJson($this->url(), ['itbis_rate' => 0])->assertOk()->assertJsonPath('itbis_rate', '0.00');
    }

    public function test_operators_and_viewers_cannot_change_them(): void
    {
        foreach ([ProjectRole::Operator, ProjectRole::Viewer] as $role) {
            $this->app['auth']->forgetGuards();
            $this->flushSession();
            $this->actingAs($this->user($role), 'web')
                ->patchJson($this->url(), ['itbis_rate' => 0])->assertForbidden();
        }
        $this->assertSame('18.00', $this->project->fresh()->itbis_rate);
    }

    public function test_an_outsider_cannot_even_read_them(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->getJson($this->url())->assertForbidden();
    }

    public function test_invalid_values_are_refused(): void
    {
        $admin = $this->user(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->patchJson($this->url(), [
            'profit_method' => 'bogus',
            'profit_percent' => -1,
            'itbis_rate' => 101,
            'proration_method' => 'bogus',
            'expiry_warning_days' => -5,
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'profit_method', 'profit_percent', 'itbis_rate', 'proration_method', 'expiry_warning_days',
        ]);
    }

    public function test_a_margin_must_stay_below_100_but_a_markup_may_not(): void
    {
        $admin = $this->user(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->patchJson($this->url(), ['profit_percent' => 100])
            ->assertUnprocessable()->assertJsonValidationErrors('profit_percent');

        $this->patchJson($this->url(), ['profit_method' => 'markup', 'profit_percent' => 150])->assertOk();

        // Going back to margin with a markup-sized percentage is refused too.
        $this->patchJson($this->url(), ['profit_method' => 'margin'])
            ->assertUnprocessable()->assertJsonValidationErrors('profit_percent');
    }

    public function test_an_archived_project_keeps_its_settings(): void
    {
        $admin = $this->user(ProjectRole::Admin);
        $this->project->forceFill(['archived_at' => now()])->save();

        $this->actingAs($admin, 'web')->patchJson($this->url(), ['itbis_rate' => 0])->assertStatus(423);
    }
}
