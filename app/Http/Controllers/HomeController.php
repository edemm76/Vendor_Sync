<?php
namespace App\Http\Controllers;
class HomeController extends Controller
{
    public function index() { return redirect()->route(auth()->check() ? 'dashboard' : 'login'); }
}
