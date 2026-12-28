<?php

namespace App\Messaging;

use App\Automations\Definition;
use App\Automations\Engine;
use App\Automations\Words;
use App\Enums\RunStatus;
use App\Exceptions\NotDelivered;
use App\Exceptions\RateLimited;
use App\Exceptions\WhatsappRefused;
use App\Exceptions\WrongAccess;
use App\Jobs\SyncWhatsapp;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Seller;
use App\Models\WhatsappTemplate;
use App\Support\Text;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Meta must accept each text before a customer receives it. MyFlow gives it the seller's texts, so the seller never has to. */
class WhatsappTemplates
{
    /**
     * The one for this text, given to Meta soon if it is new.
     *
     * @param  array<string, string>  $buttons
     */
    public function for(Connection $connection, string $text, array $buttons): WhatsappTemplate
    {
        $buttons = array_values($buttons);
        $hash = hash('sha256', json_encode([$connection->credentials['account_id'] ?? '', $text, $buttons]));
        $template = WhatsappTemplate::createOrFirst(['connection_id' => $connection->id, 'hash' => $hash], [
            'name' => 'myflow_'.substr($hash, 0, 32), 'language' => self::arabic($text) ? 'ar_MA' : 'fr', 'text' => $text, 'buttons' => $buttons, 'status' => 'new',
        ]);
        if ($template->wasRecentlyCreated) {
            SyncWhatsapp::dispatch($connection->seller_id)->afterCommit();
        }

        return $template;
    }

    /**
     * The texts of the automations that are on.
     *
     * @return Collection<int, array{template: WhatsappTemplate, automation: Automation}>
     */
    public function texts(Connection $connection): Collection
    {
        return Automation::with('version')->where('active', true)->whereNotNull('version_id')->oldest('id')->get()
            ->flatMap(fn (Automation $automation) => collect($automation->definition()->steps())->whereIn('do', ['ask', 'send_message'])
                ->map(fn (array $step) => ['template' => $this->for($connection, $step['text'], $step['do'] === 'ask' ? Definition::buttons($step) : []), 'automation' => $automation]))
            ->unique(fn (array $one) => $one['template']->id)->values();
    }

    /** Give Meta what it does not know yet, and read what it decided. Safe to run twice: a name belongs to one text. */
    public function sync(Connection $connection): void
    {
        $this->texts($connection);
        $api = new WhatsappApi($connection->credentials);
        $known = $api->templates();
        $changed = false;

        try {
            foreach (WhatsappTemplate::where('connection_id', $connection->id)->oldest('id')->get() as $template) {
                $status = $this->decide($api, $template, $known["{$template->name}.{$template->language}"] ?? null);
                if ($status !== $template->status) {
                    $template->update(['status' => $status]);
                    $changed = true;
                }
            }
        } finally {
            // The waiting orders leave, or learn that the text was refused.
            ($changed || self::someoneWaits()) && app(Engine::class)->resumeBlocked();
        }
    }

    /** The answer may have come just before the order started to wait for it. */
    private static function someoneWaits(): bool
    {
        return AutomationRun::where('status', RunStatus::Blocked)->where('reason', 'template_waiting')->exists();
    }

    private function decide(WhatsappApi $api, WhatsappTemplate $template, ?string $theirs): string
    {
        return match (true) {
            // It says yes, but it has just refused to send it: leave it some time.
            $template->status === 'doubtful' && $theirs === 'APPROVED' => 'paused',
            $theirs !== null => self::status($theirs),
            $template->status === 'new' => $this->create($api, $template),
            // Given a moment ago: its list may be late.
            $template->status === 'pending' && $template->updated_at->gt(now()->subMinutes(15)) => 'pending',
            // Deleted at Meta, where a deleted name cannot be used again at once.
            default => 'rejected',
        };
    }

    /**
     * WhatsApp has just refused to send it, whatever we believed.
     *
     * @param  array<string, string>  $buttons
     */
    public function doubt(Connection $connection, string $text, array $buttons): void
    {
        $this->for($connection, $text, $buttons)->update(['status' => 'doubtful']);
        SyncWhatsapp::dispatch($connection->seller_id)->afterCommit();
    }

    /** @return list<string> what replaces each word, in the sequence of the text */
    public function values(string $text, Order $order): array
    {
        $values = Text::words($text, $order);

        // WhatsApp refuses a new line inside a value.
        return array_map(fn (string $word) => Str::squish($values[$word]), self::found($text));
    }

    /** {client} … {total} becomes {{1}} … {{2}} */
    public static function body(string $text): string
    {
        $number = 0;

        return (string) preg_replace_callback(self::pattern(), function () use (&$number) {
            return '{{'.++$number.'}}';
        }, $text);
    }

    /** Meta refuses a text that starts or ends with something that changes. */
    public static function badEdges(string $text): bool
    {
        $word = trim(self::pattern(), '/');

        return preg_match("/^[^\pL\pN{]*$word|{$word}[^\pL\pN]*$/u", $text) === 1;
    }

    private function create(WhatsappApi $api, WhatsappTemplate $template): string
    {
        $seller = Seller::findOrFail($template->seller_id);
        $order = Words::exampleOrder($seller);
        try {
            return self::status($api->createTemplate($template->name, $template->language, self::body($template->text), $this->values($template->text, $order), $template->buttons));
        } catch (WrongAccess|RateLimited $e) {
            throw $e;
        } catch (WhatsappRefused $e) {
            return $e->problem === 'template' ? 'rejected' : throw $e;
        } catch (NotDelivered) {
            // It surely was not created. The next look corrects it if Meta knows it after all.
            return 'rejected';
        }
    }

    private static function status(string $theirs): string
    {
        return match ($theirs) {
            'APPROVED' => 'approved',
            'PENDING', 'IN_APPEAL' => 'pending',
            'PAUSED', 'LIMIT_EXCEEDED' => 'paused',
            default => 'rejected',
        };
    }

    /** @return list<string> */
    private static function found(string $text): array
    {
        preg_match_all(self::pattern(), $text, $words);

        return $words[0];
    }

    private static function pattern(): string
    {
        return '/(?:'.implode('|', array_map(preg_quote(...), Definition::PLACEHOLDERS)).')/';
    }

    private static function arabic(string $text): bool
    {
        return preg_match('/\p{Arabic}/u', $text) === 1;
    }
}
