<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Hapus akun mandiri DIHILANGKAN untuk SEMUA peran (L-13b, keputusan U4 dan U5, usulan N12 yang menggantikan N4 L-13a).
     *
     * Hapus akun adalah hapus permanen berantai (FK onDelete cascade): akun peserta membawa transaksi, enrollment, sertifikat, dan
     * progresnya; akun instruktur membawa semua kursusnya. Akun yang punya riwayat hanya dinonaktifkan oleh
     * admin/superadmin, akun kosong dapat dihapus lewat panel admin (L-18b), dan penghapusan data pribadi atas permintaan pengguna adalah prosedur terpisah (U5).
     *
     * Rute DELETE /profile sengaja dipertahankan: halaman profil yang dibuka sebelum rilis mendapat 403 yang jelas, bukan 405.
     * Ditolak SEBELUM validasi kata sandi dan tanpa efek samping (kata sandi apa pun, benar atau salah, tidak berpengaruh), jadi
     * tidak ada informasi kata sandi yang bocor dan tidak ada baris yang berubah.
     */
    public function destroy(Request $request): RedirectResponse
    {
        abort(403, 'Akun tidak dapat dihapus sendiri. Hubungi admin.');
    }
}
