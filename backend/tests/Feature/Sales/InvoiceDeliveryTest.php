<?php

namespace Tests\Feature\Sales;

use App\Delivery\DeliveryRunner;
use App\Delivery\DeliveryStatus;
use App\Mail\InvoiceMail;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Printing\PrintFormat;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Sales\InvoicePdf;
use App\Stock\StockLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Invoices reach customers by email from the delivery queue, with a log and retries (ATB-13.8). */
class InvoiceDeliveryTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private int $keys = 0;

    /** Whether the fake PDF engine fails, to test what happens when sending breaks. */
    private bool $pdfFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        Mail::fake();
        // The page of the PDF is real; only the PDF engine is replaced, so these tests run without it.
        $this->app->instance(InvoicePdf::class, new class($this) extends InvoicePdf
        {
            public function __construct(private readonly InvoiceDeliveryTest $test) {}

            public function render(Sale $sale, PrintFormat $format = PrintFormat::Letter, bool $copy = false): string
            {
                return $this->test->pdf();
            }
        });
        $this->project = Project::factory()->create();
        $general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, function () use ($general): void {
            $this->product->update(['sale_price' => '100.0000']);
            $batch = $this->batch($this->project, $this->product, now()->addMonths(6)->toDateString());
            app(StockLedger::class)->receive($batch, $general, '100');
        });
        $this->actingAs($this->userAs(ProjectRole::Admin), 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Called by the fake PDF engine. */
    public function pdf(): string
    {
        return $this->pdfFails ? throw new RuntimeException('The PDF engine broke.') : '%PDF-fake';
    }

    private function userAs(ProjectRole $role): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);

        return $user;
    }

    /** @param  list<string>  $channels */
    private function customer(array $channels, ?string $email = 'ana@example.com'): Customer
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create([
            'name' => 'Ana', 'email' => $email, 'whatsapp' => '+18095550000', 'preferred_channels' => $channels, 'credit_days' => 30,
        ]));
    }

    private function url(string $path): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    private function sell(?Customer $customer = null): int
    {
        return (int) $this->postJson($this->url('/sales'), array_filter([
            'idempotency_key' => 'delivery-key-'.++$this->keys.'-abc', 'payment_type' => 'cash', 'customer_id' => $customer?->id,
            'lines' => [['product_id' => $this->product->id, 'quantity' => '1']],
        ]))->assertCreated()->json('id');
    }

    /** @return list<Delivery> */
    private function deliveries(): array
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Delivery::query()->orderBy('id')->get()->all());
    }

    public function test_processing_an_invoice_queues_it_for_the_email_of_a_customer_who_prefers_it(): void
    {
        $id = $this->sell($this->customer(['email']));

        $queued = $this->deliveries();
        $this->assertCount(1, $queued);
        $this->assertSame($id, $queued[0]->sale_id);
        $this->assertSame('ana@example.com', $queued[0]->recipient);
        $this->assertSame(DeliveryStatus::Queued, $queued[0]->status);
        Mail::assertNothingSent(); // Invoicing never waits for the mail server.
    }

    public function test_nothing_is_queued_without_a_customer_a_preference_or_an_address(): void
    {
        $this->sell();
        $this->sell($this->customer([]));
        $this->sell($this->customer(['whatsapp'])); // Not sent yet.
        $this->sell($this->customer(['email'], email: null));

        $this->assertSame([], $this->deliveries());
    }

    public function test_the_runner_sends_the_pdf_by_email_and_logs_it(): void
    {
        $this->sell($this->customer(['email']));

        $this->assertSame(1, app(DeliveryRunner::class)->run());

        Mail::assertSent(InvoiceMail::class, fn (InvoiceMail $mail): bool => $mail->hasTo('ana@example.com')
            && count($mail->attachments()) === 1 && $mail->attachments()[0]->as === 'INV-000001.pdf');
        $delivery = $this->deliveries()[0];
        $this->assertSame(DeliveryStatus::Sent, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertNotNull($delivery->sent_at);
        // A second run has nothing to do.
        $this->assertSame(0, app(DeliveryRunner::class)->run());
    }

    public function test_a_failure_is_retried_later_and_given_up_after_the_last_wait(): void
    {
        $this->sell($this->customer(['email']));
        $this->pdfFails = true;

        $this->assertSame(0, app(DeliveryRunner::class)->run());
        $first = $this->deliveries()[0];
        $this->assertSame(DeliveryStatus::Queued, $first->status);
        $this->assertSame('The PDF engine broke.', $first->error);
        $this->assertEquals(Carbon::now()->addMinute(), $first->next_attempt_at);

        // Not due yet: nothing happens until the wait is over.
        app(DeliveryRunner::class)->run();
        $this->assertSame(1, $this->deliveries()[0]->attempts);

        foreach ([1, 5, 15] as $minutes) {
            Carbon::setTestNow(Carbon::now()->addMinutes($minutes));
            app(DeliveryRunner::class)->run();
        }

        $last = $this->deliveries()[0];
        $this->assertSame(DeliveryStatus::Failed, $last->status);
        $this->assertSame(4, $last->attempts);
        $this->assertNull($last->next_attempt_at);
    }

    public function test_the_hourly_email_limit_leaves_the_rest_for_the_next_hour(): void
    {
        config(['atabey.delivery.mail_hourly_limit' => 1]);
        $customer = $this->customer(['email']);
        $this->sell($customer);
        $this->sell($customer);

        $this->assertSame(1, app(DeliveryRunner::class)->run());
        $this->assertSame(0, app(DeliveryRunner::class)->run());
        $this->assertSame([DeliveryStatus::Sent, DeliveryStatus::Queued], array_map(fn (Delivery $d) => $d->status, $this->deliveries()));

        Carbon::setTestNow(Carbon::now()->addMinutes(61));
        $this->assertSame(1, app(DeliveryRunner::class)->run());
    }

    public function test_the_invoice_lists_its_deliveries_and_a_failed_one_is_retried(): void
    {
        $id = $this->sell($this->customer(['email']));
        $this->pdfFails = true;
        foreach ([0, 1, 5, 15] as $minutes) {
            Carbon::setTestNow(Carbon::now()->addMinutes($minutes));
            app(DeliveryRunner::class)->run();
        }
        $deliveryId = $this->deliveries()[0]->id;

        $this->getJson($this->url("/sales/{$id}/deliveries"))->assertOk()
            ->assertJsonPath('0.status', 'failed')->assertJsonPath('0.channel', 'email')
            ->assertJsonPath('0.recipient', 'ana@example.com')->assertJsonPath('0.error', 'The PDF engine broke.');

        $this->postJson($this->url("/sales/{$id}/deliveries/{$deliveryId}/retry"))->assertOk()
            ->assertJsonPath('status', 'queued')->assertJsonPath('attempts', 0);

        $this->pdfFails = false;
        $this->assertSame(1, app(DeliveryRunner::class)->run());
    }

    public function test_only_a_failed_delivery_can_be_retried(): void
    {
        $id = $this->sell($this->customer(['email']));
        $deliveryId = $this->deliveries()[0]->id;

        $this->postJson($this->url("/sales/{$id}/deliveries/{$deliveryId}/retry"))->assertStatus(409);
    }

    public function test_an_invoice_can_be_sent_again_to_the_preferred_channels_or_to_an_address(): void
    {
        $id = $this->sell($this->customer(['email']));

        $this->postJson($this->url("/sales/{$id}/deliveries"))->assertCreated()->assertJsonPath('0.recipient', 'ana@example.com');
        $this->postJson($this->url("/sales/{$id}/deliveries"), ['channel' => 'email', 'recipient' => 'other@example.com'])
            ->assertCreated()->assertJsonPath('0.recipient', 'other@example.com');
        $this->assertCount(3, $this->deliveries());

        $this->postJson($this->url("/sales/{$id}/deliveries"), ['channel' => 'email', 'recipient' => 'not-an-email'])->assertJsonValidationErrors('recipient');
        $this->postJson($this->url("/sales/{$id}/deliveries"), ['channel' => 'whatsapp', 'recipient' => '+18095550000'])->assertUnprocessable();
    }

    public function test_there_is_nowhere_to_send_a_walk_in_invoice_without_an_address(): void
    {
        $id = $this->sell();

        $this->postJson($this->url("/sales/{$id}/deliveries"))->assertUnprocessable();
    }

    public function test_deliveries_stay_in_their_project_and_need_a_session(): void
    {
        $id = $this->sell($this->customer(['email']));
        $other = Project::factory()->create();

        $this->getJson("/api/projects/{$other->id}/sales/{$id}/deliveries")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson($this->url("/sales/{$id}/deliveries"))->assertUnauthorized();
    }

    public function test_a_reader_sees_the_deliveries_but_does_not_send(): void
    {
        $id = $this->sell($this->customer(['email']));
        $this->actingAs($this->userAs(ProjectRole::Viewer), 'web');

        $this->getJson($this->url("/sales/{$id}/deliveries"))->assertOk();
        $this->postJson($this->url("/sales/{$id}/deliveries"))->assertForbidden();
    }
}
