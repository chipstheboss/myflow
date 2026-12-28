<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('connection_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('run_id')->nullable()->constrained('automation_runs')->cascadeOnDelete();
            $table->foreignId('parcel_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('reason', 30);
            $table->string('key', 100);
            $table->unsignedInteger('attempts')->nullable()->comment('Null: nobody counted them');
            $table->boolean('is_test')->default(false);
            $table->timestamp('happened_at');
            $table->timestamp('last_at');
            $table->timestamp('retried_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->comment('Null: it was solved alone')->constrained('admins')->nullOnDelete();
            $table->index(['resolved_at', 'last_at']);
            $table->index(['seller_id', 'last_at']);
            $table->index('order_id');
            $table->index('run_id');
        });
        // The same problem has one open line.
        DB::statement('CREATE UNIQUE INDEX incidents_one_open ON incidents (seller_id, key) WHERE resolved_at IS NULL');

        Schema::create('admin_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('incident_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->timestamp('created_at');
        });

        $this->copyOpenProblems();
    }

    /** What already waits for someone today. Nobody counted the tries, so none is invented. */
    public function copyOpenProblems(): void
    {
        $add = fn (array $row) => DB::table('incidents')->insertOrIgnore($row + ['order_id' => null, 'connection_id' => null, 'run_id' => null, 'parcel_id' => null, 'attempts' => null]);

        $reasons = [
            'message_failed' => 'unknown', 'message_uncertain' => 'uncertain', 'phone_unclear' => 'phone_unclear', 'parcel_failed' => 'unknown', 'parcel_uncertain' => 'uncertain', 'parcel_refused' => 'refused',
            'not_confirmed' => 'not_confirmed', 'address_incomplete' => 'address_incomplete', 'other_currency' => 'other_currency',
            'city_unknown' => 'city_unknown', 'city_unclear' => 'city_unclear', 'courier_missing' => 'courier_missing', 'courier_rejected' => 'courier_rejected',
        ];
        $alerts = DB::table('alerts')->join('orders', 'orders.id', '=', 'alerts.order_id')->whereNull('alerts.done_at')->whereNotNull('orders.connection_id')
            ->whereIn('alerts.key', array_map(fn ($problem) => "problem:$problem", array_keys($reasons)))
            ->orderBy('alerts.id')->get(['alerts.*', 'orders.is_test as fake']);
        foreach ($alerts as $alert) {
            $problem = substr($alert->key, strlen('problem:'));
            $row = ['seller_id' => $alert->seller_id, 'order_id' => $alert->order_id, 'reason' => $reasons[$problem], 'is_test' => $alert->fake, 'happened_at' => $alert->created_at, 'last_at' => $alert->updated_at];
            if ($problem === 'message_uncertain') {
                foreach (DB::table('messages')->where(['order_id' => $alert->order_id, 'status' => 'uncertain'])->get() as $message) {
                    $add($row + ['type' => 'message', 'run_id' => $message->run_id, 'key' => "message:{$message->run_id}:{$message->position}"]);
                }

                continue;
            }
            $run = DB::table('automation_runs')->where('order_id', $alert->order_id)
                ->where(fn ($query) => str_ends_with($problem, '_failed') ? $query->where('status', 'failed') : $query->whereIn('status', ['blocked', 'stopped'])->where('reason', $reasons[$problem]))
                ->orderByDesc('id')->first();
            // A phone or a city to check, but no step was stopped by it.
            if ($run === null) {
                continue;
            }
            $isMessage = in_array($problem, ['message_failed', 'phone_unclear'], true);
            $add($row + ['type' => $isMessage ? 'message' : 'parcel', 'run_id' => $run->id, 'key' => $isMessage ? "message:{$run->id}:{$run->position}" : "parcel:{$alert->order_id}"]);
        }

        $connections = DB::table('connections')->where(fn ($query) => $query->whereNotNull('problem')->orWhereNotNull('send_problem'))->orderBy('id')->get();
        foreach ($connections as $one) {
            $row = ['seller_id' => $one->seller_id, 'connection_id' => $one->id, 'is_test' => $one->simulated, 'happened_at' => $one->updated_at, 'last_at' => $one->updated_at];
            if (in_array($one->problem, ['bad_order', 'no_import'], true)) {
                $add($row + ['type' => 'order', 'reason' => $one->problem, 'key' => ($one->problem === 'bad_order' ? 'orders' : 'import').":{$one->id}"]);
            } elseif ($one->problem !== null && $one->problem !== 'no_order' && $one->verified_at !== null) {
                $add($row + ['type' => 'connection', 'reason' => $one->problem, 'key' => "connection:{$one->id}"]);
            }
            if ($one->send_problem !== null) {
                $add($row + ['type' => 'delivery_status', 'reason' => $one->send_problem, 'key' => "notices:{$one->id}"]);
            }
        }
    }

    public function down(): void
    {
        Schema::drop('admin_actions');
        Schema::drop('incidents');
    }
};
