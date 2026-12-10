<?php

namespace App\Actions\Catalog;

use App\Enums\Ability;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\ProductSheet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Brings a product list in from a spreadsheet, all or nothing.
 *
 * A row whose code (or, without a code, whose name) is already in the shop
 * updates that product: only the cells that are filled in, and never its
 * stock, which only purchases, sales and stock counts change. Any other row
 * adds a product, with its opening stock, cost and expiry date. Categories
 * are made as needed.
 *
 * Each row goes through the same checks as the product form. With
 * $save false nothing is kept: that is the preview. With $save true it is
 * kept only when no row has a problem.
 */
final class ImportProducts
{
    public const MAX_ROWS = 2000;

    public function __construct(
        private readonly SaveProduct $saveProduct,
        private readonly SaveCategory $saveCategory,
    ) {}

    /**
     * @param  array{rows: list<array<string, string>>, lines: list<int>, columns: list<string>, unknown: list<string>}  $sheet  from ProductSheet::read()
     * @return array{saved: bool, added: int, updated: int, problems: int, rows: list<array{line: int, name: string, action: 'add'|'update', errors: list<string>, notes: list<string>}>}
     */
    public function handle(User $by, array $sheet, bool $save): array
    {
        Gate::forUser($by)->authorize(Ability::ManageCatalog->value);

        if (! in_array('name', $sheet['columns'], true) && ! in_array('code', $sheet['columns'], true)) {
            throw ValidationException::withMessages(['file' => __('The first row must hold the column names, with at least a name or code column.')]);
        }

        if ($sheet['rows'] === []) {
            throw ValidationException::withMessages(['file' => __('The file has no products under the column names.')]);
        }

        if (count($sheet['rows']) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('At most :count products at a time.', ['count' => self::MAX_ROWS])]);
        }

        $results = [];
        $seen = [];

        DB::beginTransaction();

        try {
            foreach ($sheet['rows'] as $index => $row) {
                $result = $this->row($by, $row, $seen);
                $result['line'] = $sheet['lines'][$index];
                $results[] = $result;
            }

            $problems = count(array_filter($results, fn (array $result) => $result['errors'] !== []));
            $saved = $save && $problems === 0;

            $saved ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return [
            'saved' => $saved,
            'added' => count(array_filter($results, fn (array $result) => $result['action'] === 'add' && $result['errors'] === [])),
            'updated' => count(array_filter($results, fn (array $result) => $result['action'] === 'update' && $result['errors'] === [])),
            'problems' => $problems,
            'rows' => $results,
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, true>  $seen  codes and names already in the file
     * @return array{line: int, name: string, action: 'add'|'update', errors: list<string>, notes: list<string>}
     */
    private function row(User $by, array $row, array &$seen): array
    {
        $cell = fn (string $column): string => trim($row[$column] ?? '');
        $code = $cell('code');
        $name = $cell('name');
        $errors = [];
        $notes = [];

        $product = $code === '' ? null : Product::query()->where('sku', $code)->first();
        $product ??= $name === '' ? null : Product::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        $action = $product === null ? 'add' : 'update';
        $label = $name !== '' ? $name : ($product->name ?? $code);

        foreach (['code' => $code, 'name' => mb_strtolower($name)] as $kind => $value) {
            if ($value !== '' && isset($seen[$kind.':'.$value])) {
                $errors[] = $kind === 'code' ? __('This code is in the file twice.') : __('This name is in the file twice.');
            }

            $seen[$kind.':'.$value] = true;
        }

        if ($product !== null && $code !== '' && $product->sku !== null && $product->sku !== $code) {
            $errors[] = __('A product with this name already has the code :code.', ['code' => $product->sku]);
        }

        $numbers = [];

        foreach (['retail_price', 'trader_price', 'credit_price', 'min_stock', 'stock', 'cost'] as $column) {
            $number = ProductSheet::number($cell($column));

            if ($number === false) {
                $errors[] = __(':column is not a whole number: “:value”.', ['column' => ProductSheet::headers()[$column] ?? __('Cost per unit'), 'value' => $cell($column)]);
            }

            $numbers[$column] = is_int($number) ? $number : null;
        }

        $expiresOn = ProductSheet::date($cell('expires_on'));

        if ($expiresOn === false) {
            $errors[] = __('The expiry date is not a date: “:value”. Write it as 31/12/2027.', ['value' => $cell('expires_on')]);
        }

        if ($errors !== []) {
            return ['line' => 0, 'name' => $label, 'action' => $action, 'errors' => $errors, 'notes' => $notes];
        }

        if ($product !== null) {
            if ($numbers['stock'] !== null || $numbers['cost'] !== null || $expiresOn !== null) {
                $notes[] = __('Already in the shop: its stock is not changed. Use a stock count for that.');
            }

            $input = [
                'category_id' => $cell('category') === '' ? $product->category_id : $this->category($by, $cell('category'))->id,
                'name' => $name !== '' ? $name : $product->name,
                'sku' => $code !== '' ? $code : $product->sku,
                'unit' => $cell('unit') !== '' ? $cell('unit') : $product->unit,
                'description' => $cell('description') !== '' ? $cell('description') : $product->description,
                'retail_price' => $numbers['retail_price'] ?? $product->retail_price,
                'trader_price' => $numbers['trader_price'] ?? $product->trader_price,
                'credit_price' => $numbers['credit_price'] ?? $product->credit_price,
                'min_stock' => $numbers['min_stock'] ?? $product->min_stock,
            ];

            $errors = $this->save($by, $product, $input);

            return ['line' => 0, 'name' => $label, 'action' => $action, 'errors' => $errors, 'notes' => $notes];
        }

        $retail = $numbers['retail_price'];

        $input = [
            'category_id' => $this->category($by, $cell('category') !== '' ? $cell('category') : __('Other'))->id,
            'name' => $name,
            'sku' => $code !== '' ? $code : null,
            'unit' => $cell('unit') !== '' ? $cell('unit') : 'pcs',
            'description' => $cell('description') !== '' ? $cell('description') : null,
            'retail_price' => $retail,
            // One price in the sheet is one price for everyone.
            'trader_price' => $numbers['trader_price'] ?? $retail,
            'credit_price' => $numbers['credit_price'] ?? $retail,
            'min_stock' => $numbers['min_stock'] ?? 0,
            'opening_quantity' => $numbers['stock'],
            'opening_unit_cost' => $numbers['cost'],
            'opening_expires_on' => $expiresOn?->toDateString(),
        ];

        $errors = $this->save($by, null, $input);

        return ['line' => 0, 'name' => $label, 'action' => $action, 'errors' => $errors, 'notes' => $notes];
    }

    /**
     * Saves through the product form's own action: its problems, if any.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function save(User $by, ?Product $product, array $input): array
    {
        try {
            $this->saveProduct->handle($by, $product, $input);
        } catch (ValidationException $e) {
            return array_values(array_merge(...array_values($e->errors())));
        }

        return [];
    }

    private function category(User $by, string $name): Category
    {
        return Category::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? $this->saveCategory->handle($by, null, ['name' => $name]);
    }
}
