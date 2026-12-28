<?php

namespace App\Messaging;

use App\Exceptions\NoAnswer;
use App\Exceptions\NotDelivered;
use App\Exceptions\RateLimited;
use App\Exceptions\WhatsappRefused;
use App\Exceptions\WrongAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * The requests to Meta's WhatsApp Cloud API, as documented on 28 December 2026: see docs/architecture.md.
 * It never writes to the logs: requests hold a customer's phone, and answers may repeat it.
 */
class WhatsappApi
{
    /** @param array<string, string> $access number_id, account_id and key */
    public function __construct(#[SensitiveParameter] private array $access) {}

    /** @return bool whether the number belongs to the account */
    public function ownsNumber(): bool
    {
        $after = null;
        for ($page = 0; $page < 10; $page++) {
            $answer = $this->call('get', "{$this->access['account_id']}/phone_numbers", array_filter(['after' => $after]));
            if (in_array($this->access['number_id'], array_column($answer['data'] ?? [], 'id'), true)) {
                return true;
            }
            $after = isset($answer['paging']['next']) ? $answer['paging']['cursors']['after'] ?? null : null;
            if ($after === null) {
                return false;
            }
        }

        return false;
    }

    /** @return array{phone: string, connected: bool} */
    public function number(): array
    {
        $answer = $this->call('get', $this->access['number_id'], ['fields' => 'display_phone_number,status']);

        return ['phone' => (string) ($answer['display_phone_number'] ?? ''), 'connected' => ($answer['status'] ?? null) === 'CONNECTED'];
    }

    /** Needed once for a number added by hand: only this request can do it. */
    public function register(#[SensitiveParameter] string $pin): void
    {
        $this->call('post', "{$this->access['number_id']}/register", ['messaging_product' => 'whatsapp', 'pin' => $pin]);
    }

    /** Without it, the account gives no news to the seller's application. */
    public function subscribe(): void
    {
        $this->call('post', "{$this->access['account_id']}/subscribed_apps");
    }

    /** @return array<string, string> "name.language" => Meta's own status */
    public function templates(): array
    {
        $found = [];
        $after = null;
        // An account holds 6,000 templates at most.
        for ($page = 0; $page < 60; $page++) {
            $answer = $this->call('get', "{$this->access['account_id']}/message_templates", array_filter(['fields' => 'name,language,status', 'limit' => 100, 'after' => $after]));
            foreach ($answer['data'] ?? [] as $one) {
                $found["{$one['name']}.{$one['language']}"] = (string) $one['status'];
            }
            $after = isset($answer['paging']['next']) ? $answer['paging']['cursors']['after'] ?? null : null;
            if ($after === null) {
                break;
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $examples  one for each {{number}} of the text
     * @param  list<string>  $buttons
     * @return string Meta's own status
     */
    public function createTemplate(string $name, string $language, string $body, array $examples, array $buttons): string
    {
        $answer = $this->call('post', "{$this->access['account_id']}/message_templates", [
            'name' => $name, 'language' => $language, 'category' => 'UTILITY', 'parameter_format' => 'POSITIONAL',
            'components' => [
                ['type' => 'BODY', 'text' => $body] + ($examples === [] ? [] : ['example' => ['body_text' => [$examples]]]),
                ...($buttons === [] ? [] : [['type' => 'BUTTONS', 'buttons' => array_map(fn (string $text) => ['type' => 'QUICK_REPLY', 'text' => $text], $buttons)]]),
            ],
        ]);

        return (string) ($answer['status'] ?? 'PENDING');
    }

    /**
     * @param  list<string>  $values
     * @return string|null WhatsApp's own identifier, repeated in the customer's answer
     */
    public function send(string $phone, string $name, string $language, array $values): ?string
    {
        $answer = $this->call('post', "{$this->access['number_id']}/messages", [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $phone, 'type' => 'template',
            'template' => ['name' => $name, 'language' => ['code' => $language]]
                + ($values === [] ? [] : ['components' => [['type' => 'body', 'parameters' => array_map(fn (string $text) => ['type' => 'text', 'text' => $text], $values)]]]),
        ]);

        return $answer['messages'][0]['id'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws NotDelivered when Meta surely did nothing
     * @throws NoAnswer when nobody knows
     */
    private function call(string $method, string $path, array $data = []): array
    {
        try {
            $answer = Http::baseUrl(config('myflow.whatsapp.url'))->withToken($this->access['key'])->acceptJson()->asJson()
                ->withoutRedirecting()->connectTimeout(5)->timeout(20)->$method($path, $data);
        } catch (ConnectionException) {
            throw new NoAnswer;
        }
        if ($answer->successful() && is_array($answer->json())) {
            return $answer->json();
        }

        $code = $answer->json('error.code');
        throw match (true) {
            ! is_int($code), in_array($code, [1, 2, 131000, 131016], true) => new NoAnswer,
            in_array($code, [0, 3, 10, 190, 131005], true) || ($code >= 200 && $code <= 299) => new WrongAccess,
            in_array($code, [4, 80007, 130429, 131048, 131056, 133016], true) => new RateLimited,
            $code === 131042 => new WhatsappRefused('wa_payment'),
            in_array($code, [368, 131031], true) => new WhatsappRefused('wa_restricted'),
            in_array($code, [33, 133010], true) => new WhatsappRefused('wa_number'),
            in_array($code, [132000, 132001, 132005, 132007, 132012, 132015, 132016, 132018], true) => new WhatsappRefused('template'),
            $answer->serverError() => new NoAnswer,
            default => new NotDelivered,
        };
    }
}
