<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\ProductSheet;
use Symfony\Component\HttpFoundation\Response;

/**
 * The product list as a spreadsheet: to check prices in Excel, change them
 * and bring them back in on the import page, or to keep a copy.
 */
class ProductExportController
{
    public function __invoke(): Response
    {
        $products = Product::query()->available()->with('category')->orderBy('name')->get();
        $name = str(__('products'))->slug().'-'.now()->toDateString().'.csv';

        return response(ProductSheet::write($products), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }
}
