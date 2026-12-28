<?php

namespace App\Stores;

use App\Support\Phone;
use App\Support\Text;
use Carbon\CarbonImmutable;

/** Reads a spreadsheet saved as CSV. One line is one order. What is not clear is refused with its line number, never guessed. */
final class Csv
{
    /** @var array<string, list<string>> the titles we recognise, without accents, spaces or capitals */
    private const COLUMNS = [
        'number' => ['numero', 'numerodecommande', 'commande', 'ncommande', 'reference', 'ref', 'ordernumber', 'order'],
        'date' => ['date', 'datedecommande', 'orderdate'],
        'name' => ['nom', 'nomduclient', 'nomclient', 'nomcomplet', 'client', 'destinataire', 'name', 'customer', 'customername', 'fullname'],
        'phone' => ['telephone', 'tel', 'numerodetelephone', 'gsm', 'mobile', 'phone', 'phonenumber'],
        'city' => ['ville', 'city'],
        'address' => ['adresse', 'adressedelivraison', 'address'],
        'product' => ['produit', 'produits', 'article', 'articles', 'nomduproduit', 'product', 'products'],
        'quantity' => ['quantite', 'qte', 'quantity', 'qty'],
        'total' => ['total', 'montant', 'montanttotal', 'prixtotal', 'totaldh', 'montantdh', 'prix', 'amount', 'price'],
    ];

    private const REQUIRED = ['name', 'phone', 'city', 'address', 'product', 'total'];

    private const LONGEST = ['number' => 64, 'name' => 100, 'city' => 100, 'address' => 500, 'product' => 255];

