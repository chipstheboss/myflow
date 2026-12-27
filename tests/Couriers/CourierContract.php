<?php

namespace Tests\Couriers;

use App\Couriers\Connector;
use App\Couriers\Courier;
use App\Couriers\Couriers;
use App\Couriers\ParcelRequest;
use App\Enums\CourierFeature;
use App\Enums\ParcelStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotDelivered;
use App\Exceptions\NotSupported;
use App\Exceptions\RateLimited;
use App\Exceptions\WrongAccess;
use App\Models\Seller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;
use Throwable;

/** Every connector must pass all of these tests. See docs/add-a-courier.md. */
abstract class CourierContract extends TestCase
{
    use RefreshDatabase;

    /** The word used in config/couriers.php. */
    abstract protected function code(): string;

    /** @return array<string, string> fake access details that the company accepts */
    abstract protected function access(): array;

    /** Make the company answer with "rejected", "busy" or "timeout". @return array<string, string> the access details to use */
    abstract protected function failing(string $problem): array;

    /** @return array<string, ParcelStatus> each word of the company, from its documentation */
    abstract protected function words(): array;

    /** Make the company say this word about a parcel the next time it is asked. */
    protected function say(string $trackingNumber, string $word): void
    {
        $this->markTestIncomplete('say() is needed by a company that can be asked.');
    }

    /** What the company sends for this word. @return array{headers: array<string, string>, body: string} */
    protected function sends(string $trackingNumber, string $word): array
    {
        $this->markTestIncomplete('sends() is needed by a company that sends its news.');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        // A real connector must fake its answers: a test never reaches a company.
        Http::preventStrayRequests();
        $this->actingAs(Seller::factory()->create()->fresh());
    }

    protected function courier(): Courier
    {
        return app(Couriers::class)->find($this->code());
    }

    private function needs(CourierFeature $feature): void
    {
        if (! $this->courier()->supports($feature)) {
            $this->markTestSkipped("{$this->courier()->name()} does not offer {$feature->name}.");
        }
    }

    protected function request(string $reference = 'MF-1'): ParcelRequest
    {
        $city = $this->courier()->supports(CourierFeature::Cities) ? $this->courier()->cities($this->access())[0]['id'] : 'Rabat';

        return new ParcelRequest($reference, 'Client Essai', '+212600000000', '1 rue de l’Exemple', $city, '199.00', '1 x Montre', 'https://exemple.ma/livreur/x/statuts');
    }

    private function create(): string
    {
        return $this->courier()->createParcel($this->access(), $this->request())->trackingNumber;
    }

    public function test_it_is_in_the_list_with_a_name_and_known_fields(): void
    {
        $this->assertContains($this->code(), Couriers::codes());
        $this->assertNotSame('', $this->courier()->name());
        $names = array_map(fn ($courier) => $courier->name(), app(Couriers::class)->all());
        $this->assertCount(count($names), array_unique($names));
        $this->assertContains('key', $this->courier()->fields());
        foreach ($this->courier()->fields() as $field) {
            $this->assertContains($field, Connector::FIELDS);
            $this->assertTrue(Lang::has("couriers.fields.$field.label") && Lang::has("couriers.fields.$field.help"));
        }
        $this->assertEqualsCanonicalizing($this->courier()->fields(), array_keys($this->access()));
        $this->assertGreaterThanOrEqual(1, $this->courier()->askEvery());
    }

    public function test_what_it_does_not_offer_says_so(): void
    {
        $calls = [
            [CourierFeature::Check, fn (Courier $courier) => $courier->check($this->access())],
            [CourierFeature::Status, fn (Courier $courier) => $courier->status($this->access(), 'X')],
            [CourierFeature::Cancel, fn (Courier $courier) => $courier->cancel($this->access(), 'X')],
            [CourierFeature::Cities, fn (Courier $courier) => $courier->cities($this->access())],
            [CourierFeature::Find, fn (Courier $courier) => $courier->find($this->access(), 'X')],
            [CourierFeature::Updates, fn (Courier $courier) => $courier->readUpdates($this->access(), fn () => null, '')],
        ];
        foreach ($calls as [$feature, $call]) {
            $unsupported = false;
            try {
                $call($this->courier());
            } catch (NotSupported) {
                $unsupported = true;
            } catch (Throwable) {
            }
            $this->assertSame($this->courier()->supports($feature), ! $unsupported, $feature->name);
        }
    }

    public function test_good_access_details_are_accepted(): void
    {
        $this->needs(CourierFeature::Check);
        $this->courier()->check($this->access());
        $this->addToAssertionCount(1);
    }

