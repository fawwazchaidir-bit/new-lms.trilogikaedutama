<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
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
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // L-13a (usulan N4): hapus akun mandiri adalah hapus permanen berantai. Akun instruktur yang dihapus ikut menghapus semua
        // kursus miliknya (courses.instructor_id cascade), sehingga jalur ini menembus larangan "instruktur tidak bisa menghapus
        // kursus". Admin, instruktur, dan pemilik kursus ditolak (403) SEBELUM validasi kata sandi dan tanpa efek samping;
        // peserta tidak berubah (instruksi L-13 butir 3.6) sampai L-13b menggantinya dengan Nonaktifkan (keputusan U4).
        abort_if(Gate::denies('akun.hapus-sendiri'), 403, 'Akun ini tidak dapat dihapus sendiri. Hubungi admin.');

        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Password yang Anda masukkan salah.',
            ])->errorBag('userDeletion');
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
