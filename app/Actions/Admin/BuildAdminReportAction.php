<?php

namespace App\Actions\Admin;

use App\Data\Generation\ProviderCostsData;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use stdClass;

class BuildAdminReportAction
{
    /** @return array{days: array<int, array<string, mixed>>, users: array<int, array<string, mixed>>, totals: array<string, mixed>} */
    public function execute(CarbonImmutable $from, CarbonImmutable $to, ?ProviderCostsData $providerCosts): array
    {
        $ourDays = $this->successfulGenerations($from, $to)
            ->selectRaw('DATE(generations.completed_at) AS day, COUNT(*) AS generations, SUM(generations.price) AS paid, SUM(generations.provider_cost) AS provider_cost')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $userDays = $this->successfulGenerations($from, $to)
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->selectRaw('DATE(generations.completed_at) AS day, users.email, COUNT(*) AS generations, SUM(generations.price) AS paid, SUM(generations.provider_cost) AS provider_cost')
            ->groupBy('day', 'users.id', 'users.email')
            ->orderBy('day')
            ->orderBy('users.email')
            ->get();

        $providerDays = collect($providerCosts->daily ?? [])->reject(fn (Money $cost): bool => $cost->isZero());

        $days = $ourDays->keys()
            ->merge($providerDays->keys())
            ->unique()
            ->sort()
            ->map(fn (int|string $day): array => $this->compare(
                [...$this->figures($ourDays->get($day)), 'day' => (string) $day],
                $providerCosts === null ? null : ($providerCosts->daily[$day] ?? Money::zero()),
            ))
            ->values()
            ->all();

        $totals = $this->figures((object) [
            'generations' => $ourDays->sum('generations'),
            'paid' => $ourDays->sum('paid'),
            'provider_cost' => $ourDays->sum('provider_cost'),
        ]);

        return [
            'days' => $days,
            'users' => $userDays->map(fn (stdClass $row): array => [...$this->figures($row), 'day' => $row->day, 'email' => $row->email])->all(),
            'totals' => $this->compare($totals, $providerCosts?->total),
        ];
    }

    private function successfulGenerations(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Generation::query()
            ->toBase()
            ->where('generations.status', GenerationStatus::Successful)
            ->where('generations.completed_at', '>=', $from->startOfDay())
            ->where('generations.completed_at', '<', $to->addDay()->startOfDay());
    }

    /** @return array{generations: int, paid: Money, providerCost: Money, profit: Money} */
    private function figures(?stdClass $row): array
    {
        $paid = Money::fromNanodollars((int) ($row->paid ?? 0));
        $providerCost = Money::fromNanodollars((int) ($row->provider_cost ?? 0));

        return [
            'generations' => (int) ($row->generations ?? 0),
            'paid' => $paid,
            'providerCost' => $providerCost,
            'profit' => $paid->minus($providerCost),
        ];
    }

    /**
     * @param  array{providerCost: Money}  $figures
     * @return array<string, mixed>
     */
    private function compare(array $figures, ?Money $pixelforgeCost): array
    {
        return [
            ...$figures,
            'pixelforgeCost' => $pixelforgeCost,
            'matches' => $pixelforgeCost?->equals($figures['providerCost']),
        ];
    }
}
