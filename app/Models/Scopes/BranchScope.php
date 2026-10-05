<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits branch-owned records (sales, stock, expenses...) to the signed-in user's branch.
 * Records without a branch (head-office records) stay visible to everyone.
 */
class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = auth()->user();

        if (! $user || ! tenancy()->initialized || ! method_exists($user, 'seesAllBranches') || $user->seesAllBranches()) {
            return;
        }

        $column = $model->qualifyColumn('branch_id');

        $builder->where(fn (Builder $query) => $query->where($column, $user->branch_id)->orWhereNull($column));
    }
}
