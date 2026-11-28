<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AdminReportRequest extends FormRequest
{
    public const int DefaultDays = 30;

    public const int MaxDays = 92;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d', 'before_or_equal:to'],
            'to' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'from.required' => 'Choose a start date.',
            'from.date_format' => 'Use a valid start date (YYYY-MM-DD).',
            'from.before_or_equal' => 'The start date must be on or before the end date.',
            'to.required' => 'Choose an end date.',
            'to.date_format' => 'Use a valid end date (YYYY-MM-DD).',
            'to.before_or_equal' => 'The end date cannot be after today (UTC).',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->from()->diffInDays($this->to()) >= self::MaxDays) {
                    $validator->errors()->add('from', 'The date range can be at most '.self::MaxDays.' days.');
                }
            },
        ];
    }

    public function from(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->string('from')->toString(), 'UTC')->startOfDay();
    }

    public function to(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->string('to')->toString(), 'UTC')->startOfDay();
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing([
            'from' => today('UTC')->subDays(self::DefaultDays - 1)->toDateString(),
            'to' => today('UTC')->toDateString(),
        ]);
    }
}
