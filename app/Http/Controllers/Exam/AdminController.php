<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Models\Order;

class AdminController extends Controller
{
    public function index()
    {
        $orders = Order::query()
            ->latest()
            ->get();

        return view('exam.admin.index', compact('orders'));
    }
}