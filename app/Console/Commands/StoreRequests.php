<?php

namespace App\Console\Commands;

use App\Models\StoreRequest;
use Illuminate\Console\Command;

class StoreRequests extends Command
{
    protected $signature = 'stores:requests';

    protected $description = 'Show the platforms asked by sellers, the most wanted first, without saying who asked';

    public function handle(): void
    {
        $this->table(['Platform', 'Sellers', 'Last request'], StoreRequest::withoutGlobalScope('seller')
            ->selectRaw('min(name) as name, count(*) as sellers, max(created_at)::date as last')->groupBy('name_key')
            ->orderByDesc('sellers')->orderBy('name')->get()->map(fn ($row) => [$row->name, $row->sellers, $row->last])->all());
    }
}
