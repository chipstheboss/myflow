<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Automation extends Model
{
    use BelongsToSeller;

    protected $fillable = ['template', 'rules', 'active', 'test_order_id'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'active' => 'boolean'];
    }

    public function testOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'test_order_id');
    }

    /** @return list<string> */
    public function actionsFor(string $event): array
    {
        return collect($this->rules)->where('when', $event)->flatMap(fn ($rule) => $rule['then'])->values()->all();
    }

    public function needsCourier(): bool
    {
        return collect($this->rules)->contains(fn ($rule) => in_array('create_parcel', $rule['then'], true));
    }
}
