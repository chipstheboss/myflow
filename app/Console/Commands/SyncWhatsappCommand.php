<?php

namespace App\Console\Commands;

use App\Enums\ConnectionKind;
use App\Enums\RunStatus;
use App\Jobs\SyncWhatsapp;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\WhatsappTemplate;
use Illuminate\Console\Command;

class SyncWhatsappCommand extends Command
{
    protected $signature = 'whatsapp:sync {--all : Also the texts already accepted or refused, because Meta may change its mind}';

    protected $description = 'Ask Meta about the texts it has not accepted yet';

    public function handle(): void
    {
        Connection::withoutGlobalScope('seller')->where('kind', ConnectionKind::Whatsapp)->whereNotNull('verified_at')->whereNotNull('listening_at')
            ->unless($this->option('all'), fn ($query) => $query->where(fn ($query) => $query
                ->whereIn('id', WhatsappTemplate::withoutGlobalScope('seller')->whereIn('status', ['new', 'pending', 'paused', 'doubtful'])->select('connection_id'))
                ->orWhereIn('seller_id', AutomationRun::withoutGlobalScope('seller')->where('status', RunStatus::Blocked)->where('reason', 'template_waiting')->select('seller_id'))))
            ->pluck('seller_id')->each(fn (int $seller) => SyncWhatsapp::dispatch($seller));
    }
}
