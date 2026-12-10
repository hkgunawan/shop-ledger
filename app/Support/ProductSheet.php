<?php

namespace App\Support;

use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * The product list as a spreadsheet (CSV): read what Excel or Google
 * Sheets saves, and write a file they open.
 *
 * Reading copes with what a shop's spreadsheet really looks like: commas,
 * semicolons (Excel in Indonesian) or tabs; a "sep=" first line; a byte
 * order mark; the old Windows encoding; headers in Indonesian or English;
 * "Rp 10.000" prices; and dates as 2027-03-31 or 31/03/2027.
 */
final class ProductSheet
{
    /** Column => header names it is known by, written the way normalize() leaves them. */
    public const COLUMNS = [
        'code' => ['code', 'sku', 'barcode', 'kode', 'kode barang', 'kode produk'],
        'name' => ['name', 'product', 'product name', 'nama', 'nama barang', 'nama produk', 'barang', 'produk'],
        'category' => ['category', 'kategori', 'jenis'],
        'unit' => ['unit', 'satuan'],
        'retail_price' => ['retail price', 'retail', 'price', 'harga eceran', 'eceran', 'harga jual', 'harga'],
        'trader_price' => ['trader price', 'trader', 'harga pedagang', 'pedagang', 'harga grosir', 'grosir'],
        'credit_price' => ['credit price', 'credit', 'harga kredit', 'kredit', 'harga bon', 'bon'],
        'min_stock' => ['minimum stock', 'min stock', 'minimum', 'stok minimum', 'stok min', 'min'],
        'stock' => ['opening stock', 'stock', 'in stock', 'quantity', 'qty', 'stok', 'stok awal', 'jumlah'],
        'cost' => ['cost', 'cost per unit', 'average cost', 'modal', 'harga modal', 'modal rata rata', 'harga beli', 'hpp'],
        'expires_on' => ['expiry date', 'expiry', 'expires', 'exp', 'ed', 'kedaluwarsa', 'tanggal kedaluwarsa', 'kadaluarsa', 'tanggal kadaluarsa'],
        'description' => ['description', 'notes', 'deskripsi', 'keterangan', 'catatan'],
    ];

    /**
     * The headers written on export, in the shop's language.
     *
     * @return array<string, string>
     */
    public static function headers(): array
    {
        return [
            'code' => __('Code'),
            'name' => __('Name'),
            'category' => __('Category'),
            'unit' => __('Unit'),
            'retail_price' => __('Retail price'),
            'trader_price' => __('Trader price'),
            'credit_price' => __('Credit price'),
            'min_stock' => __('Minimum stock'),
            'stock' => __('In stock'),
            'cost' => __('Average cost'),
            'description' => __('Description'),
        ];
    }

    /**
     * The rows of a CSV file, keyed by column, each with the line it came
     * from. Columns the file does not have are left out; unknown ones are
     * ignored.
     *
     * @return array{rows: list<array<string, string>>, lines: list<int>, columns: list<string>, unknown: list<string>}
     */
    public static function read(string $text): array
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }

        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lineNumber = 1;
        $delimiter = null;

        if (preg_match('/^sep=(.)\n/i', $text, $match) === 1) {
            $delimiter = $match[1];
            $text = substr($text, strlen($match[0]));
            $lineNumber = 2;
        }

        $firstLine = strtok($text, "\n") ?: '';
        $delimiter ??= collect([';', ',', "\t"])->sortByDesc(fn (string $candidate) => substr_count($firstLine, $candidate))->first();

        $stream = self::memory();
        fwrite($stream, $text);
        rewind($stream);

        $header = null;
        $rows = [];
        $lines = [];
        $columns = [];
        $unknown = [];

        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line = $lineNumber;
            // A quoted cell may span lines: count the line breaks it held.
            $lineNumber += 1 + array_sum(array_map(fn ($cell) => substr_count((string) $cell, "\n"), $cells));
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);

            if (implode('', $cells) === '') {
                continue;
            }

            if ($header === null) {
                $header = [];

                foreach ($cells as $index => $title) {
                    $column = self::column($title);

                    if ($column === null || in_array($column, $header, true)) {
                        if ($title !== '') {
                            $unknown[] = $title;
                        }

                        continue;
                    }

                    $header[$index] = $column;
                }

                $columns = array_values($header);

                continue;
            }

            $row = [];

            foreach ($header as $index => $column) {
                $row[$column] = $cells[$index] ?? '';
            }

            $rows[] = $row;
            $lines[] = $line;
        }

        fclose($stream);

        return ['rows' => $rows, 'lines' => $lines, 'columns' => $columns, 'unknown' => $unknown];
    }

    /**
     * The column a header means, or null.
     */
    public static function column(string $title): ?string
    {
        $title = self::normalize($title);

        foreach (self::COLUMNS as $column => $names) {
            if (in_array($title, $names, true)) {
                return $column;
            }
        }

        return null;
    }

    /**
     * A whole number as a shop writes it: "1.000", "Rp 10.000", "10,000".
     * Null for an empty cell, false when it is not a whole number.
     */
    public static function number(string $value): int|false|null
    {
        $parsed = Money::parse($value);

        return $parsed === null || is_int($parsed) ? $parsed : false;
    }

    /**
     * A date as 2027-03-31, 31/03/2027, 31-03-2027 or 31.03.27. Null for an
     * empty cell, false when it is not a date.
     */
    public static function date(string $value): CarbonImmutable|false|null
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m) === 1) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2}|\d{4})$#', $value, $m) === 1) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $year += $year < 100 ? 2000 : 0;
        } else {
            return false;
        }

        return checkdate($month, $day, $year) ? CarbonImmutable::create($year, $month, $day) : false;
    }

    /**
     * The products as a CSV file Excel opens straight away, also in English
     * Windows: semicolons, and a "sep=;" first line that tells Excel so.
     *
     * @param  Collection<int, Product>  $products  with their category loaded
     */
    public static function write(Collection $products): string
    {
        $stream = self::memory();
        fwrite($stream, "sep=;\n");
        fputcsv($stream, array_values(self::headers()), ';', '"', '');

        foreach ($products as $product) {
            fputcsv($stream, [
                (string) $product->sku,
                $product->name,
                $product->category->name,
                $product->unit,
                $product->retail_price,
                $product->trader_price,
                $product->credit_price,
                $product->min_stock,
                $product->stock,
                Decimal::toRupiah($product->average_cost),
                (string) $product->description,
            ], ';', '"', '');
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * @return resource
     */
    private static function memory()
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new RuntimeException('No memory stream for the spreadsheet.');
        }

        return $stream;
    }

    private static function normalize(string $title): string
    {
        $title = mb_strtolower(trim($title));
        $title = (string) preg_replace('/\(.*?\)/', ' ', $title);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $title));
    }
}
