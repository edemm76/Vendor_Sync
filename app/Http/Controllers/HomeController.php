<?php
namespace App\Http\Controllers;
class HomeController extends Controller
{
    public function index() { return redirect()->route(!auth()->check() ? 'login' : (auth()->user()->isSupplier() ? 'portal.orders.index' : 'dashboard')); }
}
