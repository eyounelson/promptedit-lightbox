<?php

namespace App\Policies;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class GenerationPolicy
{
    public function cancel(User $user, Generation $generation): Response
    {
        return $user->id === $generation->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
