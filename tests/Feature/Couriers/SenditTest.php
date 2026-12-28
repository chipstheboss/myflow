<?php

namespace Tests\Feature\Couriers;

use App\Couriers\ParcelRequest;
use App\Enums\ParcelStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotDelivered;
use App\Exceptions\ParcelRefused;
use App\Exceptions\WrongAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Couriers\CourierContract;

/** The answers are the examples of https://app.sendit.ma/docs, not a real account. */
class SenditTest extends CourierContract
{
    private const RETURNS = ['RETOUR_PENDING', 'TORETURN', 'RETURN_WAREHOUSE', 'RETURN_TOCHECK', 'RETURN_STOCK', 'RETURN_SELLER'];

    /** @var array<string, array{status: string, status_return: ?string}> */
    private array $parcels = [];

    private string $problem = '';

    /** One answer for the next request that is not a login. */
    private ?array $next = null;

    private int $logins = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(fn (Request $request) => $this->answer($request));
    }

    private function answer(Request $request)
    {
        $this->assertStringStartsWith('https://app.sendit.ma/api/v1/', $request->url());
        $path = substr(parse_url($request->url(), PHP_URL_PATH), strlen('/api/v1'));
        $ok = fn ($data, array $more = []) => Http::response(['success' => true, 'message' => 'ok', 'data' => $data] + $more);
        if ($path === '/login') {
            $this->logins++;

            return $request['secret_key'] === 'fausse-cle-refusee' ? Http::response(['success' => false, 'message' => 'Accès non autorisé à Utilisateur'], 401)
                : $ok(['token' => "passe-{$this->logins}", 'name' => 'boutique@exemple.ma']);
        }
        if ($request->header('Authorization') !== ["Bearer passe-{$this->logins}"]) {
            return Http::response(['message' => 'Non authentifié'], 403);
        }
        if ($this->problem === 'busy') {
            return Http::response('<html>', 429);
        }
        if ($this->problem === 'timeout') {
            throw new ConnectionException('cURL error 28 for https://app.sendit.ma Client Essai');
        }
        if ($this->next !== null) {
            [$body, $code] = $this->next;
            $this->next = null;

            return Http::response($body, $code);
        }
        $number = basename($path);

        return match (true) {
            $path === '/districts/pickup-cities' => $ok([['id' => 46, 'name' => 'Casablanca', 'arabic_name' => 'الدار البيضاء']]),
            $path === '/districts' => (int) $request['page'] === 1
                ? $ok([['id' => 1, 'ville' => 'Casablanca', 'name' => 'Casablanca - Ain sebaa'], ['id' => 2, 'ville' => 'Rabat', 'name' => 'Rabat']], ['last_page' => 2])
                : $ok([['id' => 3, 'ville' => 'Fès', 'name' => 'Fès']], ['last_page' => 2]),
            $request->method() === 'POST' => (function () use ($ok) {
                $code = 'DX'.(1000 + count($this->parcels));
                $this->parcels[$code] = ['status' => 'PENDING', 'status_return' => null];

                return $ok(['code' => $code, 'status' => 'PENDING', 'labelUrl' => null]);
            })(),
            ! isset($this->parcels[$number]) => Http::response(['success' => false, 'message' => 'Page non trouvée'], 404),
            $request->method() === 'DELETE' => (function () use ($number, $ok) {
                unset($this->parcels[$number]);

                return $ok([]);
            })(),
            default => $ok(['code' => $number] + $this->parcels[$number]),
        };
    }

    protected function code(): string
    {
        return 'sendit';
    }

    protected function access(): array
    {
        return ['public_key' => 'fausse-cle-publique', 'key' => 'fausse-cle-privee', 'pickup_city' => 'casablanca'];
    }

    /** Prepared while the company still answers. */
    protected function request(string $reference = 'MF-1'): ParcelRequest
    {
        $this->problem = '';

        return parent::request($reference);
    }

    protected function failing(string $problem): array
    {
        // The city of collection is already known: the silence comes while the parcel is being created.
        $this->problem = '';
        $this->courier()->check($this->access());
        $this->problem = $problem;

        return ($problem === 'rejected' ? ['key' => 'fausse-cle-refusee'] : []) + $this->access();
    }

    protected function words(): array
    {
        return [
            'PENDING' => ParcelStatus::Created, 'TO_PREPARE' => ParcelStatus::Created, 'TOPICKUP' => ParcelStatus::Created,
            'PICKEDUP' => ParcelStatus::PickedUp, 'WAREHOUSE' => ParcelStatus::InTransit, 'TRANSIT' => ParcelStatus::InTransit,
            'DISTRIBUTED' => ParcelStatus::InTransit, 'DELIVERING' => ParcelStatus::OutForDelivery, 'DELIVERED' => ParcelStatus::Delivered,
            'UNREACHABLE' => ParcelStatus::DeliveryFailed, 'CANCELED' => ParcelStatus::DeliveryFailed, 'REJECTED' => ParcelStatus::DeliveryFailed,
            'NEW_DESTINATION' => ParcelStatus::Unknown, 'POSTPONED' => ParcelStatus::Unknown, 'SCHEDULED' => ParcelStatus::Unknown,
            'RETOUR_PENDING' => ParcelStatus::DeliveryFailed, 'TORETURN' => ParcelStatus::DeliveryFailed, 'RETURN_WAREHOUSE' => ParcelStatus::DeliveryFailed,
            'RETURN_TOCHECK' => ParcelStatus::DeliveryFailed, 'RETURN_STOCK' => ParcelStatus::Returned, 'RETURN_SELLER' => ParcelStatus::Returned,
        ];
    }

    protected function say(string $trackingNumber, string $word): void
    {
        $this->parcels[$trackingNumber] = in_array($word, self::RETURNS, true) ? ['status' => 'REJECTED', 'status_return' => $word] : ['status' => $word, 'status_return' => null];
    }

    protected function sends(string $trackingNumber, string $word): array
    {
        $body = (string) json_encode(['event' => 'delivery.status.update', 'code' => $trackingNumber, 'oldStatus' => 'DELIVERING', 'lastActionAt' => '2026-12-15 14:32:10']
            + (in_array($word, self::RETURNS, true) ? ['newStatus' => 'REJECTED', 'statusReturn' => $word, 'oldStatusReturn' => 'NA'] : ['newStatus' => $word]));

        return ['headers' => ['X-Sendit-Signature' => hash_hmac('sha256', $body, 'fausse-cle-privee'), 'X-Sendit-Event-Id' => 'evenement-1'], 'body' => $body];
    }

    public function test_the_parcel_is_described_as_the_company_expects(): void
    {
        $this->courier()->createParcel($this->access(), $this->request());
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/deliveries') && $request->data() == [
            'pickup_district_id' => 46, 'district_id' => 1, 'name' => 'Client Essai', 'phone' => '0600000000', 'address' => '1 rue de l’Exemple',
            'amount' => 199.0, 'reference' => 'MF-1', 'products' => '1 x Montre',
        ]);
    }

    public function test_one_pass_serves_many_requests_and_an_expired_one_is_replaced(): void
    {
        $number = $this->courier()->createParcel($this->access(), $this->request())->trackingNumber;
        $this->courier()->status($this->access(), $number);
        $this->assertSame(1, $this->logins);
        $this->assertStringNotContainsString('passe-1', serialize(Cache::getStore()->all()));

        $this->next = [['message' => 'Non authentifié'], 403];
        $this->courier()->status($this->access(), $number);
        $this->assertSame(2, $this->logins);

        // Checking asks again: yesterday's pass proves nothing about today's keys
        $this->courier()->check($this->access());
        $this->assertSame(3, $this->logins);
    }

    public function test_a_refusal_is_recognised_even_with_a_code_that_means_success(): void
    {
        $request = $this->request();
        $this->courier()->check($this->access());
        foreach ([[['success' => false, 'message' => 'Refus'], 255], [['success' => false, 'message' => 'Données'], 422], [['code' => 'kyc_incomplete', 'message' => 'Dossier'], 403]] as $answer) {
            $this->next = $answer;
            $this->assertThrows(fn () => $this->courier()->createParcel($this->access(), $request), ParcelRefused::class);
        }
        // Said yes, but without a number, or a problem on their side: the parcel may exist
        foreach ([[['success' => true, 'data' => []], 200], ['<html>', 200], [['message' => 'Erreur'], 500], [['message' => 'Maintenance'], 503]] as $answer) {
            $this->next = $answer;
            $this->assertThrows(fn () => $this->courier()->createParcel($this->access(), $request), NoAnswer::class);
        }
    }

    public function test_a_silence_before_asking_for_the_parcel_can_be_tried_again(): void
    {
        $request = $this->request();
        $this->problem = 'timeout';
        // The city of collection is not known yet, so the parcel was never asked for
        $this->assertThrows(fn () => $this->courier()->createParcel($this->access(), $request), NotDelivered::class);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/deliveries'));
    }

    public function test_an_unknown_city_of_collection_is_never_guessed(): void
    {
        $this->expectException(WrongAccess::class);
        $this->courier()->check(['pickup_city' => 'Casa'] + $this->access());
    }

    public function test_a_parcel_already_taken_cannot_be_cancelled_and_all_pages_of_cities_are_read(): void
    {
        $this->assertSame(['1', '2', '3'], array_column($this->courier()->cities($this->access()), 'id'));
        $this->next = [['success' => false, 'message' => 'Conflit détecté avec Colis'], 409];
        $this->assertThrows(fn () => $this->courier()->cancel($this->access(), 'DX1'), ParcelRefused::class);
    }
}
