<?php

namespace App\Http\Controllers;

use App\Models\SupplyOrder;

class SupplyOrderController extends Controller
{
    public function print(SupplyOrder $order)
    {
        $order->load(['user', 'items.supply']);

        return view('print.supply-order', ['order' => $order]);
    }
}
