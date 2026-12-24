<?php

namespace App\Livewire\Admin\Concerns;

use App\Models\Course;
use Illuminate\Support\Facades\Gate;

/**
 * L-13a: penjaga komponen Livewire admin yang memegang satu Course. Satu aturan di satu tempat, menggantikan delapan salinan
 * hydrate()/mount() buatan tangan yang berbeda-beda (dan tiga celahnya: CourseGradeViewer hanya mount, CourseEdit hanya
 * hydrate, pemilik tidak disyaratkan masih berperan instruktur).
 *
 * Cara pakai:
 *  1. `use MengotorisasiKursus;` pada komponen.
 *  2. Panggil `$this->otorisasiKursus()` di mount() SETELAH kursus ditetapkan (muat awal).
 *  3. Hook `hydrateMengotorisasiKursus()` di bawah dipanggil Livewire pada SETIAP permintaan lanjutan, sesudah properti
 *     dimuat ulang dari database (instructor_id segar). Pemilik yang kehilangan kepemilikan atau perannya, dan pemegang
 *     snapshot orang lain, langsung mendapat 403 sebelum aksi apa pun.
 *
 * Gate bawaan `kursus.kelola-isi`; komponen menimpa gateKursus() (mis. `kursus.nilai-peserta`, `kursus.ubah-info`) dan
 * kursusDiotorisasi() (bila kursusnya tidak di $this->course, mis. QuestionManager lewat pelajaran).
 */
trait MengotorisasiKursus
{
    /** Nama Gate kursus yang diperiksa. */
    protected function gateKursus(): string
    {
        return 'kursus.kelola-isi';
    }

    /** Kursus yang diperiksa kewenangannya. */
    protected function kursusDiotorisasi(): Course
    {
        return $this->course;
    }

    protected function otorisasiKursus(): void
    {
        Gate::authorize($this->gateKursus(), $this->kursusDiotorisasi());
    }

    public function hydrateMengotorisasiKursus(): void
    {
        $this->otorisasiKursus();
    }
}
