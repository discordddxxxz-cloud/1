<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Order;
use App\Models\Furniture;


class OrderController extends Controller
{
    public function dashboard()
    {
        $orders = Order::query()
            ->where('user_id', Auth::id())
            ->latest()
            ->get();

        return view('exam.dashboard', compact('orders'));
    }

    public function create(Furniture $item)
    {
        return view('exam.order.create', ['item' => $item]);
    }

    public function store(Request $request, Furniture $item)
    {
        $rules = array (
  'date' => 
  array (
    0 => 'required',
    1 => 'date',
  ),
  'time' => 
  array (
    0 => 'required',
    1 => 'date_format:H:i',
  ),
  'payment' => 
  array (
    0 => 'required',
    1 => 'string',
  ),
  'count' => 
  array (
    0 => 'required',
    1 => 'integer',
    2 => 'min:1',
  ),
  'furniture_id' => 
  array (
    0 => 'required',
    1 => 'integer',
  ),
);

        $data = $request->validate($rules);

        $data['user_id'] = Auth::id();
        $data['furniture_id'] = $item->id;

        Order::create($data);

        return redirect()->route('exam.dashboard')->with('success', 'Заявка принята!');
    }
}