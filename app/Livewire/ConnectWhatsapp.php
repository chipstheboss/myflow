<?php

namespace App\Livewire;

use App\Enums\ConnectionKind;
use App\Enums\ConnectionState;
use App\Jobs\CheckWhatsapp;
use App\Messaging\WhatsappTemplates;
use App\Models\Connection;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** The seller's own WhatsApp number: a guide for Meta's site, what to copy from it, then what WhatsApp thinks of their texts. */
#[Layout('components.layout', ['nav' => true])]
class ConnectWhatsapp extends Component
{
    private const FIELDS = ['number_id', 'account_id', 'secret', 'key', 'pin'];

    /** @var array<string, string> what the seller types, emptied as soon as it is read */
    public array $access = [];

    public bool $replacing = false;

    public function mount(): void
    {
        $this->emptyAccess();
    }

    private function emptyAccess(): void
    {
        $this->access = array_fill_keys(self::FIELDS, '');
    }

    public function check(): void
    {
        $connection = Connection::whatsapp();
        $saved = $connection->credentials ?? [];
        // Copied from a page, a number may bring spaces with it.
        $typed = collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => is_string($this->access[$field] ?? null) ? (string) preg_replace('/\s/u', '', $this->access[$field]) : ''])->all();
        $this->access = $typed;
        $required = fn (string $field) => isset($saved[$field]) ? 'nullable' : 'required';
        $this->validate([
            'access.number_id' => [$required('number_id'), 'string', 'regex:/^\d{5,30}$/D'],
            'access.account_id' => [$required('account_id'), 'string', 'regex:/^\d{5,30}$/D', 'different:access.number_id'],
            'access.secret' => [$required('secret'), 'string', 'max:255'],
            'access.key' => [$required('key'), 'string', 'max:1000'],
            'access.pin' => ['nullable', 'string', 'regex:/^\d{6}$/D'],
        ]);
        // Emptied now, so the page never receives it back.
        $this->emptyAccess();
        $this->replacing = false;

        $new = array_filter($typed, fn (string $value) => $value !== '');
        // Another application at Meta does not know our address yet. A corrected secret is still the same application.
        $otherApp = isset($new['secret'], $saved['secret']) && $new['secret'] !== $saved['secret'] && $connection->problem !== 'wa_secret';
        $this->startCheck($connection ?? new Connection(['kind' => ConnectionKind::Whatsapp, 'company' => 'whatsapp']), $new + $saved + ['check' => Str::random(40)], $otherApp);
    }

    /** The seller has just fixed something at Meta. */
    public function checkAgain(): void
    {
        $connection = Connection::whatsapp();
        abort_unless($connection?->hasAccess() ?? false, 404);
        $this->startCheck($connection, $connection->credentials);
    }

    /** @param array<string, string> $credentials */
    private function startCheck(Connection $connection, #[\SensitiveParameter] array $credentials, bool $otherApp = false): void
    {
        $connection->fill(['credentials' => $credentials, 'verified_at' => null, 'problem' => null, 'paused_until' => null, 'check_started_at' => now()]
            + ($otherApp ? ['listening_at' => null] : []))->save();
        CheckWhatsapp::dispatch($connection->seller_id, $connection->id);
    }

    /** Called while something is awaited: the check, or Meta's visit to our address. */
    public function look(): void
    {
        $connection = Connection::whatsapp();
        if ($connection?->check_started_at?->lt(now()->subSeconds(100))) {
            $connection->failed('unavailable');
        }
    }

    public function disconnect()
    {
        $connection = Connection::whatsapp() ?? abort(404);
        $connection->disconnect();
        session()->flash('success', __('whatsapp.disconnect.done'));

        return $this->redirectRoute('settings.connections');
    }

    public function render(WhatsappTemplates $templates)
    {
        $connection = Connection::whatsapp();
        $connection = $connection?->hasAccess() ? $connection : null;
        $checked = $connection?->verified_at !== null;

        return view('livewire.connect-whatsapp', [
            'connection' => $connection,
            'checked' => $checked,
            'ready' => $connection?->state() === ConnectionState::Connected,
            'texts' => $connection?->usable() ? $templates->texts($connection) : collect(),
        ])->title(__('whatsapp.title'));
    }
}
