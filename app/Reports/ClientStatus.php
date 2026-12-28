<?php

namespace App\Reports;

use App\Models\Seller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Where a client stands, in clear words for the admin. */
final readonly class ClientStatus
{
    private function __construct(public string $key, public string $tone, public string $icon, public ?int $step = null, public ?string $reason = null) {}

    /** What the status needs, read with the clients themselves: a list asks nothing more for each of them. */
    public static function select(Builder $query): void
    {
        $of = fn (string $table) => DB::table($table)->whereColumn("$table.seller_id", 'sellers.id');
        $chosen = $of('automations')->join('automation_versions', 'automation_versions.id', '=', 'automations.version_id')->whereNull('automations.deleted_at')
            ->whereNotNull('chosen_at')->whereRaw("automation_versions.definition::text LIKE '%create_parcel%'");

        $query->selectSub($of('connections')->where('kind', 'store')->whereNotNull('problem')->orderByDesc('id')->limit(1)->select('problem'), 'store_problem')
            ->selectSub($of('connections')->where('kind', 'courier')->whereNotNull('problem')->orderByDesc('id')->limit(1)->select('problem'), 'courier_problem')
            ->selectRaw('EXISTS ('.$of('connections')->where('kind', 'courier')->whereNotNull('verified_at')->whereRaw("problem IS DISTINCT FROM 'rejected'")->toRawSql().') AS has_courier')
            ->selectRaw('EXISTS ('.$chosen->toRawSql().') AS needs_courier')
            ->selectRaw('(EXISTS ('.$of('automations')->whereNull('deleted_at')->whereRaw('active')->toRawSql().') AND EXISTS ('
                .$of('orders')->whereRaw('NOT is_test')->whereNotNull('connection_id')->toRawSql().')) AS works');
    }

    /** @param Seller $client read with select() */
    public static function of(Seller $client): self
    {
        $blocked = fn (int $step, string $reason) => new self('stuck', 'bad', 'alert', $step, __("admin.status.reasons.$reason"));

        return match (true) {
            $client->blocked_at !== null => new self('blocked', 'bad', 'cross'),
            // The setup is optional: a shop that works without it is active.
            $client->setup_completed_at !== null, (bool) $client->works => new self('active', 'ok', 'check'),
            $client->store_problem !== null && $client->store_problem !== 'no_import' => $blocked(2, $client->store_problem),
            $client->courier_problem !== null => $blocked(3, $client->courier_problem),
            $client->setup_step === Seller::LAST_STEP && $client->needs_courier && ! $client->has_courier => $blocked(5, 'no_courier'),
            default => new self('setup', 'wait', 'clock'),
        };
    }

    public function label(): string
    {
        return __("admin.status.{$this->key}", ['step' => $this->step, 'reason' => $this->reason]);
    }
}
