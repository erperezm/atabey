<?php

namespace App\Projects;

/**
 * The permissions of Atabey and the lowest project role that has each one (ATB-2.4, ADR 0012).
 *
 * Roles are cumulative: an operator may do everything a viewer may, an admin everything an
 * operator may. This class is the single place that says who can do what; the database copy
 * (spatie/laravel-permission) is derived from it by {@see PermissionSync}.
 *
 * - **Module actions** are `<module>.<action>`. A module story only adds its name to
 *   `config('atabey.modules')`; it gets every standard action, and the role matrix test covers it at once.
 * - **Fine-grained permissions** guard things that are not an action on a module: seeing costs,
 *   giving discounts, each statistics category, managing members.
 *
 * "Operator edits only what they created while it is a draft" is not a role question but an
 * ownership one: modules enforce it in their Laravel Policy on top of `<module>.update`.
 */
final class Permissions
{
    /** Standard action => lowest role that may do it. */
    public const ACTIONS = [
        'view' => ProjectRole::Viewer,
        'create' => ProjectRole::Operator,
        'update' => ProjectRole::Operator,   // for an operator only their own drafts (module policy)
        'void' => ProjectRole::Operator,     // anular: with a reason, never deletes
        'delete' => ProjectRole::Admin,
        'correct' => ProjectRole::Admin,     // correct confirmed documents (ATB-9.5)
    ];

    /** Fine-grained permission => lowest role that has it. */
    public const FINE = [
        'cost.view' => ProjectRole::Operator,
        'discount.give' => ProjectRole::Operator,
        'stats.sales.view' => ProjectRole::Viewer,
        'stats.purchases.view' => ProjectRole::Viewer,
        'stats.inventory.view' => ProjectRole::Viewer,
        'stats.finance.view' => ProjectRole::Admin,
        'reports.view' => ProjectRole::Admin,      // profitability and valuation reports (ATB-12.1, ATB-12.2)
        'members.manage' => ProjectRole::Admin,
        'settings.manage' => ProjectRole::Admin,
        'exchange_rate.set' => ProjectRole::Admin,
        'audit.view' => ProjectRole::Admin,
        'stock.view' => ProjectRole::Viewer,       // see what there is and where (ATB-7.2)
        'stock.transfer' => ProjectRole::Operator, // move stock between locations of a warehouse (ATB-7.3)
        'stock.shrink' => ProjectRole::Operator,   // write off goods as shrinkage (ATB-7.4)
        'stock.delete' => ProjectRole::Admin,      // delete voided transfers and write-offs after review (ATB-9.2)
        'stock.count' => ProjectRole::Admin,       // count the stock and adjust the differences (ATB-7.6)
        'warehouses.manage' => ProjectRole::Admin, // define the warehouses of the project (ATB-7.1)
        'locations.manage' => ProjectRole::Admin,  // define where in the warehouse batches are kept (ATB-7.1)
        'accounts.view' => ProjectRole::Admin,     // read the chart of accounts and the books (ATB-16.1)
        'accounts.manage' => ProjectRole::Admin,   // add, rename and switch off accounts (ATB-16.1)
        'recurring_expenses.manage' => ProjectRole::Admin, // keep the monthly expenses that become drafts by themselves (ATB-5.9)
        'printers.manage' => ProjectRole::Admin,   // pair, rename and revoke print agents (ATB-13.13)
    ];

    /**
     * Business modules that follow the standard actions (`config('atabey.modules')`).
     *
     * @return list<string>
     */
    public static function modules(): array
    {
        return array_values(config('atabey.modules', []));
    }

    /**
     * Every permission with its lowest role.
     *
     * @return array<string, ProjectRole>
     */
    public static function all(): array
    {
        $all = self::FINE;

        foreach (self::modules() as $module) {
            foreach (self::ACTIONS as $action => $role) {
                $all["{$module}.{$action}"] = $role;
            }
        }

        return $all;
    }

    /**
     * The permissions a role has: those whose lowest role is this one or lower.
     *
     * @return list<string>
     */
    public static function for(ProjectRole $role): array
    {
        return array_keys(array_filter(
            self::all(),
            fn (ProjectRole $lowest): bool => self::rank($role) >= self::rank($lowest),
        ));
    }

    /** Whether a role has a permission. Unknown permissions are denied to everyone. */
    public static function allows(ProjectRole $role, string $permission): bool
    {
        $lowest = self::all()[$permission] ?? null;

        return $lowest !== null && self::rank($role) >= self::rank($lowest);
    }

    private static function rank(ProjectRole $role): int
    {
        return match ($role) {
            ProjectRole::Viewer => 1,
            ProjectRole::Operator => 2,
            ProjectRole::Admin => 3,
        };
    }
}
