<?php

use App\Expenses\DefaultExpenseCategories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The account an expense category posts to (ATB-16.2, ATB-16.3); empty means general expenses.
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->after('name')->constrained()->restrictOnDelete();
        });

        // The usual categories of existing projects point at their usual account, in both languages.
        // Plain queries on purpose: a migration must not depend on code that changes later.
        $codes = DefaultExpenseCategories::ACCOUNT_CODES;
        foreach (['en', 'es'] as $locale) {
            /** @var list<string> $names */
            $names = trans('expenses.default_categories', [], $locale);
            foreach ($names as $i => $name) {
                $rows = DB::table('expense_categories')->where('name', $name)->whereNull('account_id')->get(['id', 'project_id']);
                foreach ($rows as $row) {
                    $account = DB::table('accounts')->where('project_id', $row->project_id)->where('code', $codes[$i])->value('id');
                    if ($account !== null) {
                        DB::table('expense_categories')->where('id', $row->id)->update(['account_id' => $account]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('account_id');
        });
    }
};
