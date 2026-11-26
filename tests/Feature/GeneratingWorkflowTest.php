<?php

use App\Actions\Generation\ApplyGenerationDataAction;
use App\Data\Generation\GenerationData;
use App\Models\Generation;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    config([
        'queue.default' => 'database',
        'services.pixelforge.base_url' => 'https://pixelforge.promptedit.dev/v1',
        'services.pixelforge.api_key' => 'pf_test_key',
    ]);

    $this->freezeSecond();
    $this->pricingIsDown = false;
    $this->createAnswers = [];

    Http::fake([
        'pixelforge.promptedit.dev/v1/pricing' => fn () => $this->pricingIsDown
            ? pixelforgeError('overloaded', 503, retryAfter: 2)
            : Http::response(pixelforgeFixture('pricing')),
        'pixelforge.promptedit.dev/v1/generations' => fn (Request $request) => value(
            array_shift($this->createAnswers) ?? fn (Request $request) => pixelforgeAccepts($request),
            $request,
        ),
    ]);

    $this->actingAs(User::factory()->create());
});

function pixelforgeAccepts(Request $request, string $status = 'queued', array $attributes = []): PromiseInterface
{
    return Http::response(pixelforgeGeneration($status, [
        'id' => "gen_{$request->header('Idempotency-Key')[0]}",
        'metadata' => $request['metadata'],
        ...$attributes,
    ]), 202);
}

function pixelforgeReports(string $status, string $reference, array $attributes = []): void
{
    $generation = pixelforgeGeneration($status, [
        'id' => "gen_{$reference}",
        'metadata' => ['reference' => $reference],
        ...$attributes,
    ]);

    DB::transaction(fn () => app(ApplyGenerationDataAction::class)->execute('pixelforge', GenerationData::fromArray($generation)));
}

function submitGeneration(array $form = []): void
{
    test()->post(route('generations.store'), ['prompt' => 'A lighthouse on a cliff at dawn, oil painting', ...$form])
        ->assertRedirect(route('generations.index'));
}

function runQueue(): void
{
    Artisan::call('queue:work', ['--queue' => 'generations', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 4096]);

    expect(DB::table('failed_jobs')->value('exception'))->toBeNull();
}

function generationsOnPage(): array
{
    return test()->get(route('generations.index'))->assertOk()->inertiaProps('generations.data');
}

function createRequestsSent(): array
{
    return Http::recorded(fn (Request $request): bool => $request->url() === 'https://pixelforge.promptedit.dev/v1/generations')
        ->map(fn (array $exchange): Request => $exchange[0])
        ->values()
        ->all();
}

function idempotencyKeysSent(): array
{
    return array_map(fn (Request $request): string => $request->header('Idempotency-Key')[0], createRequestsSent());
}

test('the estimate follows the form and rejects what Pixelforge would reject', function (): void {
    $this->postJson(route('generations.estimate'), [
        'prompt' => str_repeat('a', 400),
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => ['https://example.com/one.png', 'https://example.com/two.png'],
    ])
        ->assertOk()
        ->assertExactJson([
            'estimate' => ['display' => '$0.4673', 'exact' => '0.467343750'],
            'lowest' => ['display' => '$0.3578', 'exact' => '0.357781250'],
        ]);

    $this->postJson(route('generations.estimate'), [
        'prompt' => str_repeat('a', 4_001),
        'size' => '512x512',
        'quality' => 'ultra',
        'reference_images' => ['ftp://example.com/one.png', 'https://example.com/2.png', 'https://example.com/3.png', 'https://example.com/4.png', 'https://example.com/5.png'],
    ])
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors(['prompt', 'size', 'quality', 'reference_images', 'reference_images.0']);
});

test("when Pixelforge's prices cannot be fetched the form says so and nothing is created", function (): void {
    $this->pricingIsDown = true;

    $this->postJson(route('generations.estimate'), ['prompt' => 'A lighthouse on a cliff at dawn, oil painting'])
        ->assertServiceUnavailable()
        ->assertExactJson(['message' => "Pixelforge's prices can't be fetched right now. Try again in a moment."]);

    $this->post(route('generations.store'), ['prompt' => 'A lighthouse on a cliff at dawn, oil painting'])
        ->assertSessionHasErrors(['pricing' => "Pixelforge's prices can't be fetched right now, so nothing was created. Try again in a moment."]);

    expect(generationsOnPage())->toBe([]);
});

test('a submitted generation waits in the queue, then goes to Pixelforge with its reference as the idempotency key', function (): void {
    submitGeneration(['reference_images' => ['https://example.com/style.png']]);

    [$generation] = generationsOnPage();

    expect($generation)->toMatchArray([
        'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
        'size' => '1024x1024',
        'quality' => 'medium',
        'referenceImages' => ['https://example.com/style.png'],
        'status' => 'queued',
        'waitingLine' => 'Queued',
        'waitingReason' => null,
        'estimate' => ['display' => '$0.0959', 'exact' => '0.095900000'],
        'price' => null,
        'canBeCancelled' => true,
    ]);

    runQueue();

    [$request] = createRequestsSent();

    expect($request->header('Idempotency-Key'))->toBe([$generation['reference']])
        ->and($request->header('Authorization'))->toBe(['Bearer pf_test_key'])
        ->and($request->data())->toEqual([
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => ['https://example.com/style.png'],
            'metadata' => ['reference' => $generation['reference']],
        ])
        ->and(generationsOnPage()[0])->toMatchArray([
            'status' => 'queued',
            'waitingLine' => 'Queued',
            'canBeCancelled' => false,
        ]);
});