    /** @return array{orders: list<IncomingOrder>, problems: list<array{line: ?int, text: string}>} */
    public static function read(string $content): array
    {
        $rows = self::rows(self::utf8($content));
        $nothing = fn (string $problem, array $words = []) => ['orders' => [], 'problems' => [['line' => null, 'text' => __("stores.file.problems.$problem", $words)]]];
        if (count($rows) < 2) {
            return $nothing('empty');
        }
        $titles = array_shift($rows)[1];
        $columns = [];
        foreach ($titles as $i => $title) {
            foreach (self::COLUMNS as $field => $names) {
                if (in_array(Text::plain($title), $names, true)) {
                    if (isset($columns[$field])) {
                        return $nothing('twice', ['first' => $titles[$columns[$field]], 'second' => $title]);
                    }
                    $columns[$field] = $i;
                }
            }
        }
        if ($missing = array_diff(self::REQUIRED, array_keys($columns))) {
            return $nothing('columns', ['columns' => implode(', ', array_map(fn ($field) => __("stores.file.columns.$field"), $missing))]);
        }
        if (count($rows) > config('stores.csv.rows')) {
            return $nothing('too_many', ['max' => config('stores.csv.rows')]);
        }

        $orders = $problems = $seen = [];
        foreach ($rows as [$line, $cells]) {
            $order = self::order(array_map(fn (int $i) => trim($cells[$i] ?? ''), $columns), $seen);
            is_string($order) ? $problems[] = ['line' => $line, 'text' => __("stores.file.problems.$order")] : $orders[] = $order;
        }

        return ['orders' => $orders, 'problems' => $problems];
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, int>  $seen
     */
    private static function order(array $row, array &$seen): IncomingOrder|string
    {
        foreach (self::REQUIRED as $field) {
            if ($row[$field] === '') {
                return "no_$field";
            }
        }
        foreach (self::LONGEST as $field => $max) {
            if (mb_strlen($row[$field] ?? '') > $max) {
                return 'too_long';
            }
        }
        $phone = Phone::clean($row['phone']);
        $total = self::amount($row['total']);
        $quantity = ($row['quantity'] ?? '') === '' ? '1' : $row['quantity'];
        $date = ($row['date'] ?? '') === '' ? null : self::date($row['date']);
        $problem = match (true) {
            $phone === null => 'phone',
            $total === null => 'total',
            ! preg_match('/^[1-9]\d{0,2}$/D', $quantity) => 'quantity',
            $date === false => 'date',
            default => null,
        };
        if ($problem !== null) {
            return $problem;
        }

        $number = $row['number'] ?? '';
        if ($number === '') {
            // Without a number, the same line sent again must still be recognised. Two equal lines are two orders.
            $same = hash('sha256', implode('|', [$row['name'], $phone, $row['city'], $row['address'], $row['product'], $quantity, $total, $row['date'] ?? '']));
            $seen[$same] = ($seen[$same] ?? 0) + 1;
            $number = 'F-'.strtoupper(substr(hash('sha256', $same.$seen[$same]), 0, 10));
        } elseif (isset($seen["n:$number"])) {
            return 'number_twice';
        }
        $seen["n:$number"] = 1;

        return new IncomingOrder($number, $row['name'], $phone, $row['city'], $row['address'], $total,
            [['name' => $row['product'], 'quantity' => (int) $quantity, 'unit_price' => number_format((float) $total / (int) $quantity, 2, '.', '')]], false, date: $date);
    }

    /** "1 249,50 DH" is clear. "1,249" could be one dirham or a thousand: null. */
    private static function amount(string $text): ?string
    {
        $text = (string) preg_replace('/[\s\x{00a0}\x{202f}]|dhs?|mad|dirhams?/iu', '', $text);
        if (! preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/D', $text, $found)) {
            // Thousands and cents, each with its own sign
            if (! preg_match('/^(\d{1,3}(?:,\d{3})+)\.(\d{1,2})$/D', $text, $found) && ! preg_match('/^(\d{1,3}(?:\.\d{3})+),(\d{1,2})$/D', $text, $found)) {
                return null;
            }
        }
        $amount = str_replace([',', '.'], '', $found[1]).'.'.str_pad($found[2] ?? '', 2, '0');

        return (float) $amount > 9_999_999 ? null : $amount;
    }

    /** Day first, as in Morocco, or year first. Never in the future. */
    private static function date(string $text): CarbonImmutable|false
    {
        if (preg_match('~^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})(?:\s+(\d{1,2}):(\d{2})(?::\d{2})?)?$~D', $text, $found)) {
            [, $day, $month, $year] = $found;
        } elseif (preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T\s]+(\d{1,2}):(\d{2})(?::\d{2})?)?$~D', $text, $found)) {
            [, $year, $month, $day] = $found;
        } else {
            return false;
        }
        [$hour, $minute] = [(int) ($found[4] ?? 0), (int) ($found[5] ?? 0)];
        if (! checkdate((int) $month, (int) $day, (int) $year) || (int) $year < 2000 || $hour > 23 || $minute > 59) {
            return false;
        }
        $date = CarbonImmutable::create((int) $year, (int) $month, (int) $day, $hour, $minute, 0, config('myflow.timezone'))->utc();

        return $date->isFuture() ? false : $date;
    }

    /** Excel often saves in the old Windows alphabet. */
    private static function utf8(string $content): string
    {
        if (str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF")) {
            return (string) mb_convert_encoding(substr($content, 2), 'UTF-8', $content[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
        }
        $content = str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content;

        return mb_check_encoding($content, 'UTF-8') ? $content : (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    /** @return list<array{int, list<string>}> each line that is not empty, with its number in the spreadsheet */
    private static function rows(string $content): array
    {
        if (str_contains($content, "\0")) {
            return [];
        }
        $first = strtok($content, "\r\n") ?: '';
        $signs = array_combine([';', ',', "\t"], array_map(fn ($sign) => substr_count($first, $sign), [';', ',', "\t"]));
        arsort($signs);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, (string) preg_replace('/\r\n?/', "\n", $content));
        rewind($stream);
        $rows = [];
        for ($line = 1; ($cells = fgetcsv($stream, null, (string) key($signs), '"', '')) !== false; $line++) {
            $cells = array_map(strval(...), $cells);
            if (trim(implode('', $cells)) !== '') {
                $rows[] = [$line, $cells];
            }
        }
        fclose($stream);

        return $rows;
    }
}
