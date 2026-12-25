<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\QueuedResetPassword;
use App\Support\AkunNonaktif;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'avatar',
        'phone',
        'birth_date',
        'gender',
        'address',
        'city',
        'province',
        'postal_code',
        'occupation',
        'company',
        'bio',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * Email "Lupa password" di web: kelas yang sama dengan jalur API (QueuedResetPassword, berbahasa Indonesia).
     * Dikirim langsung (notifyNow), bukan diantrekan: pengguna menunggu email ini, sedangkan worker cron hanya
     * memproses 1 job per menit dan bisa tertahan di belakang antrean lain. Sama dengan perilaku sebelumnya
     * (ResetPassword bawaan juga tidak diantrekan).
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notifyNow(new QueuedResetPassword($token));
    }

    /**
     * L-13b: akun aktif (deactivated_at kosong). Sebelum migrasi kolom nonaktif dijalankan semua akun aktif, jadi cakupan ini
     * tidak menyaring apa pun (kode yang terpasang sebelum `php artisan migrate` tidak boleh 500). Kolom `deactivated_at` dan
     * `deactivated_by` sengaja BUKAN $fillable: hanya App\Services\PengelolaAkun yang mengisinya (forceFill).
     */
    public function scopeAktif($query)
    {
        return AkunNonaktif::skemaSiap() ? $query->whereNull($this->qualifyColumn('deactivated_at')) : $query;
    }

    /** L-13b: pelaku (admin atau superadmin) yang menonaktifkan akun ini; NULL bila belum dinonaktifkan atau pelakunya sudah dihapus. */
    public function penonaktif()
    {
        return $this->belongsTo(self::class, 'deactivated_by');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function courses()
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    public function lessonProgress()
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function certificates()
    {
        return $this->hasMany(Certificate::class);
    }

    public function points()
    {
        return $this->hasMany(UserPoint::class);
    }

    public function getTotalPointsAttribute()
    {
        return $this->points()->sum('points');
    }

    public function lessonTaskSubmissions()
    {
        return $this->hasMany(LessonTaskSubmission::class);
    }

    /** Paket E (E5): profil fasilitator yang tampil publik di halaman program (terpisah dari bio/avatar akun). */
    public function instructorProfile()
    {
        return $this->hasOne(InstructorProfile::class);
    }
}
