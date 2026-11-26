<?php

namespace App\Http\Controllers;

use App\Actions\Generation\CancelGenerationAction;
use App\Actions\Generation\CreateGenerationAction;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Exceptions\ProviderException;
use App\Http\Requests\GenerationRequest;
use App\Models\Generation;
use App\Services\Generation\GenerationProviderFactory;
use App\Services\Generation\SendingPause;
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
        $pause = SendingPause::current();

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
                ->through(fn (Generation $generation): array => $this->present($generation, $pause)),
        ]);
    }

    public function store(GenerationRequest $request, CreateGenerationAction $createGeneration): RedirectResponse
    {
        try {
            $pricing = GenerationProviderFactory::make(config('lightbox.provider'))->pricing();
        } catch (ProviderException) {
            return back()->withErrors(['pricing' => "Pixelforge's prices can't be fetched right now, so nothing was created. Try again in a moment."]);
        }

        $createGeneration->execute(
            $request->user(),
            $request->prompt(),
            $request->size(),
            $request->quality(),
            $request->referenceImages(),
            $pricing,
        );

        return to_route('generations.index');
    }

    public function destroy(Generation $generation, CancelGenerationAction $cancelGeneration): RedirectResponse
    {
        $isCancelled = DB::transaction(fn (): bool => $cancelGeneration->execute($generation));

        if (! $isCancelled) {
            return back()->withErrors(['cancel' => "This generation has already been sent to Pixelforge, so it can't be cancelled."]);
        }

        return back();
    }

    /** @return array<string, mixed> */
    private function present(Generation $generation, ?SendingPause $pause): array
    {
        $isWaitingForPause = $pause !== null
            && $generation->status === GenerationStatus::Queued
            && $generation->provider_id === null;

        return [
            'reference' => $generation->reference,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'referenceImages' => $generation->reference_images,
            'status' => $generation->status,
            'isFinal' => $generation->status->isFinal(),
            'waitingLine' => match (true) {
                $isWaitingForPause => "Queued for {$pause->until->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE)}",
                $generation->status === GenerationStatus::Queued => 'Queued',
                default => null,
            },
            'waitingReason' => $isWaitingForPause ? $pause->reason : null,
            'estimate' => $generation->estimate,
            'price' => $generation->price,
            'imageUrl' => $generation->displayImageUrl(),
            'errorMessage' => $generation->error_message,
            'canBeCancelled' => $generation->canBeCancelled(),
        ];
    }
}
