<?php

namespace App\Reports;

use App\Billing\Nanodollars;
use App\Generations\GenerationStatus;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

class ProfitReport
{
    public const MAX_DAYS = 92;

    public function __construct(private readonly PixelforgeClient $client) {}

    /** @return array<string, mixed> */
    public function build(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $reported = $this->providerCostsByDay($start, $end);

        return [
            'days' => $this->days($start, $end, $reported),
            'users' => $this->users($start, $end),
            'day_users' => $this->dayUsers($start, $end),
            'totals' => $this->amounts($this->billed($start, $end)->first()),
            'pixelforge_available' => $reported !== null,
        ];
    }

    /**
     * @param  Collection<string, int>|null  $reported
     * @return list<array<string, mixed>>
     */
    private function days(CarbonImmutable $start, CarbonImmutable $end, ?Collection $reported): array
    {
        $ours = $this->billed($start, $end)
            ->selectRaw('date(completed_at) as day')
            ->groupBy('day')
            ->get()
            ->keyBy(fn (stdClass $row) => (string) $row->day);

        $days = [];

        for ($date = $end; $date->gte($start); $date = $date->subDay()) {
            $day = $date->toDateString();
            $row = $ours->get($day);
            $reportedCost = $reported?->get($day, 0);

            $days[] = [
                'date' => $day,
                ...$this->amounts($row),
                'pixelforge_cost' => $reportedCost === null ? null : Nanodollars::toDecimal($reportedCost),
                'reconciled' => $reportedCost === null ? null : $reportedCost === (int) ($row->cost ?? 0),
            ];
        }

        return $days;
    }

    /** @return array<int, array<string, mixed>> */
    private function users(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return $this->billed($start, $end)
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->addSelect(['users.id as user_id', 'users.name', 'users.email'])
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('charged')
            ->get()
            ->map(fn (stdClass $row) => [
                'user' => ['user_id' => $row->user_id, 'name' => $row->name, 'email' => $row->email],
                ...$this->amounts($row),
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function dayUsers(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return $this->billed($start, $end)
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->selectRaw('date(completed_at) as day')
            ->addSelect(['users.id as user_id', 'users.name'])
            ->groupBy('day', 'users.id', 'users.name')
            ->orderByDesc('day')
            ->orderByDesc('charged')
            ->get()
            ->map(fn (stdClass $row) => [
                'date' => (string) $row->day,
                'user' => ['user_id' => $row->user_id, 'name' => $row->name],
                ...$this->amounts($row),
            ])
            ->values()
            ->all();
    }

    private function billed(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return DB::table('generations')
            ->where('status', GenerationStatus::Succeeded->value)
            ->where('completed_at', '>=', $start->startOfDay())
            ->where('completed_at', '<', $end->addDay()->startOfDay())
            ->selectRaw('count(*) as generations, coalesce(sum(price_nanos), 0) as charged, coalesce(sum(provider_cost_nanos), 0) as cost');
    }

    /** @return array{generations: int, charged: string, cost: string, profit: string} */
    private function amounts(?stdClass $row): array
    {
        $charged = (int) ($row->charged ?? 0);
        $cost = (int) ($row->cost ?? 0);

        return [
            'generations' => (int) ($row->generations ?? 0),
            'charged' => Nanodollars::toDecimal($charged),
            'cost' => Nanodollars::toDecimal($cost),
            'profit' => Nanodollars::toDecimal($charged - $cost),
        ];
    }

    /** @return Collection<string, int>|null */
    private function providerCostsByDay(CarbonImmutable $start, CarbonImmutable $end): ?Collection
    {
        try {
            $usage = Cache::remember(
                "pixelforge.usage.{$start->toDateString()}.{$end->toDateString()}",
                60,
                fn () => $this->client->usage($start, $end),
            );
        } catch (PixelforgeException|ConnectionException) {
            return null;
        }

        /** @var list<array{date: string, cost_usd: string}> $data */
        $data = $usage['data'];

        return collect($data)
            ->mapWithKeys(fn (array $day) => [(string) $day['date'] => Nanodollars::fromDecimal($day['cost_usd'])]);
    }
}
