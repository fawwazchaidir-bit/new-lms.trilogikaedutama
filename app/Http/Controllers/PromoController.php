<?php

namespace App\Http\Controllers;

use App\Models\PromoCode;
use Illuminate\Http\Request;

class PromoController extends Controller
{
    public function show($slug)
    {
        $promo = PromoCode::with('courses')->where('slug', $slug)->firstOrFail();
        
        return view('promos.show', compact('promo'));
    }
}