test('a limit answer holds the generation in the queue until the time Pixelforge gives, then it goes', function (PromiseInterface $limitAnswer, string $waitingLine, string $waitingReason, string $resumesAt): void {
    $this->travelTo('2026-11-25 22:00:00');
    $this->createAnswers = [$limitAnswer];

    submitGeneration();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'queued',
        'waitingLine' => $waitingLine,
        'waitingReason' => $waitingReason,
        'canBeCancelled' => true,
    ]);

    $this->travelTo($resumesAt);
    runQueue();

    expect(idempotencyKeysSent())->toHaveCount(2)
        ->and(generationsOnPage()[0])->toMatchArray([
            'waitingLine' => 'Queued',
            'waitingReason' => null,
            'canBeCancelled' => false,
        ]);
})->with([
    'too many at once' => fn () => [pixelforgeError('concurrency_limit_exceeded', 429, retryAfter: 5), 'Queued for 5 seconds', 'Pixelforge is busy with other images.', '2026-11-25 22:00:05'],
    'too many requests this minute' => fn () => [pixelforgeError('rate_limit_exceeded', 429, retryAfter: 20), 'Queued for 20 seconds', 'Pixelforge is getting too many requests.', '2026-11-25 22:00:20'],
    'the daily limit' => fn () => [pixelforgeError('daily_limit_exceeded', 429), 'Queued for 2 hours', "Pixelforge's daily limit is used up.", '2026-11-26 00:00:00'],
]);

test('Pixelforge being overloaded five times in a row fails the generation without charging', function (): void {
    $this->createAnswers = array_fill(0, 5, fn () => pixelforgeError('overloaded', 503, retryAfter: 2));

    submitGeneration();
    runQueue();

    foreach (range(2, 4) as $attempt) {
        $this->travel(2)->seconds();
        runQueue();
    }

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'queued',
        'waitingLine' => 'Queued for 2 seconds',
        'waitingReason' => 'Pixelforge is overloaded.',
    ]);

    $this->travel(2)->seconds();
    runQueue();

    expect(idempotencyKeysSent())->toHaveCount(5)
        ->and(generationsOnPage()[0])->toMatchArray([
            'status' => 'failed',
            'waitingLine' => null,
            'errorMessage' => "Pixelforge is overloaded. You weren't charged.",
            'price' => ['display' => '$0.0000', 'exact' => '0.000000000'],
        ]);
});

test('a prompt Pixelforge blocks fails at once without charging', function (): void {
    $this->createAnswers = [pixelforgeError('content_policy_violation', 400)];

    submitGeneration(['prompt' => 'A lighthouse [blocked]']);
    runQueue();

    expect(createRequestsSent()[0]->data())->not->toHaveKey('reference_images')
        ->and(generationsOnPage()[0])->toMatchArray([
            'status' => 'failed',
            'errorMessage' => "Pixelforge rejected this prompt. You weren't charged.",
            'price' => ['display' => '$0.0000', 'exact' => '0.000000000'],
            'canBeCancelled' => false,
        ]);
});

test('a generation whose sending timed out stays claimed and is sent again with the same key before newer ones', function (): void {
    $this->createAnswers = [Http::failedConnection()];

    submitGeneration(['prompt' => 'The first image']);
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'queued',
        'waitingLine' => 'Queued for 10 seconds',
        'waitingReason' => "Pixelforge isn't answering.",
        'canBeCancelled' => false,
    ]);

    submitGeneration(['prompt' => 'The second image']);

    $this->travel(10)->seconds();
    runQueue();

    [$second, $first] = generationsOnPage();

    expect(idempotencyKeysSent())->toBe([$first['reference'], $first['reference'], $second['reference']]);
});

