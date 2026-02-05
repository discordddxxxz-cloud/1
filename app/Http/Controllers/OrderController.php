<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Tour;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function create(Tour $tour)
    {
        return view('order.create', compact('tour'));
    }

    public function store(Request $request, Order $order)
    {
        $data = $request->validate([
            'count' => ['required', 'integer'],
            'tour_id' => 'required'
        ]);

        $data["user_id"] = auth()->user()->id;

        $order->create($data);

        return redirect()->route('dashboard');
    }

    public function show()
    {
        $orders = Order::where('user_id', auth()->user()->id)->get();

        return view('dashboard', compact('orders'));
    }
}
