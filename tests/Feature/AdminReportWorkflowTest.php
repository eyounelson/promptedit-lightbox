<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->travelTo('2026-11-26 12:00:00');
    $this->providerCosts = [];
    $this->usageIsDown = false;

    Http::fake([
        'pixelforge.promptedit.dev/v1/usage*' => fn () => $this->usageIsDown ? pixelforgeError('overloaded', 503, retryAfter: 2) : Http::response([
            'data' => collect($this->providerCosts)
                ->map(fn (string $cost, string $date): array => ['date' => $date, 'cost_usd' => $cost])
                ->values()
                ->all(),
            'total' => ['cost_usd' => Money::fromNanodollars(array_sum(array_map(
                fn (string $cost): int => Money::fromDollars($cost)->nanodollars,
                $this->providerCosts,
            )))->toDollars()],
        ]),
    ]);
});

function successfulGeneration(User $user, string $completedAt, string $providerCost = '0.056560000', string $price = '0.070700000', ?string $createdAt = null): void
{
    Generation::factory()->for($user)->successful()->create([
        'provider_cost' => Money::fromDollars($providerCost),
        'price' => Money::fromDollars($price),
        'completed_at' => $completedAt,
        'created_at' => $createdAt ?? $completedAt,
    ]);
}

function reportPage(array $query = []): array
{
    return test()->get(route('admin.report', $query))->assertOk()->inertiaProps();
}

function exactFigures(array $row): array
{
    return array_map(fn (mixed $value): mixed => is_array($value) ? $value['exact'] : $value, $row);
}

test('only admins see the report and Horizon, and demo-users:setup creates a user and an admin', function (): void {
    $this->get(route('admin.report'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create(['email' => 'ada@example.test']));

    $this->get(route('admin.report'))->assertForbidden();
    $this->get(route('horizon.index'))->assertForbidden();

    $this->artisan('demo-users:setup')
        ->expectsQuestion("User's name", 'Grace Hopper')
        ->expectsQuestion("User's email", 'grace@example.test')
        ->expectsQuestion("User's password", 'correct-horse-battery')
        ->expectsQuestion("Admin's name", 'Margaret Hamilton')
        ->expectsQuestion("Admin's email", 'margaret@example.test')
        ->expectsQuestion("Admin's password", 'correct-horse-battery')
        ->assertSuccessful();

    expect(User::query()->whereIn('email', ['grace@example.test', 'margaret@example.test'])->pluck('is_admin', 'email')->all())
        ->toBe(['grace@example.test' => false, 'margaret@example.test' => true]);

    $this->actingAs(User::query()->firstWhere('email', 'margaret@example.test'));

    $this->get(route('admin.report'))->assertOk();
    $this->get(route('horizon.index'))->assertOk();

    $this->actingAs(User::query()->firstWhere('email', 'grace@example.test'));

    $this->get(route('admin.report'))->assertForbidden();

    $this->artisan('demo-users:setup')
        ->expectsQuestion("User's name", 'Linus Torvalds')
        ->expectsQuestion("User's email", 'linus@example.test')
        ->expectsQuestion("User's password", 'correct-horse-battery')
        ->expectsQuestion("Admin's name", 'Ada Lovelace')
        ->expectsQuestion("Admin's email", 'ada@example.test')
        ->expectsQuestion("Admin's password", 'correct-horse-battery')
        ->assertFailed();

    expect(User::query()->where('email', 'linus@example.test')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'ada@example.test')->sole()->is_admin)->toBeFalse()
        ->and(User::count())->toBe(3);
});

