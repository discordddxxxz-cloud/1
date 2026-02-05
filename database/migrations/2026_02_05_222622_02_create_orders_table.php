<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
    Schema::create('orders', function (Blueprint $table) {
        $table->engine = 'InnoDB';
        $table->id();
            $table->date('date');
            $table->time('time');
            $table->string('payment');
            $table->integer('count');
            $table->foreignId('furniture_id')->constrained('furnitures');
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
    });

    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};