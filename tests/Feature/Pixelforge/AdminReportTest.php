<?php

use App\Generations\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function usageResponse(string $date, string $cost): array
{
    return [
        'object' => 'usage',
        'data' => [['date' => $date, 'generations' => 1, 'cost_usd' => $cost]],
        'total' => ['cost_usd' => $cost],
    ];
}

it('is only available to operators', function () {
    $this->actingAs(User::factory()->create())->get('/admin/report')->assertForbidden();
});

it('reports spend, provider cost and profit per UTC completion day and reconciles with Pixelforge', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $completedAt = now()->utc()->startOfDay()->addHours(23);

    Generation::factory()->create([
        'status' => GenerationStatus::Succeeded,
        'provider_cost_nanos' => 169_080_000,
        'price_nanos' => 211_350_000,
        'completed_at' => $completedAt,
        'created_at' => $completedAt->subDay(),
    ]);
    Generation::factory()->create(['status' => GenerationStatus::Failed, 'provider_cost_nanos' => 0, 'price_nanos' => 0, 'completed_at' => $completedAt]);

    Http::fake([PIXELFORGE.'/usage*' => Http::response(usageResponse($completedAt->toDateString(), '0.169080000'))]);

    $this->actingAs($admin)
        ->get('/admin/report')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Report')
            ->where('report.totals.generations', 1)
            ->where('report.totals.charged', '0.211350000')
            ->where('report.totals.cost', '0.169080000')
            ->where('report.totals.profit', '0.042270000')
            ->where('report.days.0.date', $completedAt->toDateString())
            ->where('report.days.0.pixelforge_cost', '0.169080000')
            ->where('report.days.0.reconciled', true)
            ->has('report.users', 1)
            ->has('report.day_users', 1));
});

it('flags days where our records disagree with Pixelforge', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    Http::fake([PIXELFORGE.'/usage*' => Http::response(usageResponse(now()->toDateString(), '0.000005000'))]);

    $this->actingAs($admin)
        ->get('/admin/report')
        ->assertInertia(fn (Assert $page) => $page->where('report.days.0.reconciled', false));
});

it('treats a start date after the end date as a single day', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    Http::fake([PIXELFORGE.'/usage*' => Http::response(usageResponse(now()->toDateString(), '0.000000000'))]);

    $this->actingAs($admin)
        ->get('/admin/report?start='.now()->addYear()->toDateString())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('range.start', now()->toDateString())
            ->has('report.days', 1));
});
