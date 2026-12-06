<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Support\ShopProfile;
use Illuminate\Contracts\View\View;

/**
 * A printable receipt. The route already requires a login and the right to
 * sell (the 2018 print pages needed neither, and took a raw id into SQL).
 */
final class ReceiptController
{
    public function __invoke(Sale $sale): View
    {
        $sale->load(['items.product', 'customer', 'user', 'returns'])->loadSum('payments', 'amount');

        return view('receipts.sale', [
            'sale' => $sale,
            'shop' => ShopProfile::current(),
        ]);
    }
}
