<?php

namespace Tests\Feature;

use App\Filament\App\Resources\Feedback\Pages\ListFeedback;
use App\Filament\App\Resources\Feedback\Widgets\FeedbackOverview;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\Feedback;
use App\Models\MenuItem;
use App\Models\User;
use App\Services\Billing\BillService;
use App\Services\Billing\ShiftService;
use App\Services\Feedback\FeedbackService;
use App\Services\Ordering\OrderPlacer;
use App\Services\TelegramNotifier;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private DiningTable $table;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->table = $this->company->diningTables()->where('name', 'T1')->firstOrFail();
        $this->cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        app(ShiftService::class)->open($this->table->branch, $this->cashier, 0, 0);
    }

    private function url(string $action): string
    {
        return "/api/public/tables/{$this->table->qr_token}/{$action}";
    }

    /** A guest orders, keeps the visit reference from the tracking screen, and the cashier takes the money. */
    private function paidVisit(bool $pay = true): string
    {
        $rice = MenuItem::query()->where('name->en', 'Fried rice')->with('optionGroups.options')->firstOrFail();
        $order = app(OrderPlacer::class)->place($this->table, [
            ['menu_item_id' => $rice->id, 'quantity' => 1, 'option_ids' => $rice->optionGroups->flatMap->options->whereIn('name_en', ['Not spicy'])->pluck('id')->all()],
        ], idempotencyKey: (string) Str::uuid());

        $ref = $this->getJson($this->url('session'))->assertOk()->json('data.visit_ref');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $ref);

        if ($pay) {
            $bills = app(BillService::class);
            $bill = $bills->openFor($order->session, $this->cashier);
            $bills->addPayment($bill, ['method' => 'khqr', 'idempotency_key' => (string) Str::uuid()], $this->cashier);
        }

        return $ref;
    }

    public function test_a_guest_rates_the_visit_after_paying_once(): void
    {
        $this->company->update(['google_review_url' => 'https://g.page/r/demo/review']);
        $ref = $this->paidVisit();

        // The table is free again: the next guest sees no reference.
        $this->getJson($this->url('session'))->assertJsonPath('data.visit_ref', null)->assertJsonPath('data.last_visit.result', 'paid');

        $this->postJson($this->url('feedback'), ['visit_ref' => $ref, 'rating' => 5, 'comment' => 'Great coffee', 'language' => 'zh'])
            ->assertCreated()
            ->assertJsonPath('data.review_url', 'https://g.page/r/demo/review');

        $feedback = Feedback::query()->sole();
        $this->assertSame(5, $feedback->rating);
        $this->assertSame('Great coffee', $feedback->comment);
        $this->assertSame('zh', $feedback->language);
        $this->assertSame($this->company->id, $feedback->company_id);

        // Sending again (double tap, or trying to change it) keeps the first answer.
        $this->postJson($this->url('feedback'), ['visit_ref' => $ref, 'rating' => 1])->assertOk()->assertJsonPath('data.rating', 5);
        $this->assertSame(1, Feedback::query()->count());
    }

    public function test_unhappy_guests_are_not_sent_to_google_and_the_restaurant_is_told(): void
    {
        $this->company->update(['google_review_url' => 'https://g.page/r/demo/review', 'telegram_chat_id' => '-100123']);
        config(['services.telegram.bot_token' => 'test-token']);

        $telegram = Mockery::mock(TelegramNotifier::class);
        $telegram->shouldReceive('send')->once()->withArgs(fn ($chat, $html) => $chat === '-100123' && str_contains($html, '★★☆☆☆') && str_contains($html, 'Cold food'));
        $this->app->instance(TelegramNotifier::class, $telegram);

        $ref = $this->paidVisit();
        $this->postJson($this->url('feedback'), ['visit_ref' => $ref, 'rating' => 2, 'comment' => 'Cold food'])
            ->assertCreated()
            ->assertJsonPath('data.review_url', null);
    }

    public function test_no_feedback_before_paying_or_without_the_visit_reference(): void
    {
        $ref = $this->paidVisit(pay: false);

        // Still eating: not paid yet.
        $this->postJson($this->url('feedback'), ['visit_ref' => $ref, 'rating' => 5])->assertUnprocessable()->assertJsonValidationErrors('visit_ref');

        // A made-up reference (the next guest at the table guessing) is refused.
        $this->postJson($this->url('feedback'), ['visit_ref' => str_repeat('a', 32), 'rating' => 5])->assertUnprocessable();
        $this->postJson($this->url('feedback'), ['visit_ref' => $ref, 'rating' => 9])->assertJsonValidationErrors('rating');

        $this->assertSame(0, Feedback::query()->count());
    }

    public function test_the_reference_only_works_on_its_own_table_and_for_a_while(): void
    {
        $ref = $this->paidVisit();
        $t2 = $this->company->diningTables()->where('name', 'T2')->firstOrFail();

        $this->postJson("/api/public/tables/{$t2->qr_token}/feedback", ['visit_ref' => $ref, 'rating' => 5])->assertUnprocessable();

        $this->travel(FeedbackService::WINDOW_HOURS + 1)->hours();
        $this->postJson($this->url('feedback'), ['visit_ref' => $ref, 'rating' => 5])->assertUnprocessable();
    }

    public function test_feedback_is_a_plan_feature_the_team_sets_in_admin(): void
    {
        // The Roumdoul team unticks it on the restaurant's plan in /admin > Plans.
        $plan = $this->company->subscription->plan;
        $plan->update(['features' => array_values(array_diff($plan->features, ['feedback']))]);
        $this->company->unsetRelation('subscription');

        $rice = MenuItem::query()->where('name->en', 'Fried rice')->with('optionGroups.options')->firstOrFail();
        app(OrderPlacer::class)->place($this->table, [
            ['menu_item_id' => $rice->id, 'quantity' => 1, 'option_ids' => $rice->optionGroups->flatMap->options->whereIn('name_en', ['Not spicy'])->pluck('id')->all()],
        ], idempotencyKey: (string) Str::uuid());

        // The phone gets no reference, so it never asks for stars; the API refuses anyway.
        $this->getJson($this->url('session'))->assertJsonPath('data.visit_ref', null);
        $this->postJson($this->url('feedback'), ['visit_ref' => str_repeat('a', 32), 'rating' => 5])
            ->assertForbidden()
            ->assertJsonPath('code', 'feature_not_in_plan');

        // Back office: the page shows it is locked.
        $this->actingAs(User::query()->where('email', 'owner@roumdoul.test')->firstOrFail());
        Filament::setCurrentPanel('app');
        Filament::setTenant($this->company);
        Filament::bootCurrentPanel();
        Livewire::test(ListFeedback::class)->assertSee('Locked: not in your plan');
    }

    public function test_owner_reads_feedback_with_the_weekly_average(): void
    {
        $this->postJson($this->url('feedback'), ['visit_ref' => $this->paidVisit(), 'rating' => 4, 'comment' => 'Nice'])->assertCreated();
        $this->postJson($this->url('feedback'), ['visit_ref' => $this->paidVisit(), 'rating' => 2, 'comment' => 'Slow'])->assertCreated();

        $this->actingAs(User::query()->where('email', 'owner@roumdoul.test')->firstOrFail());
        Filament::setCurrentPanel('app');
        Filament::setTenant($this->company);
        Filament::bootCurrentPanel();

        Livewire::test(ListFeedback::class)
            ->assertCanSeeTableRecords(Feedback::query()->get())
            ->assertSee('★★★★☆')
            ->filterTable('rating', 'low')
            ->assertCanSeeTableRecords(Feedback::query()->where('rating', 2)->get())
            ->assertCanNotSeeTableRecords(Feedback::query()->where('rating', 4)->get());

        Livewire::test(FeedbackOverview::class)
            ->assertSee('3.0 ★')
            ->assertSee('Unhappy guests');
    }
}
