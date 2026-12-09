<?php

namespace Tests\Feature\Printing;

use App\Models\PrintAgent;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Printing\PrintAgents;
use App\Printing\PrintFormat;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Sales\InvoicePdf;
use App\Stock\StockLedger;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The default printer of a user, the picker, and the paper of each printer (ATB-13.16). */
class PrinterChoiceTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->project = Project::factory()->create(['name' => 'Cibao Agro']);
        $general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, function () use ($general): void {
            $this->product->update(['sale_price' => '100.0000']);
            $batch = $this->batch($this->project, $this->product, now()->addMonths(6)->toDateString());
            app(StockLedger::class)->receive($batch, $general, '10');
        });
        $this->seller = User::factory()->create();
        app(Members::class)->add($this->project, $this->seller, ProjectRole::Operator);
        $this->actingAs($this->seller, 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function agent(string $alias, PrintFormat $format = PrintFormat::Ticket, ?Project $project = null, bool $online = false): PrintAgent
    {
        $agent = app(CurrentProject::class)->runAs($project ?? $this->project, function () use ($alias, $format): PrintAgent {
            $made = app(PrintAgents::class)->create($alias, null, $format);
            $paired = app(PrintAgents::class)->pair($made['code']);
            $this->assertNotNull($paired);

            return $paired['agent'];
        });
        $agent->forceFill(['last_seen_at' => $online ? Carbon::now() : Carbon::now()->subHour()])->saveQuietly();

        return $agent;
    }

    private function url(string $path): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    private function sell(): int
    {
        return (int) $this->postJson($this->url('/sales'), [
            'idempotency_key' => 'pick-key-'.uniqid(), 'payment_type' => 'cash',
            'lines' => [['product_id' => $this->product->id, 'quantity' => '1']],
        ])->assertCreated()->json('id');
    }

    public function test_the_picker_lists_paired_printers_with_the_online_ones_first(): void
    {
        $this->agent('Back office');
        $this->agent('Counter', online: true);
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->create('Waiting', null));
        $this->agent('Other project', project: Project::factory()->create());

        $this->getJson($this->url('/printers'))->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.alias', 'Counter')->assertJsonPath('0.online', true)
            ->assertJsonPath('1.alias', 'Back office')->assertJsonPath('1.online', false)
            ->assertJsonPath('0.is_default', false);
    }

    public function test_a_user_sets_clears_and_keeps_their_own_default(): void
    {
        $counter = $this->agent('Counter');
        $this->putJson($this->url('/printers/default'), ['print_agent_id' => $counter->id])->assertOk();
        $this->getJson($this->url('/printers'))->assertJsonPath('0.is_default', true);

        // Another member of the project has no default.
        $other = User::factory()->create();
        app(Members::class)->add($this->project, $other, ProjectRole::Operator);
        $this->actingAs($other, 'web');
        $this->getJson($this->url('/printers'))->assertJsonPath('0.is_default', false);

        $this->actingAs($this->seller, 'web');
        $this->putJson($this->url('/printers/default'), ['print_agent_id' => null])->assertOk();
        $this->getJson($this->url('/printers'))->assertJsonPath('0.is_default', false);
    }

    public function test_only_a_paired_printer_of_the_project_can_be_the_default(): void
    {
        $waiting = app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->create('Waiting', null)['agent']);
        $foreign = $this->agent('Foreign', project: Project::factory()->create());

        $this->putJson($this->url('/printers/default'), ['print_agent_id' => $waiting->id])->assertStatus(422);
        $this->putJson($this->url('/printers/default'), ['print_agent_id' => $foreign->id])->assertStatus(422);
        $this->putJson($this->url('/printers/default'), [])->assertStatus(422);
    }

    public function test_a_cut_off_default_printer_no_longer_counts(): void
    {
        $counter = $this->agent('Counter');
        $this->putJson($this->url('/printers/default'), ['print_agent_id' => $counter->id])->assertOk();
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->revoke($counter));

        $saleId = $this->sell();
        $this->postJson($this->url("/sales/{$saleId}/print-jobs"), [])->assertStatus(422);
    }

    public function test_an_invoice_without_a_choice_goes_to_the_default_printer_with_its_paper(): void
    {
        $this->agent('Counter');
        $office = $this->agent('Office', PrintFormat::Letter);
        $this->putJson($this->url('/printers/default'), ['print_agent_id' => $office->id])->assertOk();
        $saleId = $this->sell();

        $this->postJson($this->url("/sales/{$saleId}/print-jobs"), [])->assertCreated()
            ->assertJsonPath('print_agent_id', $office->id)->assertJsonPath('format', 'letter');
    }

    public function test_a_chosen_printer_wins_over_the_default(): void
    {
        $counter = $this->agent('Counter');
        $office = $this->agent('Office', PrintFormat::Letter);
        $this->putJson($this->url('/printers/default'), ['print_agent_id' => $office->id])->assertOk();
        $saleId = $this->sell();

        $this->postJson($this->url("/sales/{$saleId}/print-jobs"), ['print_agent_id' => $counter->id])->assertCreated()
            ->assertJsonPath('print_agent_id', $counter->id)->assertJsonPath('format', 'ticket');
    }

    public function test_no_choice_and_no_default_is_refused(): void
    {
        $saleId = $this->sell();

        $this->postJson($this->url("/sales/{$saleId}/print-jobs"), [])->assertStatus(422);
    }

    public function test_the_admin_sets_the_paper_of_a_printer(): void
    {
        $admin = User::factory()->create();
        app(Members::class)->add($this->project, $admin, ProjectRole::Admin);
        $this->actingAs($admin, 'web');

        $id = (int) $this->postJson($this->url('/print-agents'), ['alias' => 'Office', 'format' => 'letter'])
            ->assertCreated()->assertJsonPath('format', 'letter')->json('id');
        $this->postJson($this->url('/print-agents'), ['alias' => 'Counter'])->assertCreated()->assertJsonPath('format', 'ticket');
        $this->patchJson($this->url("/print-agents/{$id}"), ['alias' => 'Office', 'format' => 'ticket'])->assertOk()->assertJsonPath('format', 'ticket');
        $this->postJson($this->url('/print-agents'), ['alias' => 'Bad', 'format' => 'a4'])->assertStatus(422);
    }

    public function test_the_ticket_page_is_the_narrow_roll(): void
    {
        $sale = Sale::query()->findOrFail($this->sell());

        $ticket = app(InvoicePdf::class)->html($sale, PrintFormat::Ticket);
        $letter = app(InvoicePdf::class)->html($sale, PrintFormat::Letter);

        $this->assertStringContainsString('80 mm thermal roll', $ticket);
        $this->assertStringContainsString('INV-000001', $ticket);
        $this->assertStringContainsString('118.00', $ticket);
        $this->assertStringNotContainsString('80 mm thermal roll', $letter);
    }
}
