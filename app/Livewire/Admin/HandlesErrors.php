<?php

namespace App\Livewire\Admin;

use App\Models\Incident;
use App\Services\IncidentRetry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/** The two buttons of an error, on every page that lists some. */
trait HandlesErrors
{
    #[Locked]
    public string $news = '';

    #[Locked]
    public bool $bad = false;

    public function retry(int $id, IncidentRetry $retry): void
    {
        $this->say($retry->retry($id));
    }

    public function resolve(int $id, IncidentRetry $retry): void
    {
        $this->say($retry->resolve($id));
    }

    private function say(string $result): void
    {
        $this->bad = ! in_array($result, ['retried', 'resolved'], true);
        $this->news = __("admin.errors.news.$result");
        $this->dispatch('focus-on', on: 'news');
    }

    /** No seller is logged in here, so what belongs to an error is read without their filter. */
    private function errors(): Builder
    {
        $all = fn ($query) => $query->withoutGlobalScope('seller');

        return Incident::everywhere()->with([
            'seller:id,name,shop_name', 'source' => $all, 'run' => $all, 'run.version' => $all,
            'order' => $all,
        ])->latest('last_at')->latest('id');
    }

    /**
     * @param  Collection<int, Incident>  $incidents
     * @return array<int, string> for each error: "retry", "busy" or "none"
     */
    private function choices(Collection $incidents): array
    {
        $retry = app(IncidentRetry::class);

        return $incidents->mapWithKeys(fn (Incident $one) => [$one->id => match (true) {
            $retry->busy($one) => 'busy',
            $retry->offers($one) => 'retry',
            default => 'none',
        }])->all();
    }
}
