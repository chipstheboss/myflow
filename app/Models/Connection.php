<?php

namespace App\Models;

use App\Enums\ConnectionKind;
use App\Enums\ConnectionState;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Connection extends Model
{
    use BelongsToSeller, HasUlids;

    protected $fillable = ['kind', 'credentials', 'check_started_at', 'verified_at', 'simulated', 'problem'];

    protected $hidden = ['credentials'];

    protected $attributes = ['check_started_at' => null, 'verified_at' => null, 'problem' => null, 'simulated' => false];

    public $incrementing = true;

    protected $keyType = 'int';

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'kind' => ConnectionKind::class,
            'credentials' => 'encrypted:array',
            'check_started_at' => 'datetime',
            'verified_at' => 'datetime',
            'simulated' => 'boolean',
        ];
    }

    public static function ofKind(ConnectionKind $kind): ?self
    {
        return self::where('kind', $kind)->first();
    }

    public function state(): ConnectionState
    {
        return match (true) {
            $this->problem !== null => ConnectionState::Problem,
            $this->verified_at !== null => ConnectionState::Connected,
            default => ConnectionState::None,
        };
    }

    public function succeeded(bool $simulated = false): void
    {
        $this->write(['verified_at' => now(), 'problem' => null, 'check_started_at' => null, 'simulated' => $simulated]);
    }

    public function failed(string $problem): void
    {
        $this->write(['problem' => $problem, 'check_started_at' => null]);
    }

    /**
     * Writes every value, even those this copy believes unchanged: a check may have started since it was read.
     *
     * @param  array<string, mixed>  $values
     */
    private function write(array $values): void
    {
        self::whereKey($this->id)->update($values);
        $this->refresh();
    }

    /**
     * Wait for a test order. One conditional query, because the order can arrive
     * at the same moment and its success must not be overwritten.
     */
    public function startCheck(): void
    {
        self::whereKey($this->id)
            ->where(fn ($query) => $query->whereNull('verified_at')->orWhereNotNull('problem'))
            ->update(['check_started_at' => now(), 'verified_at' => null, 'problem' => null]);
    }

    public function giveUpCheck(): void
    {
        self::whereKey($this->id)
            ->where('check_started_at', '<', now()->subSeconds(config('myflow.store_check_seconds')))
            ->update(['check_started_at' => null, 'problem' => 'no_order']);
    }

    /** Enough to recognise a key, never enough to use it. */
    public function maskedKey(): string
    {
        $key = (string) ($this->credentials['key'] ?? '');

        return '••••••••'.(strlen($key) >= 16 ? substr($key, -4) : '');
    }
}
