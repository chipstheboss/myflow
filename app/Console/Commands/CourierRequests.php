<?php

namespace App\Console\Commands;

use App\Models\CourierRequest;
use Illuminate\Console\Command;

class CourierRequests extends Command
{
    protected $signature = 'couriers:requests';

    protected $description = 'Show the delivery companies asked by sellers, the most wanted first, without saying who asked';

    public function handle(): void
    {
        $this->table(['Company', 'Sellers', 'Last request'], CourierRequest::withoutGlobalScope('seller')
            ->selectRaw('min(name) as name, count(*) as sellers, max(created_at)::date as last')->groupBy('name_key')
            ->orderByDesc('sellers')->orderBy('name')->get()->map(fn ($row) => [$row->name, $row->sellers, $row->last])->all());
    }
}
