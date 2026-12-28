<?php

namespace App\Livewire;

use App\Couriers\Couriers;
use App\Enums\ConnectionKind;
use App\Livewire\Concerns\SavesCourierAccess;
use App\Models\Connection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The top of Connexions: paste the key of the website, paste the key of the delivery company, save. Details stay on their own pages. */
class ConnectKeys extends Component
{
    use SavesCourierAccess;

    /** Orders are signed with it, so a short one could be guessed. */
    private const SITE_KEY = 16;

    /** The website's own key, emptied as soon as it is read. */
    public string $siteKey = '';

    /** The delivery company chosen in the list. */
    public string $company = '';

    /** The connection whose key is being replaced. */
    #[Locked]
    public ?int $changing = null;

    #[Locked]
    public string $news = '';

    public function mount(): void
    {
        $this->emptyAccess();
    }

    /** A key pasted before choosing the company stays. A key typed for one company is never kept for another. */
    public function updatingCompany(): void
    {
        if ($this->company !== '') {
            $this->emptyAccess();
        }
        $this->resetValidation();
    }

    /** The first website, or a new key for the one being changed. */
    public function saveSite(): void
    {
        $this->siteKey = trim($this->siteKey);
        $this->validate(['siteKey' => ['required', 'string', 'regex:/^\S+$/D', 'min:'.self::SITE_KEY, 'max:255']]);
        $key = $this->siteKey;
        // Emptied now, so the page never receives it back.
        $this->siteKey = '';

        if ($this->changing === null) {
            // Another tab may have added it: a key that works is replaced only when asked.
            abort_if($this->sites()->isNotEmpty(), 404);
            Connection::addStore('custom_site', $key);
        } else {
            $site = $this->mine($this->changing, ConnectionKind::Store);
            abort_unless($site->company === 'custom_site' && $site->hasAccess(), 404);
            $site->reconnect($key);
        }
        $this->finish(__('connections.quick.site.saved'));
    }

    public function saveCourier(Couriers $couriers): void
    {
        $company = $this->changing === null ? $this->company : $this->mine($this->changing, ConnectionKind::Courier)->company;
        $this->company = $company;
        $this->validate(['company' => ['required', 'string', 'in:'.implode(',', Couriers::codes())]]);
        $this->saveAccess($company, $couriers->find($company));
        $this->finish('');
        $this->reset('company');
    }

    public function change(int $connection): void
    {
        $this->mine($connection);
        $this->cancel();
        $this->changing = $connection;
    }

    public function cancel(): void
    {
        $this->finish('');
        $this->reset('siteKey', 'company');
        $this->emptyAccess();
        $this->resetValidation();
    }

    /** Called every two seconds while something is awaited. */
    public function look(): void
    {
        $this->couriers()->each(fn (Connection $one) => $this->giveUpSlowCheck($one));
    }

    public function render(Couriers $couriers)
    {
        $connected = $this->couriers();
        $company = $this->changing === null ? $this->company : (string) $connected->firstWhere('id', $this->changing)?->company;

        return view('livewire.connect-keys', [
            'stores' => Connection::stores()->filter->hasAccess(),
            'sites' => $this->sites(),
            'couriers' => $connected,
            'usual' => Auth::user()->fresh()->courier,
            'companies' => array_map(fn ($one) => $one->name().($one->isSimulated() ? ' ('.__('orders.test').')' : ''), array_diff_key($couriers->all(), $connected->keyBy('company')->all())),
            'courier' => in_array($company, Couriers::codes(), true) ? $couriers->find($company) : null,
            'waiting' => $connected->contains(fn (Connection $one) => $one->check_started_at !== null) || $this->sites()->contains(fn (Connection $one) => $one->verified_at === null),
        ]);
    }

    private function finish(string $news): void
    {
        $this->news = $news;
        $this->changing = null;
    }

    private function sites()
    {
        return Connection::stores()->filter(fn (Connection $one) => $one->hasAccess() && $one->company === 'custom_site')->values();
    }

    /** Disconnected ones are kept for their parcels, but no longer listed. */
    private function couriers()
    {
        return Connection::where('kind', ConnectionKind::Courier)->whereIn('company', Couriers::codes())->oldest('id')->get()->filter->hasAccess()->values();
    }

    /** Never another seller's: the model only finds the current one's. */
    private function mine(int $id, ?ConnectionKind $kind = null): Connection
    {
        return Connection::when($kind, fn ($query) => $query->where('kind', $kind))->whereIn('kind', [ConnectionKind::Store, ConnectionKind::Courier])->findOrFail($id);
    }
}
