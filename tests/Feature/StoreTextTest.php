<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\CourierCity;
use App\Models\Seller;
use App\Stores\Csv;
use App\Stores\IncomingOrder;
use App\Support\Cities;
use App\Support\Phone;
use App\Support\PublicAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What people and spreadsheets write. What is not clear is never guessed. */
class StoreTextTest extends TestCase
{
    use RefreshDatabase;

    private const TITLES = 'Numéro;Date;Nom;Téléphone;Ville;Adresse;Produit;Quantité;Total';

    private const LINE = 'EX-1;27/12/2026;Cliente Essai;0600000000;Casablanca;1 rue de l’Exemple;Montre;2;1 249,50 DH';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
    }

    public function test_moroccan_phone_numbers_are_recognised_and_nothing_else(): void
    {
        foreach (['0600000000', '06 00-00.00 00', '+212600000000', '00212 600 000 000', '212600000000', '+212 (0)6 00 00 00 00', '600000000', "\u{202a}0600000000\u{202c}", '٠٦٠٠٠٠٠٠٠٠'] as $phone) {
            $this->assertSame('+212600000000', Phone::clean($phone), $phone);
        }
        foreach (['', '12', '+33612345678', '0123456789', '060000000', '06000000000', '0600000000 ou 0600000001', 'demain'] as $phone) {
            $this->assertNull(Phone::clean($phone), $phone);
        }
    }

    public function test_cities_are_recognised_but_never_replaced_by_a_similar_one(): void
    {
        $this->actingAs(Seller::factory()->create()->fresh());
        $this->assertSame(['Casablanca', 'Fès', 'Fès'], array_map(Cities::recognise(...), ['  CASABLANCA', 'fes', 'Fès']));
        foreach (['', 'Paris', 'Casa blanc', 'Rabattt'] as $city) {
            $this->assertNull(Cities::recognise($city), $city);
        }
        // Known by a delivery company of this seller, or chosen by hand before
        Connection::create(['kind' => 'courier', 'company' => 'demo_a', 'credentials' => ['key' => 'x'], 'cities' => [['id' => '1', 'name' => 'Petit Douar']]]);
        CourierCity::create(['company' => 'demo_a', 'city_key' => 'autredouar', 'city' => 'Autre Douar', 'courier_city_id' => '1']);
        $this->assertSame(['petit douar', 'Autre Douar'], [Cities::recognise('petit douar'), Cities::recognise('Autre Douar')]);
        // Another seller's list is not this one's.
        $this->actingAs(Seller::factory()->create()->fresh());
        $this->assertSame([null, null], [Cities::recognise('petit douar'), Cities::recognise('Autre Douar')]);
    }

    /** @param list<string> $ips */
    private function network(array $ips): PublicAddress
    {
        return new class($ips) extends PublicAddress
        {
            public function __construct(private array $ips) {}

            protected function resolve(string $host): array
            {
                return $this->ips;
            }
        };
    }

    public function test_statuses_are_only_sent_to_a_public_address(): void
    {
        $options = $this->network(['93.184.215.14'])->options('https://boutique.example.com/statut');
        $this->assertSame([false, ['boutique.example.com:443:93.184.215.14']], [$options['allow_redirects'], $options['curl'][CURLOPT_RESOLVE]]);
        foreach (['http://boutique.example.com', 'https://boutique.example.com:8443', 'https://a:b@boutique.example.com', 'https://localhost', 'https://db', 'https://127.0.0.1', 'https://[::1]/', 'ftp://boutique.example.com', 'boutique', ''] as $url) {
            $this->assertFalse($this->network(['93.184.215.14'])->accepts($url), $url);
        }
        foreach ([['127.0.0.1'], ['10.0.0.5'], ['172.18.0.2'], ['192.168.1.1'], ['169.254.169.254'], ['0.0.0.0'], ['100.64.0.1'], ['93.184.215.14', '10.0.0.5'], []] as $ips) {
            $this->assertFalse($this->network($ips)->accepts('https://boutique.example.com'), implode(' ', $ips));
        }
        $this->expectException(InvalidArgumentException::class);
        $this->network(['10.0.0.5'])->options('https://boutique.example.com');
    }

    // Files

    /** @return list<string> */
    private function problems(string $content): array
    {
        return array_map(fn ($one) => ($one['line'] ?? '-').': '.$one['text'], Csv::read($content)['problems']);
    }

    public function test_the_example_file_is_understood(): void
    {
        ['orders' => $orders, 'problems' => $problems] = Csv::read((string) file_get_contents(resource_path('exemple-commandes.csv')));
        $this->assertSame([[], ['EX-1', 'EX-2'], ['249.00', '398.00']], [$problems, array_map(fn ($one) => $one->number, $orders), array_map(fn ($one) => $one->total, $orders)]);
    }

    public function test_the_same_file_is_understood_however_it_was_saved(): void
    {
        $file = self::TITLES."\r\n".self::LINE."\r\n\r\n";
        $expected = Csv::read($file);
        $this->assertSame([], $expected['problems']);
        $order = $expected['orders'][0];
        $this->assertSame(['EX-1', 'Cliente Essai', '+212600000000', 'Casablanca', '1249.50', 2, '624.75', '2026-12-27 00:00', false], [
            $order->number, $order->customerName, $order->customerPhone, $order->city, $order->total, $order->items[0]['quantity'], $order->items[0]['unit_price'], $order->date->setTimezone(config('myflow.timezone'))->format('Y-m-d H:i'), $order->isTest,
        ]);
        $ways = [
            'mark at the start' => "\xEF\xBB\xBF".$file, 'old Windows' => mb_convert_encoding($file, 'Windows-1252', 'UTF-8'), 'Unicode' => "\xFF\xFE".mb_convert_encoding($file, 'UTF-16LE', 'UTF-8'),
            'old Mac' => str_replace("\r\n", "\r", $file), 'tabs' => str_replace(';', "\t", $file),
            'commas' => str_replace([';', '1 249,50 DH'], [',', '"1 249,50 DH"'], $file),
        ];
        foreach ($ways as $way => $content) {
            $this->assertEquals($expected, Csv::read($content), $way);
        }
    }

    #[DataProvider('lines')]
    public function test_an_unclear_line_is_refused_with_its_number(string $from, string $to, string $problem): void
    {
        $file = self::TITLES."\n".str_replace('EX-1', 'EX-0', self::LINE)."\n\n".str_replace($from, $to, self::LINE);
        $this->assertSame(['4: '.__("stores.file.problems.$problem")], $this->problems($file));
        $this->assertCount(1, Csv::read($file)['orders'], 'the other line is still good');
    }

    public static function lines(): array
    {
        return [
            'no name' => ['Cliente Essai', ' ', 'no_name'], 'no phone' => ['0600000000', '', 'no_phone'], 'no city' => ['Casablanca', '', 'no_city'],
            'phone' => ['0600000000', '0123', 'phone'], 'a thousand or one dirham' => ['1 249,50 DH', '1,249', 'total'], 'free text' => ['1 249,50 DH', 'gratuit', 'total'],
            'quantity' => [';2;', ';0;', 'quantity'], 'month first' => ['27/12/2026', '12/27/2026', 'date'], 'future' => ['27/12/2026', '27/12/2027', 'date'],
            'too long' => ['Montre', str_repeat('x', 256), 'too_long'], 'number twice' => ['EX-1', 'EX-0', 'number_twice'],
        ];
    }

    public function test_a_file_that_cannot_be_used_says_why(): void
    {
        $says = fn (string $problem, array $words = []) => ['-: '.__("stores.file.problems.$problem", $words)];
        $this->assertSame($says('empty'), $this->problems(''));
        $this->assertSame($says('empty'), $this->problems(self::TITLES));
        $this->assertSame($says('empty'), $this->problems("PK\x03\x04\0\0une feuille Excel"));
        $this->assertSame($says('columns', ['columns' => 'Téléphone, Total']), $this->problems("Nom;Ville;Adresse;Produit\na;b;c;d"));
        $this->assertSame($says('twice', ['first' => 'Prix', 'second' => 'Total']), $this->problems("Nom;Téléphone;Ville;Adresse;Produit;Prix;Total\na;b;c;d;e;1;2"));
        config(['stores.csv.rows' => 1]);
        $this->assertSame($says('too_many', ['max' => 1]), $this->problems(self::TITLES."\n".self::LINE."\n".self::LINE));
    }

    public function test_without_a_number_the_same_line_is_recognised_when_sent_again(): void
    {
        $file = str_replace('Numéro;', '', self::TITLES)."\n".str_repeat(str_replace('EX-1;', '', self::LINE)."\n", 2);
        $numbers = fn () => array_map(fn ($one) => $one->number, Csv::read($file)['orders']);
        $this->assertCount(2, array_unique($numbers()), 'two equal lines are two orders');
        $this->assertSame($numbers(), $numbers());
    }

    public function test_an_order_survives_being_stored(): void
    {
        $order = Csv::read(self::TITLES."\n".self::LINE)['orders'][0];
        $this->assertEquals($order->toArray(), IncomingOrder::fromArray(json_decode(json_encode($order->toArray()), true))->toArray());
        $this->assertSame(0, DB::table('orders')->count(), 'reading saves nothing');
    }
}