test("the report counts successful generations per day and per user on the UTC day they completed, and checks each day and the total against Pixelforge's provider cost to the nanodollar", function (): void {
    $alice = User::factory()->create(['email' => 'alice@example.test']);
    $bob = User::factory()->create(['email' => 'bob@example.test']);
    successfulGeneration($alice, '2026-11-24 10:00:00');
    successfulGeneration($alice, '2026-11-25 00:00:10', '0.305510000', '0.381887500', createdAt: '2026-11-24 23:59:00');
    successfulGeneration($bob, '2026-11-25 08:00:00');
    successfulGeneration($bob, '2026-11-22 23:59:59');
    Generation::factory()->for($bob)->sent()->create(['status' => GenerationStatus::Failed, 'provider_cost' => Money::zero(), 'price' => Money::zero(), 'completed_at' => '2026-11-25 09:00:00']);
    $this->providerCosts = [
        '2026-11-23' => '0.000000000',
        '2026-11-24' => '0.056560000',
        '2026-11-25' => '0.362070001',
        '2026-11-26' => '0.010000000',
    ];
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $report = reportPage(['from' => '2026-11-23', 'to' => '2026-11-26']);

    expect(array_map('exactFigures', $report['days']))->toBe([
        ['generations' => 1, 'paid' => '0.070700000', 'providerCost' => '0.056560000', 'profit' => '0.014140000', 'day' => '2026-11-24', 'pixelforgeCost' => '0.056560000', 'matches' => true],
        ['generations' => 2, 'paid' => '0.452587500', 'providerCost' => '0.362070000', 'profit' => '0.090517500', 'day' => '2026-11-25', 'pixelforgeCost' => '0.362070001', 'matches' => false],
        ['generations' => 0, 'paid' => '0.000000000', 'providerCost' => '0.000000000', 'profit' => '0.000000000', 'day' => '2026-11-26', 'pixelforgeCost' => '0.010000000', 'matches' => false],
    ])
        ->and(array_map('exactFigures', $report['users']))->toBe([
            ['generations' => 1, 'paid' => '0.070700000', 'providerCost' => '0.056560000', 'profit' => '0.014140000', 'day' => '2026-11-24', 'email' => 'alice@example.test'],
            ['generations' => 1, 'paid' => '0.381887500', 'providerCost' => '0.305510000', 'profit' => '0.076377500', 'day' => '2026-11-25', 'email' => 'alice@example.test'],
            ['generations' => 1, 'paid' => '0.070700000', 'providerCost' => '0.056560000', 'profit' => '0.014140000', 'day' => '2026-11-25', 'email' => 'bob@example.test'],
        ])
        ->and(exactFigures($report['totals']))->toBe(['generations' => 3, 'paid' => '0.523287500', 'providerCost' => '0.418630000', 'profit' => '0.104657500', 'pixelforgeCost' => '0.428630001', 'matches' => false]);
});

test('the range defaults to the last 30 days, is asked of Pixelforge as is, and is refused when too long, reversed or in the future', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    expect(reportPage())->toMatchArray(['from' => '2026-10-28', 'to' => '2026-11-26']);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://pixelforge.promptedit.dev/v1/usage?start_date=2026-10-28&end_date=2026-11-26'
        && $request->header('Authorization') === ['Bearer pf_test_key']);

    expect(reportPage(['from' => '2026-08-27', 'to' => '2026-11-26']))->toMatchArray(['from' => '2026-08-27']);

    $this->from(route('admin.report'))->get(route('admin.report', ['from' => '2026-08-26', 'to' => '2026-11-26']))->assertSessionHasErrors('from');
    $this->from(route('admin.report'))->get(route('admin.report', ['from' => '2026-11-25', 'to' => '2026-11-24']))->assertSessionHasErrors('from');
    $this->from(route('admin.report'))->get(route('admin.report', ['from' => '2026-11-25', 'to' => '2026-11-27']))->assertSessionHasErrors('to');
});

test("when Pixelforge's usage cannot be fetched the report still shows our figures and marks the comparison unavailable", function (): void {
    $this->usageIsDown = true;
    successfulGeneration(User::factory()->create(), '2026-11-25 10:00:00');
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $report = reportPage(['from' => '2026-11-24', 'to' => '2026-11-26']);

    expect($report['isComparable'])->toBeFalse()
        ->and(exactFigures($report['days'][0]))->toMatchArray(['day' => '2026-11-25', 'providerCost' => '0.056560000', 'pixelforgeCost' => null, 'matches' => null])
        ->and($report['totals']['matches'])->toBeNull();
});