test('a generation whose send timed out keeps its claim through rate limit and overloaded answers until Pixelforge replays it', function (): void {
    $this->createAnswers = [
        Http::failedConnection(),
        fn () => pixelforgeError('rate_limit_exceeded', 429, retryAfter: 20),
        fn () => pixelforgeError('overloaded', 503, retryAfter: 2),
        fn (Request $request) => pixelforgeAccepts($request, 'succeeded'),
    ];

    submitGeneration();
    runQueue();

    $this->travel(10)->seconds();
    runQueue();

    [$generation] = generationsOnPage();

    expect($generation)->toMatchArray([
        'status' => 'queued',
        'waitingLine' => 'Queued for 20 seconds',
        'waitingReason' => 'Pixelforge is getting too many requests.',
        'canBeCancelled' => false,
    ]);

    $this->delete(route('generations.destroy', $generation['reference']))
        ->assertSessionHasErrors(['cancel' => "This generation has already been sent to Pixelforge, so it can't be cancelled."]);

    $this->travel(20)->seconds();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray(['waitingReason' => 'Pixelforge is overloaded.', 'canBeCancelled' => false])
        ->and(Generation::sole()->send_attempts)->toBe(0);

    $this->travel(2)->seconds();
    runQueue();

    expect(idempotencyKeysSent())->toBe(array_fill(0, 4, $generation['reference']))
        ->and(generationsOnPage()[0])->toMatchArray([
            'status' => 'successful',
            'price' => ['display' => '$0.3819', 'exact' => '0.381887500'],
        ]);
});

test('sending resumes at the second a pause ends, even when the pause began part-way through a second', function (): void {
    $this->travelTo('2026-11-25 22:00:00.500');
    $this->createAnswers = [pixelforgeError('rate_limit_exceeded', 429, retryAfter: 5)];

    submitGeneration();
    runQueue();

    $this->travelTo('2026-11-25 22:00:05');
    runQueue();

    expect(idempotencyKeysSent())->toHaveCount(2);
});

test('a fourth generation waits for a free slot, can be cancelled while it waits, and goes when one finishes', function (): void {
    foreach (range(1, 5) as $number) {
        submitGeneration(['prompt' => "Image {$number}"]);
    }

    runQueue();

    [$fifth, $fourth, , , $first] = generationsOnPage();

    expect(idempotencyKeysSent())->toHaveCount(3)
        ->and($fourth)->toMatchArray(['waitingLine' => 'Queued', 'waitingReason' => null, 'canBeCancelled' => true])
        ->and($first)->toMatchArray(['waitingLine' => 'Queued', 'canBeCancelled' => false]);

    $this->delete(route('generations.destroy', $fifth['reference']))->assertSessionHasNoErrors();
    $this->delete(route('generations.destroy', $first['reference']))
        ->assertSessionHasErrors(['cancel' => "This generation has already been sent to Pixelforge, so it can't be cancelled."]);

    pixelforgeReports('succeeded', $first['reference']);
    runQueue();

    [$fifth, , , , $first] = generationsOnPage();

    expect(idempotencyKeysSent())->toHaveCount(4)
        ->and(idempotencyKeysSent()[3])->toBe($fourth['reference'])
        ->and($fifth)->toMatchArray([
            'status' => 'failed',
            'errorMessage' => 'You cancelled this generation.',
            'price' => ['display' => '$0.0000', 'exact' => '0.000000000'],
        ])
        ->and($first['status'])->toBe('successful');
});

test("a user can neither see nor cancel another user's generation", function (): void {
    $theirs = Generation::factory()->create();

    expect(generationsOnPage())->toBe([]);

    $this->delete(route('generations.destroy', $theirs))->assertNotFound();

    expect($theirs->fresh()->canBeCancelled())->toBeTrue();
});

test('rates on the create answer that differ from the estimate replace it and keep the original', function (): void {
    $rates = ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '50.00', 'reasoning_tokens' => '12.50'];
    $this->createAnswers = [fn (Request $request) => pixelforgeAccepts($request, attributes: ['rates' => $rates])];

    submitGeneration();
    runQueue();

    expect(generationsOnPage()[0]['estimate'])->toBe(['display' => '$0.1001', 'exact' => '0.100087500'])
        ->and(Generation::sole()->metadata)->toEqual([
            'original_estimate' => 86_337_500,
            'original_rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
        ]);
});

test('a create answer that has already succeeded records the true price once, even above the estimate', function (): void {
    Log::spy();
    $this->createAnswers = [fn (Request $request) => pixelforgeAccepts($request, 'succeeded')];

    submitGeneration();
    runQueue();

    [$generation] = generationsOnPage();

    expect($generation)->toMatchArray([
        'status' => 'successful',
        'estimate' => ['display' => '$0.0863', 'exact' => '0.086337500'],
        'price' => ['display' => '$0.3819', 'exact' => '0.381887500'],
    ]);

    Log::shouldHaveReceived('warning')->once();

    pixelforgeReports('succeeded', $generation['reference'], [
        'usage' => ['input_text_tokens' => 1, 'input_image_tokens' => 0, 'output_tokens' => 1, 'reasoning_tokens' => 1, 'total_tokens' => 3],
    ]);

    expect(generationsOnPage()[0]['price'])->toBe(['display' => '$0.3819', 'exact' => '0.381887500']);
});

test('a create answer that has already failed costs nothing', function (): void {
    $this->createAnswers = [fn (Request $request) => pixelforgeAccepts($request, 'failed')];

    submitGeneration();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'failed',
        'errorMessage' => 'Something went wrong on our side while generating. You were not charged; please retry.',
        'price' => ['display' => '$0.0000', 'exact' => '0.000000000'],
    ]);
});
