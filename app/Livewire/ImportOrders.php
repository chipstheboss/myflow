<?php

namespace App\Livewire;

use App\Enums\StoreMode;
use App\Jobs\ImportFile;
use App\Models\Connection;
use App\Models\StoreImport;
use App\Stores\Csv;
use App\Stores\IncomingOrder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Bring the orders of a spreadsheet: choose it, look at what was understood, then add them. */
#[Layout('components.layout', ['nav' => true])]
class ImportOrders extends Component
{
    use WithFileUploads;

    public const SHOWN = 5;

    #[Locked]
    public int $storeId;

    /** @var ?TemporaryUploadedFile */
    public $file = null;

    /** "1": the automations handle these orders. */
    public string $start = '0';

    #[Locked]
    public ?int $importId = null;

    public function mount(int $store): void
    {
        $this->storeId = $store;
        $this->store();
    }

    public function updatedFile(): void
    {
        try {
            $this->validate(
                ['file' => ['file', 'extensions:csv,txt', 'max:'.config('stores.csv.kilobytes')]],
                ['file.extensions' => __('stores.file.problems.kind'), 'file.max' => __('stores.file.problems.size'), 'file.*' => __('stores.file.problems.unreadable')],
            );
        } catch (\Throwable $e) {
            $this->forgetFile();
            throw $e;
        }
    }

    public function save(): void
    {
        $connection = $this->store();
        $orders = $this->read()['orders'];
        abort_if($orders === [], 404);
        $import = StoreImport::create([
            'connection_id' => $connection->id, 'start' => $this->start === '1', 'total' => count($orders),
            'rows' => array_map(fn (IncomingOrder $order) => $order->toArray(), $orders),
        ]);
        $this->importId = $import->id;
        // It holds names and phones: nothing stays on the disk.
        $this->forgetFile();
        ImportFile::dispatch($connection->seller_id, $import->id);
    }

    public function again(): void
    {
        $this->forgetFile();
        $this->reset('importId', 'start');
        $this->resetValidation();
    }

    private function forgetFile(): void
    {
        if ($this->file instanceof TemporaryUploadedFile) {
            $this->file->delete();
        }
        $this->file = null;
    }

    /** @return array{orders: list<IncomingOrder>, problems: list<array{line: ?int, text: string}>} */
    private function read(): array
    {
        return $this->file instanceof TemporaryUploadedFile && $this->file->exists() ? Csv::read((string) $this->file->get()) : ['orders' => [], 'problems' => []];
    }

    public function render()
    {
        return view('livewire.import-orders', [
            'store' => $this->store(),
            'import' => $this->importId === null ? null : StoreImport::findOrFail($this->importId),
        ] + $this->read())->title(__('stores.file.title'));
    }

    private function store(): Connection
    {
        return Connection::stores()->first(fn (Connection $store) => $store->id === $this->storeId && $store->hasAccess() && $store->store()->mode() === StoreMode::File) ?? abort(404);
    }
}
