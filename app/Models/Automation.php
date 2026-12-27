<?php

namespace App\Models;

use App\Automations\Definition;
use App\Automations\Draft;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Automation extends Model
{
    use BelongsToSeller, SoftDeletes;

    protected $fillable = ['template', 'name', 'draft', 'active', 'activated_at', 'chosen_at', 'test_order_id'];

    protected $attributes = ['active' => false, 'version_id' => null, 'template' => null, 'name' => null, 'draft' => null];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'draft' => 'array', 'activated_at' => 'datetime', 'chosen_at' => 'datetime'];
    }

    /**
     * Save a new version. Runs already started keep theirs.
     *
     * @param  array<string, mixed>  $definition
     *
     * @throws ValidationException
     */
    public function publish(array $definition): AutomationVersion
    {
        $definition = Definition::validate($definition);

        return DB::transaction(function () use ($definition) {
            self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $version = AutomationVersion::create([
                'automation_id' => $this->id,
                'number' => 1 + (int) AutomationVersion::where('automation_id', $this->id)->max('number'),
                'definition' => $definition,
            ]);
            $this->version_id = $version->id;
            $this->save();
            $this->unsetRelation('version');

            return $version;
        });
    }

    /**
     * What the seller sees in the editor, ready to be tested. The version that runs does not change.
     *
     * @throws ValidationException
     */
    public function versionToTest(): AutomationVersion
    {
        $definition = Definition::validate(Draft::definition($this->currentDraft()));

        return AutomationVersion::where('automation_id', $this->id)->latest('id')->get()->first(fn ($version) => $version->definition == $definition)
            ?? AutomationVersion::create(['automation_id' => $this->id, 'number' => null, 'definition' => $definition]);
    }

    /** Ready-made ones keep our name until the seller changes something. */
    public function title(): string
    {
        return $this->name ?? __("automations.{$this->template}.name");
    }

    /** @return array<string, mixed> what the seller is writing, or what runs if nothing was changed */
    public function currentDraft(): array
    {
        return $this->draft ?? ($this->version === null ? Draft::EMPTY : Draft::from($this->version->definition));
    }

    /** @param array<string, mixed> $draft */
    public function saveDraft(array $draft): void
    {
        // Back to what already runs: nothing left to apply.
        $this->update(['draft' => $this->version !== null && $this->version->definition == Draft::definition($draft) ? null : $draft]);
    }

    /** Started runs finish. The guided setup can offer the same ready-made automation again. */
    public function remove(): void
    {
        DB::transaction(function () {
            $this->update(['active' => false, 'name' => $this->title(), 'template' => null, 'chosen_at' => null, 'draft' => null]);
            $this->delete();
        });
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AutomationVersion::class);
    }

    public function testOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'test_order_id');
    }

    public function definition(): Definition
    {
        return new Definition($this->version->definition);
    }
}
