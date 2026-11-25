<?php

namespace App\Http\Requests;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerationRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['nullable', Rule::enum(GenerationSize::class)],
            'quality' => ['nullable', Rule::enum(GenerationQuality::class)],
            'reference_images' => ['nullable', 'list', 'max:4'],
            'reference_images.*' => ['required', 'url:http,https'],
        ];
    }

    public function prompt(): string
    {
        return $this->string('prompt')->toString();
    }

    public function size(): GenerationSize
    {
        return $this->enum('size', GenerationSize::class) ?? GenerationSize::Default;
    }

    public function quality(): GenerationQuality
    {
        return $this->enum('quality', GenerationQuality::class) ?? GenerationQuality::Default;
    }

    /** @return list<string> */
    public function referenceImages(): array
    {
        return $this->validated('reference_images') ?? [];
    }
}
