<?php

namespace App\Http\Controllers;

use App\Actions\Generation\CancelGenerationAction;
use App\Actions\Generation\CreateGenerationAction;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\ProviderException;
use App\Http\Requests\GenerationRequest;
use App\Models\Generation;
use App\Services\Generation\GenerationProviderFactory;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('generations/Index', [
            'sizes' => GenerationSize::cases(),
            'defaultSize' => GenerationSize::Default,
            'qualities' => GenerationQuality::cases(),
            'defaultQuality' => GenerationQuality::Default,
            'maxPromptLength' => GenerationRequest::MaxPromptLength,
            'maxReferenceImages' => GenerationRequest::MaxReferenceImages,
            'generations' => $request->user()
                ->generations()
                ->with('media')
                ->latest('id')
                ->paginate(10)
                ->through(fn (Generation $generation): array => $this->present($generation)),
        ]);
    }

    public function store(GenerationRequest $request, CreateGenerationAction $createGeneration): RedirectResponse
    {
        try {
            $pricing = GenerationProviderFactory::make(config('lightbox.provider'))->pricing();
        } catch (ProviderException) {
            return back()->withErrors(['pricing' => "Lightbox couldn't fetch Pixelforge's rates right now, so no generation was created. Try again in a moment."]);
        }

        try {
            DB::transaction(fn () => $createGeneration->execute(
                $request->user(),
                $request->prompt(),
                $request->size(),
                $request->quality(),
                $request->referenceImages(),
                $pricing,
            ));
        } catch (InsufficientCreditsException $exception) {
            return back()->withErrors(['credits' => "You are {$exception->amount} short of the estimate."]);
        }

        return to_route('generations.index');
    }

    public function destroy(Generation $generation, CancelGenerationAction $cancelGeneration): RedirectResponse
    {
        $isCancelled = DB::transaction(fn (): bool => $cancelGeneration->execute($generation));

        if (! $isCancelled) {
            return back()->withErrors(['cancel' => 'Lightbox has already started sending this generation to Pixelforge.']);
        }

        return back();
    }

    /** @return array<string, mixed> */
    private function present(Generation $generation): array
    {
        $waitingUntil = $generation->status === GenerationStatus::Queued
            && $generation->provider_id === null
            && $generation->waiting_until?->isFuture()
            ? $generation->waiting_until
            : null;

        return [
            'reference' => $generation->reference,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'referenceImages' => $generation->reference_images,
            'status' => $generation->status,
            'isFinal' => $generation->status->isFinal(),
            'waitingLine' => match (true) {
                $waitingUntil !== null => "Queued, resumes in {$waitingUntil->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE)}",
                $generation->status === GenerationStatus::Queued => 'Queued',
                default => null,
            },
            'waitingReason' => $waitingUntil !== null ? $generation->waiting_reason : null,
            'estimate' => $generation->estimate,
            'price' => $generation->price,
            'imageUrl' => $generation->displayImageUrl(),
            'errorMessage' => $generation->error_message,
            'canBeCancelled' => $generation->canBeCancelled(),
        ];
    }
}
