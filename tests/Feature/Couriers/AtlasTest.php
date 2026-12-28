<?php

namespace Tests\Feature\Couriers;

use App\Couriers\ParcelRequest;
use App\Enums\ParcelStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\ParcelRefused;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Couriers\CourierContract;

/** The answers are the examples of https://atlaslivraison.com/api-docs, not a real account. */
class AtlasTest extends CourierContract
{
    /** @var array<string, array{code: string, importRef: string, stateName: string}> */
    private array $parcels = [];

    private string $problem = '';

    /** @var array{0: mixed, 1: int}|null */
    private ?array $next = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(fn (Request $request) => $this->answer($request));
    }

    private function answer(Request $request)
    {
        $this->assertStringStartsWith('https://api.atlaslivraison.com/api/external/', $request->url());
        if ($request->header('x-api-key') !== ['atl_fausse-cle']) {
            return Http::response(['success' => false], 401);
        }
        if ($this->problem === 'busy') {
            return Http::response('', 429);
        }
        if ($this->problem === 'timeout') {
            throw new ConnectionException('cURL error 28 Client Essai');
        }
        if ($this->next !== null) {
            [$body, $code] = $this->next;
            $this->next = null;

            return Http::response($body, $code);
        }
        $path = substr(parse_url($request->url(), PHP_URL_PATH), strlen('/api/external'));
        $ok = fn ($data, int $code = 200) => Http::response(['success' => true, 'data' => $data], $code);
        if ($request->method() === 'POST') {
            $reference = $request->header('Idempotency-Key')[0];
            $code = collect($this->parcels)->firstWhere('importRef', $reference)['code'] ?? 'ATL'.(1000 + count($this->parcels));
            $this->parcels[$code] = ['code' => $code, 'importRef' => $reference, 'stateName' => 'Nouveau'];

            return $ok(['code' => $code, 'stateId' => 1], 201);
        }

        return match (true) {
            $path === '/cities' => $ok([['id' => '3fa85f64-5717-4562-b3fc-2c963f66afa6', 'name' => 'Casablanca', 'hubLocation' => '12'], ['id' => '9c1b2d3e-4f5a-6b7c-8d9e-0a1b2c3d4e5f', 'name' => 'Rabat', 'hubLocation' => null]]),
            $path === '/colis' => $ok(collect($this->parcels)->where('importRef', $request['importRef'])->map(fn ($one) => ['code' => $one['code']])->values()->all()),
            default => $ok($this->parcels[basename($path)]),
        };
    }

    protected function code(): string
    {
        return 'atlas';
    }

    protected function access(): array
    {
        return ['key' => 'atl_fausse-cle'];
    }

    /** Prepared while the company still answers. */
    protected function request(string $reference = 'MF-1'): ParcelRequest
    {
        $this->problem = '';

        return parent::request($reference);
    }

    protected function failing(string $problem): array
    {
        $this->problem = $problem;

        return ['key' => $problem === 'rejected' ? 'atl_refusee' : 'atl_fausse-cle'];
    }

    protected function words(): array
    {
        return [
            'Nouveau' => ParcelStatus::Created, 'À préparer' => ParcelStatus::Created, 'Collecté par agence principale' => ParcelStatus::PickedUp,
            'Prèt pour expédition' => ParcelStatus::InTransit, 'Expédié' => ParcelStatus::InTransit, 'Livré' => ParcelStatus::Delivered,
        ];
    }

    protected function say(string $trackingNumber, string $word): void
    {
        $this->parcels[$trackingNumber]['stateName'] = $word;
    }

    /** Its public pages do not give the words for a failed delivery, a return or a parcel on its way to the customer. */
    public function test_every_common_status_has_a_word(): void
    {
        $this->assertEqualsCanonicalizing(['created', 'picked_up', 'in_transit', 'delivered'], array_values(array_unique(array_column($this->words(), 'value'))));
    }

    public function test_the_parcel_is_described_as_the_company_expects_and_a_repeated_request_is_recognised(): void
    {
        $first = $this->courier()->createParcel($this->access(), $this->request());
        $this->assertSame($first->trackingNumber, $this->courier()->createParcel($this->access(), $this->request())->trackingNumber);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->hasHeader('Idempotency-Key', 'MF-1') && $request->data() == [
            'fullname' => 'Client Essai', 'phone' => '0600000000', 'address' => '1 rue de l’Exemple', 'cityId' => '3fa85f64-5717-4562-b3fc-2c963f66afa6',
            'price' => 199, 'product' => '1 x Montre', 'importRef' => 'MF-1',
        ]);
    }

    public function test_an_amount_is_never_rounded_and_each_refusal_is_recognised(): void
    {
        $request = $this->request();
        $cents = new ParcelRequest('MF-9', 'Client Essai', '+212600000000', '1 rue de l’Exemple', $request->city, '199.50', '1 x Montre');
        $this->assertThrows(fn () => $this->courier()->createParcel($this->access(), $cents), ParcelRefused::class);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');

        $this->next = [['success' => false], 400];
        $this->assertThrows(fn () => $this->courier()->createParcel($this->access(), $request), ParcelRefused::class);
        foreach ([[['success' => true, 'data' => []], 201], [['success' => false], 409], ['', 500]] as $answer) {
            $this->next = $answer;
            $this->assertThrows(fn () => $this->courier()->createParcel($this->access(), $request), NoAnswer::class);
        }
    }

    public function test_a_doubtful_search_is_not_an_answer(): void
    {
        foreach ([[['code' => 'ATL1'], ['code' => 'ATL2']], [['code' => 'ATL1', 'importRef' => 'MF-2']], [['autre' => 'x']]] as $found) {
            $this->next = [['success' => true, 'data' => $found], 200];
            $this->assertThrows(fn () => $this->courier()->find($this->access(), 'MF-1'), NoAnswer::class);
        }
    }
}
