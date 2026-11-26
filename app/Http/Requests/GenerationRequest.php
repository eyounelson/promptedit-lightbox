<?php

namespace App\Http\Requests;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerationRequest extends FormRequest
{
    public const int MaxPromptLength = 4_000;

    public const int MaxReferenceImages = 4;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:'.self::MaxPromptLength],
            'size' => ['nullable', Rule::enum(GenerationSize::class)],
            'quality' => ['nullable', Rule::enum(GenerationQuality::class)],
            'reference_images' => ['nullable', 'list', 'max:'.self::MaxReferenceImages],
            'reference_images.*' => ['required', 'url:http,https'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'reference_images' => 'reference images',
            'reference_images.*' => 'reference image URL',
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
