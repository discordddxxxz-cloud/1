<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TourController;
use App\Http\Middleware\AdminMiddleware;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome')->with('success', 'User created successfully!');
// });

Route::get('/', [TourController::class, 'index'])->name('tour.index');

Route::get('/dashboard', [OrderController::class, 'show'])->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/create/order/{tour}', [OrderController::class, 'create'])->name('tour.create');
    Route::post('/create/order', [OrderController::class, 'store'])->name('tour.store');
});

Route::middleware(AdminMiddleware::class)->group(function () {
    Route::get('/admin', [AdminController::class, 'index'])->name('admin.index');
});

require __DIR__ . '/auth.php';


// EXAM-GEN START
// (this block is managed by exam:apply, do not edit manually)
use App\Http\Controllers\Exam\OrderController as ExamOrderController;
use App\Http\Controllers\Exam\AdminController as ExamAdminController;
use App\Models\Furniture;

Route::get('/', function () {
    return view('exam.home');
})->name('exam.home');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [ExamOrderController::class, 'dashboard'])->name('exam.dashboard');
    Route::get('/order/create/{item}', [ExamOrderController::class, 'create'])->name('exam.order.create');
    Route::post('/order/{item}', [ExamOrderController::class, 'store'])->name('exam.order.store');
});

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin', [ExamAdminController::class, 'index'])->name('exam.admin');
});
// EXAM-GEN END
