<?php

namespace App\Actions\Generation;

use App\Models\Generation;

class CancelGenerationAction
{
    public function execute(Generation $generation): bool
    {
        $lockedGeneration = Generation::query()
            ->lockForUpdate()
            ->findOrFail($generation->id);

        if (! $lockedGeneration->canBeCancelled()) {
            return false;
        }

        $lockedGeneration->markAsFailed('cancelled', 'You cancelled this generation.');

        return true;
    }
}
