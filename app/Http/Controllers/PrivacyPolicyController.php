<?php

namespace App\Http\Controllers;

use App\Support\PrivacyPolicy;
use Illuminate\Contracts\View\View;

/**
 * L-20: halaman /kebijakan-privasi (rute `privacy`). Isi dipilih dan dirender oleh App\Support\PrivacyPolicy
 * (berkas repo, cadangan .env, atau "sedang disiapkan").
 */
class PrivacyPolicyController extends Controller
{
    public function __invoke(): View
    {
        return view('legal.privacy', ['policy' => PrivacyPolicy::muat()]);
    }
}
