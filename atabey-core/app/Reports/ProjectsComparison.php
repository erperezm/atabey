<?php

namespace App\Reports;

use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Permissions;
use App\Stats\FinanceFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * The projects of a user side by side (ATB-12.4): sales, cost, profit and margin of a date range,
 * what the stock is worth and what is owed to and by the business today, in pesos. Only the active
 * projects where the user may see reports are included. Each project is measured on its own, inside
 * its own context, so nothing is shared between them.
 */
final class ProjectsComparison
{
    public function __construct(
        private readonly CurrentProject $current,
        private readonly ProductProfitability $products,
        private readonly InventoryValuation $inventory,
        private readonly FinanceFigures $finance,
    ) {}

    /**
     * @return list<array{project: array{id: int, name: string}, sales: string, cost: string, profit: string, margin: string|null, inventory_value: string, receivable: string, payable: string}>
     */
    public function for(User $user, ?string $from = null, ?string $to = null): array
    {
        $rows = [];
        $today = Carbon::now(config('app.timezone'))->startOfDay();

        $projects = $user->projects()->active()->orderBy('projects.name')->get();
        foreach ($projects as $project) {
            $role = $project->roleOf($user);
            if ($role === null || ! Permissions::allows($role, 'reports.view')) {
                continue;
            }
            $rows[] = $this->current->runAs($project, fn (): array => $this->figures($project, $from, $to, $today));
        }

        return $rows;
    }

    /**
     * @return array{project: array{id: int, name: string}, sales: string, cost: string, profit: string, margin: string|null, inventory_value: string, receivable: string, payable: string}
     */
    private function figures(Project $project, ?string $from, ?string $to, Carbon $today): array
    {
        $sales = BigDecimal::zero();
        $cost = BigDecimal::zero();
        foreach ($this->products->between($from, $to) as $row) {
            $sales = $sales->plus($row['sales']);
            $cost = $cost->plus($row['cost']);
        }
        $profit = $sales->minus($cost);

        $receivable = BigDecimal::zero();
        foreach ($this->finance->receivables($today) as $row) {
            $receivable = $receivable->plus($row['balance']);
        }
        $payable = BigDecimal::zero();
        foreach ($this->finance->payables($today) as $row) {
            $payable = $payable->plus($row['balance']);
        }

        return [
            'project' => ['id' => $project->id, 'name' => $project->name],
            'sales' => (string) $sales->toScale(2, RoundingMode::HalfUp),
            'cost' => (string) $cost->toScale(2, RoundingMode::HalfUp),
            'profit' => (string) $profit->toScale(2, RoundingMode::HalfUp),
            // Percent of the sales; empty when nothing was sold.
            'margin' => $sales->isZero() ? null : (string) $profit->multipliedBy(100)->dividedBy($sales, 2, RoundingMode::HalfUp),
            'inventory_value' => $this->inventory->for()['total'],
            'receivable' => (string) $receivable->toScale(2, RoundingMode::HalfUp),
            'payable' => (string) $payable->toScale(2, RoundingMode::HalfUp),
        ];
    }
}
