<?php

namespace App\Livewire\Admin;

use App\Enums\IncidentType;
use App\Models\Incident;
use App\Models\Seller;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** What goes wrong in every shop. The filters are in the address, so a client's page can link to theirs. */
#[Layout('components.layout', ['nav' => 'admin', 'wide' => true])]
class Errors extends Component
{
    use HandlesErrors, WithPagination;

    public const PER_PAGE = 20;

    /** In days. "1" is today. */
    public const PERIODS = ['1', '7', '30'];

    private const FILTERS = ['boutique', 'type', 'periode', 'etat'];

    #[Url(except: '')]
    public string $boutique = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $periode = '';

    /** Empty: unresolved. "resolues" or "toutes" otherwise. */
    #[Url(except: '')]
    public string $etat = '';

    public function boot(): void
    {
        abort_unless(Auth::guard('admin')->check(), 403);
    }

    public function updated(): void
    {
        $this->news = '';
        $this->resetPage();
    }

    public function clear(): void
    {
        $this->reset('news', ...self::FILTERS);
        $this->resetPage();
    }

    public function render()
    {
        $errors = $this->filtered()->paginate(self::PER_PAGE);
        // The last error of the last page has just left the list.
        if ($errors->isEmpty() && $errors->currentPage() > 1) {
            $this->setPage($errors->lastPage());
            $errors = $this->filtered()->paginate(self::PER_PAGE);
        }

        return view('livewire.admin.errors', [
            'incidents' => $errors, 'choices' => $this->choices($errors->getCollection()),
            'filtered' => array_filter(self::FILTERS, fn ($filter) => $this->$filter !== '') !== [],
            'shops' => Seller::whereIn('id', Incident::everywhere()->select('seller_id'))->orderBy('shop_name')->orderBy('id')->get(['id', 'name', 'shop_name'])
                ->mapWithKeys(fn (Seller $one) => [$one->id => $one->shop_name ?: __('admin.clients.no_shop').", {$one->name}"])->all(),
            'types' => collect(IncidentType::cases())->mapWithKeys(fn (IncidentType $type) => [$type->value => $type->label()])->all(),
        ])->title(__('admin.errors.title'));
    }

    private function filtered()
    {
        return $this->errors()
            ->when($this->etat === '', fn ($query) => $query->open())
            ->when($this->etat === 'resolues', fn ($query) => $query->whereNotNull('resolved_at'))
            ->when($this->boutique !== '', fn ($query) => $query->where('seller_id', ctype_digit($this->boutique) ? substr($this->boutique, 0, 18) : 0))
            ->when($this->type !== '', fn ($query) => $query->where('type', IncidentType::tryFrom($this->type)?->value ?? ''))
            ->when(in_array($this->periode, self::PERIODS, true), fn ($query) => $query
                ->where('last_at', '>=', now(config('myflow.timezone'))->startOfDay()->subDays((int) $this->periode - 1)->utc()));
    }
}