    /** The difference decides whether MyFlow may try again, so it matters more than anything else here. */
    public function test_each_problem_is_reported_as_what_it_is_and_reveals_nothing(): void
    {
        $logs = [];
        Event::listen(MessageLogged::class, function ($event) use (&$logs) {
            $logs[] = $event->message.json_encode($event->context);
        });

        foreach (['rejected' => WrongAccess::class, 'busy' => RateLimited::class, 'timeout' => null] as $problem => $expected) {
            $request = $this->request();
            $access = $this->failing($problem);
            $calls = [fn () => $this->courier()->createParcel($access, $request)];
            if ($this->courier()->supports(CourierFeature::Check)) {
                $calls[] = fn () => $this->courier()->check($access);
            }
            if ($this->courier()->supports(CourierFeature::Cities)) {
                $calls[] = fn () => $this->courier()->cities($access);
            }
            if ($this->courier()->supports(CourierFeature::Find)) {
                $calls[] = fn () => $this->courier()->find($access, 'MF-1');
            }
            foreach ($calls as $call) {
                try {
                    $call();
                    $this->fail("$problem was not reported");
                } catch (NotDelivered|NoAnswer $e) {
                    $expected === null
                        ? $this->assertNotInstanceOf(NotDelivered::class, $e, 'a timeout never means that nothing happened')
                        : $this->assertInstanceOf($expected, $e);
                    foreach ([...array_values($access), 'Client Essai', '+212600000000', '1 rue'] as $secret) {
                        $this->assertStringNotContainsString($secret, $e->getMessage().implode($logs));
                    }
                }
            }
        }
    }

    public function test_a_parcel_gets_its_own_number(): void
    {
        $first = $this->courier()->createParcel($this->access(), $this->request('MF-1'));
        $second = $this->courier()->createParcel($this->access(), $this->request('MF-2'));
        $this->assertMatchesRegularExpression('/^\S{4,40}$/', $first->trackingNumber);
        $this->assertNotSame($first->trackingNumber, $second->trackingNumber);
        if ($first->original !== null) {
            $this->assertSame(ParcelStatus::Created, $this->words()[$first->original]);
        }
    }

    public function test_every_common_status_has_a_word(): void
    {
        $missing = array_udiff(ParcelStatus::cases(), [...$this->words(), ParcelStatus::Unknown], fn ($a, $b) => $a->value <=> $b->value);
        $this->assertSame([], $missing, 'if the company really has no word for one, override this test and say why');
    }

    public function test_it_is_asked_for_a_status_and_keeps_its_own_word(): void
    {
        $this->needs(CourierFeature::Status);
        $number = $this->create();
        foreach ([...$this->words(), 'Mot jamais vu' => ParcelStatus::Unknown] as $word => $status) {
            $this->say($number, $word);
            $news = $this->courier()->status($this->access(), $number);
            $this->assertSame([$number, $status, $word], [$news->trackingNumber, $news->status, $news->original]);
        }
    }

    public function test_the_news_it_sends_is_proven_and_understood(): void
    {
        $this->needs(CourierFeature::Updates);
        $number = $this->create();
        foreach ([...$this->words(), 'Mot jamais vu' => ParcelStatus::Unknown] as $word => $status) {
            ['headers' => $headers, 'body' => $body] = $this->sends($number, $word);
            $read = fn (array $access, array $headers, string $body) => $this->courier()->readUpdates($access, fn ($name) => $headers[$name] ?? null, $body);
            $news = $read($this->access(), $headers, $body)[0];
            $this->assertSame([$number, $status, $word], [$news->trackingNumber, $news->status, $news->original]);
            // The same news read twice is recognised by its identifier or by its time.
            $this->assertTrue($news->id !== null || $news->at !== null);

            foreach ([[['key' => 'autre-cle'] + $this->access(), $headers, $body], [$this->access(), [], $body], [$this->access(), $headers, $body.' ']] as $bad) {
                try {
                    $read(...$bad);
                    $this->fail('accepted without proof');
                } catch (WrongAccess) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    /** Saying "none" about a parcel that exists would create a second one. */
    public function test_a_parcel_is_found_with_our_reference(): void
    {
        $this->needs(CourierFeature::Find);
        $this->assertNull($this->courier()->find($this->access(), 'MF-1'));
        $number = $this->create();
        $this->assertSame($number, $this->courier()->find($this->access(), 'MF-1')->trackingNumber);
        $this->assertNull($this->courier()->find($this->access(), 'MF-2'));
    }

    public function test_cancelling_twice_is_harmless(): void
    {
        $this->needs(CourierFeature::Cancel);
        $number = $this->create();
        $this->courier()->cancel($this->access(), $number);
        $this->courier()->cancel($this->access(), $number);
        $this->addToAssertionCount(1);
    }

    public function test_its_cities_have_different_identifiers_and_a_name(): void
    {
        $this->needs(CourierFeature::Cities);
        $cities = $this->courier()->cities($this->access());
        $this->assertNotEmpty($cities);
        $this->assertCount(count($cities), array_unique(array_column($cities, 'id')));
        foreach ($cities as $city) {
            $this->assertIsString($city['id']);
            $this->assertNotSame('', trim($city['name']));
        }
    }
}
