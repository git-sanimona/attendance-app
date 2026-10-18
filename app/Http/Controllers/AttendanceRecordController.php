<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class AttendanceRecordController extends Controller
{
    //
    public function index(): View
    {
        $user = auth()->user();

    }

    public function show()
    {
        //
    }

    // 勤怠の修正申請
    protected function store()
    {
        //
    }

    // 勤怠の修正申請一覧
    public function requestIndex()
    {
        //
    }
}
