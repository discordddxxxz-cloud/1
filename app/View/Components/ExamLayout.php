<?php

namespace App\View\Components;

use Illuminate\View\Component;

class ExamLayout extends Component
{
    public function render()
    {
        $p = (int) config('exam.ui_preset', 0);
        return view("exam.layouts.p{$p}");
    }
}