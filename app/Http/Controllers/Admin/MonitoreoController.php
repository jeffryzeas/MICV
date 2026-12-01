<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MonitoreoSistema;
use Illuminate\Http\Request;

class MonitoreoController extends Controller
{
    public function index(Request $r, MonitoreoSistema $monitor)
    {
        abort_unless($r->user()->esAdmin(), 403);

        return response()->view('admin.monitoreo', ['estado' => $monitor->estado()])->header('Cache-Control', 'private, no-store');
    }

    public function estado(Request $r, MonitoreoSistema $monitor)
    {
        abort_unless($r->user()->esAdmin(), 403);

        return response()->json($monitor->estado())->header('Cache-Control', 'private, no-store');
    }
}
