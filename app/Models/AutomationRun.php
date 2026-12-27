<?php

namespace App\Models;

use App\Automations\Definition;
use App\Enums\OrderEventType;
use App\Enums\RunStatus;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationRun extends Model
{
    use BelongsToSeller;

    protected $fillable = ['automation_id', 'version_id', 'order_id', 'event_id', 'status', 'position', 'resume_at', 'busy_until', 'reason', 'log'];

    protected $attributes = ['position' => 0, 'resume_at' => null, 'busy_until' => null, 'reason' => null, 'log' => '[]'];

    protected function casts(): array
    {
        return ['status' => RunStatus::class, 'resume_at' => 'datetime', 'busy_until' => 'datetime', 'log' => 'array', 'position' => 'integer'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AutomationVersion::class);
    }

    /** Even deleted since: what it did stays true. */
    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class)->withTrashed();
    }

    public function definition(): Definition
    {
        return new Definition($this->version->definition);
    }

    public function startedBy(): OrderEventType
    {
        return $this->definition()->event();
    }

    /** What is left only makes sense while the customer has not answered. */
    public function isReminder(): bool
    {
        $lastQuestion = collect($this->definition()->steps())->take($this->position)->where('do', 'ask')->last();

        // After a question that waits, the next steps are what to do with the "yes".
        return $lastQuestion === null ? $this->startedBy() === OrderEventType::NoAnswer : ! $lastQuestion['wait_for_answer'];
    }

    public function note(string $result, ?int $step = null): void
    {
        $this->log = [...$this->log, ['step' => $step ?? $this->position + 1, 'result' => $result, 'at' => now()->toIso8601String()]];
    }
}
