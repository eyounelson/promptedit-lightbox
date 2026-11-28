<?php

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->freezeSecond();

    Http::fake([
        'pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgeFixture('pricing')),
        'pixelforge.promptedit.dev/v1/generations' => fn (Request $request) => Http::response(pixelforgeGeneration('queued', [
            'id' => "gen_{$request['metadata']['reference']}",
            'metadata' => $request['metadata'],
        ]), 202),
    ]);
});

function submitPrompt(): void
{
    test()->post(route('generations.store'), ['prompt' => 'A lighthouse on a cliff at dawn, oil painting']);
}

function creditsPage(): array
{
    auth()->user()->refresh();

    return test()->get(route('credits.index'))->assertOk()->inertiaProps();
}

function exactCredits(): array
{
    return array_map(fn (array $amount): string => $amount['exact'], creditsPage()['credits']);
}

function successEventFor(Generation $generation): array
{
    return pixelforgeEvent('generation.succeeded', pixelforgeGenerationOf($generation, 'succeeded', [
        'usage' => ['input_text_tokens' => 12, 'input_image_tokens' => 0, 'output_tokens' => 1_100, 'reasoning_tokens' => 1_000, 'total_tokens' => 2_112],
    ]));
}

test('a new user has no credits and a submit is refused with the amount it is short by, and nothing is created or sent', function (): void {
    $this->actingAs(User::factory()->create());

    $this->postJson(route('generations.estimate'), ['prompt' => 'A lighthouse on a cliff at dawn, oil painting'])
        ->assertOk()
        ->assertJsonPath('insufficientCredits', ['display' => '$0.0863', 'exact' => '0.086337500']);

    $this->post(route('generations.store'), ['prompt' => 'A lighthouse on a cliff at dawn, oil painting'])
        ->assertSessionHasErrors(['credits' => 'You are $0.0863 short of the estimate.']);
    runQueue();

    expect(exactCredits())->toBe(['balance' => '0.000000000', 'reserved' => '0.000000000', 'available' => '0.000000000'])
        ->and(Generation::count())->toBe(0)
        ->and(createRequestsSent())->toBe([]);
});

test("buying a pack raises the balance and writes one purchase row, an amount that is not a pack is refused, and another user's purchases are not listed", function (): void {
    $this->actingAs(User::factory()->create());
    $this->post(route('credits.store'), ['amount' => '25'])->assertRedirect(route('credits.index'));
    $this->actingAs(User::factory()->create());

    $this->post(route('credits.store'), ['amount' => '10'])->assertRedirect(route('credits.index'));
    $this->post(route('credits.store'), ['amount' => '5'])->assertRedirect(route('credits.index'));
    $this->post(route('credits.store'), ['amount' => '7'])->assertSessionHasErrors('amount');

    $page = creditsPage();

    expect($page['credits']['balance'])->toBe(['display' => '$15.0000', 'exact' => '15.000000000'])
        ->and(array_map(fn (array $transaction): array => [$transaction['type'], $transaction['amount']['exact'], $transaction['balanceAfter']['exact']], $page['transactions']['data']))->toBe([
            ['purchase', '5.000000000', '15.000000000'],
            ['purchase', '10.000000000', '10.000000000'],
        ]);
});

test('a submitted generation reserves its estimate, and a second submit the remaining available credits do not cover is refused', function (): void {
    $this->actingAs(User::factory()->withCredits('0.1')->create());

    submitPrompt();

    expect(exactCredits())->toBe(['balance' => '0.100000000', 'reserved' => '0.086337500', 'available' => '0.013662500']);

    $this->post(route('generations.store'), ['prompt' => 'A lighthouse on a cliff at dawn, oil painting'])
        ->assertSessionHasErrors(['credits' => 'You are $0.0727 short of the estimate.']);

    expect(Generation::count())->toBe(1);
});

test('a successful generation pays exactly its price and frees the rest of the reservation, and a later success event pays nothing more', function (): void {
    $this->actingAs(User::factory()->withCredits('5')->create());

    submitPrompt();
    runQueue();
    $generation = Generation::sole();

    postPixelforgeWebhook(successEventFor($generation))->assertOk();
    runQueue();

    expect(exactCredits())->toBe(['balance' => '4.929300000', 'reserved' => '0.000000000', 'available' => '4.929300000'])
        ->and(creditsPage()['transactions']['data'][0])->toMatchArray([
            'type' => 'payment',
            'amount' => ['display' => '-$0.0707', 'exact' => '-0.070700000'],
            'balanceAfter' => ['display' => '$4.9293', 'exact' => '4.929300000'],
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
        ]);

    postPixelforgeWebhook(successEventFor($generation))->assertOk();
    runQueue();

    expect(CreditTransaction::query()->where('type', CreditTransactionType::Payment)->sole()->generation_id)->toBe($generation->id)
        ->and(exactCredits()['balance'])->toBe('4.929300000');
});

test('a failed generation and a cancelled one free the whole reservation and write no row', function (): void {
    $this->actingAs(User::factory()->withCredits('5')->create());

    submitPrompt();
    runQueue();
    submitPrompt();
    [$sent, $waiting] = Generation::query()->oldest('id')->get();

    $this->delete(route('generations.destroy', $waiting))->assertSessionHasNoErrors();
    postPixelforgeWebhook(pixelforgeEvent('generation.failed', pixelforgeGenerationOf($sent, 'failed')))->assertOk();
    runQueue();

    expect(exactCredits())->toBe(['balance' => '5.000000000', 'reserved' => '0.000000000', 'available' => '5.000000000'])
        ->and(CreditTransaction::query()->where('type', CreditTransactionType::Payment)->count())->toBe(0);
});
