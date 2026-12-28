<?php

namespace App\Stores\Types;

use App\Enums\OrderStatus;
use App\Enums\StoreFeature;
use App\Exceptions\NoAnswer;
use App\Exceptions\WrongAccess;
use App\Exceptions\WrongTime;
use App\Stores\Connector;
use App\Stores\IncomingOrder;
use App\Stores\OrderChange;
use App\Stores\StatusMessage;
use App\Stores\StoreMessage;
use App\Support\PublicAddress;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use SensitiveParameter;

/** Any website whose developer can send a signed request. The format is ours: docs/webhooks.md. */
class CustomSite extends Connector
{
    protected const FEATURES = [StoreFeature::Receive, StoreFeature::SendStatus, StoreFeature::SendTracking];

    /** Some sites sleep on their hosting, and take most of a minute to wake up. */
    private const PATIENCE = 60;

    public function __construct(private readonly PublicAddress $addresses) {}

    public function fields(): array
    {
        return ['status_address'];
    }

    public function read(#[SensitiveParameter] array $access, callable $header, string $body): StoreMessage
    {
        $time = (string) $header('X-MyFlow-Time');
        if (! hash_equals(self::sign($access['key'], $time, $body), (string) $header('X-MyFlow-Signature'))) {
            throw new WrongAccess;
        }
        if (! ctype_digit($time) || abs(now()->timestamp - (int) $time) > config('stores.signature_seconds')) {
            throw new WrongTime;
        }

        $content = json_decode($body, true);
        $content = is_array($content) ? $content : [];
        foreach (['id', 'number'] as $field) {
            // Many sites number their orders 1, 2, 3.
            $content[$field] = is_int($content[$field] ?? null) ? (string) $content[$field] : ($content[$field] ?? null);
        }
        $sent = CarbonImmutable::createFromTimestamp((int) $time);
        $event = $content['event'] ?? 'order.created';

        return $event === 'order.created' ? $this->order($content, $sent) : $this->change($content, $sent);
    }

    /** @param array<string, mixed> $content */
    private function order(array $content, CarbonImmutable $sent): StoreMessage
    {
        $data = Validator::validate($content, [
            'delivery_id' => ['sometimes', 'string', 'max:100'],
            'id' => ['nullable', 'string', 'max:100'],
            'number' => ['required', 'string', 'max:64'],
            'date' => ['sometimes', 'nullable', 'date'],
            'test' => ['sometimes', 'boolean'],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'max:100'],
            'customer.phone' => ['required', 'string', 'max:40'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:500'],
            'total' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'currency' => ['sometimes', 'string', 'regex:/^[A-Z]{3}$/D'],
            'payment' => ['sometimes', Rule::in([IncomingOrder::CASH, IncomingOrder::PAID])],
            'items' => ['required', 'array', 'list', 'max:50'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $order = new IncomingOrder(
            $data['number'], $data['customer']['name'], $data['customer']['phone'], $data['city'],
            $data['address'], (string) $data['total'], $data['items'], (bool) ($data['test'] ?? false),
            $data['id'] ?? null, $data['currency'] ?? 'MAD', $data['payment'] ?? IncomingOrder::CASH,
            isset($data['date']) ? CarbonImmutable::parse($data['date']) : null,
        );

        return StoreMessage::order($data['delivery_id'] ?? "order:{$order->id}", $order, $sent);
    }

    /** @param array<string, mixed> $content */
    private function change(array $content, CarbonImmutable $sent): StoreMessage
    {
        $data = Validator::validate($content, [
            'event' => ['required', Rule::in(['order.updated', 'order.cancelled'])],
            'delivery_id' => ['required', 'string', 'max:100'],
            'id' => ['required_without:number', 'nullable', 'string', 'max:100'],
            'number' => ['nullable', 'string', 'max:64'],
            'updated_at' => ['sometimes', 'date'],
            'cause' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'string', 'max:30'],
            'customer' => ['sometimes', 'array'],
            'customer.name' => ['sometimes', 'required', 'string', 'max:100'],
            'customer.phone' => ['sometimes', 'required', 'string', 'max:40'],
            'city' => ['sometimes', 'required', 'string', 'max:100'],
            'address' => ['sometimes', 'required', 'string', 'max:500'],
        ]);

        return StoreMessage::change($data['delivery_id'], $data['id'] ?? $data['number'], new OrderChange(
            $data['customer']['name'] ?? null, $data['customer']['phone'] ?? null, $data['city'] ?? null, $data['address'] ?? null,
            $data['event'] === 'order.cancelled' ? OrderStatus::Cancelled : OrderStatus::tryFrom((string) ($data['status'] ?? '')),
            $data['cause'] ?? null,
        ), isset($data['updated_at']) ? CarbonImmutable::parse($data['updated_at']) : $sent);
    }

    public function canSendStatus(#[SensitiveParameter] array $access): bool
    {
        return ($access['status_address'] ?? '') !== '';
    }

    public function sendStatus(#[SensitiveParameter] array $access, StatusMessage $message): void
    {
        $body = json_encode([
            'event' => 'order.status', 'delivery_id' => $message->id, 'id' => $message->orderId, 'number' => $message->number,
            'status' => $message->status->value, 'tracking_number' => $message->trackingNumber, 'delivery_company' => $message->company,
            'date' => CarbonImmutable::instance($message->at)->toIso8601ZuluString(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $time = (string) now()->timestamp;

        try {
            $answer = Http::withOptions($this->addresses->options($access['status_address']))
                ->withHeaders(['X-MyFlow-Time' => $time, 'X-MyFlow-Signature' => self::sign($access['key'], $time, $body), 'User-Agent' => 'MyFlow'])
                ->connectTimeout(10)->timeout(self::PATIENCE)->withBody($body, 'application/json')->post($access['status_address']);
        } catch (InvalidArgumentException) {
            throw new WrongAccess;
        } catch (ConnectionException) {
            throw new NoAnswer;
        }
        if ($answer->successful()) {
            return;
        }
        throw $answer->clientError() && ! in_array($answer->status(), [408, 425, 429], true) ? new WrongAccess : new NoAnswer;
    }

    protected static function sign(#[SensitiveParameter] string $key, string $time, string $body): string
    {
        return hash_hmac('sha256', "$time.$body", $key);
    }
}
