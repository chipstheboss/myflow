<?php

namespace App\Models\Concerns;

use App\Models\Seller;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Without a known seller, nothing is found and nothing can be created. */
trait BelongsToSeller
{
    public static function bootBelongsToSeller(): void
    {
        static::addGlobalScope('seller', function (Builder $query) {
            $id = app(Tenant::class)->id();
            $column = $query->getModel()->qualifyColumn('seller_id');
            $id === null ? $query->whereRaw('1 = 0') : $query->where($column, $id);
        });

        static::creating(function ($model) {
            $model->seller_id = app(Tenant::class)->id()
                ?? throw new LogicException('No seller for '.$model::class);
        });
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
