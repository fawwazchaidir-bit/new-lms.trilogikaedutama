<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paket E (E13): permintaan "Kabari saya". Bila kelak ada CRM, tabel ini sumber ekspornya. */
class LeadRequest extends Model
{
    public const TYPE_BATCH_NOTIFY = 'batch_notify';

    protected $fillable = ['type', 'user_id', 'course_id', 'name', 'email', 'whatsapp', 'requested_at', 'notified_at'];

    protected $casts = [
        'requested_at' => 'datetime',
        'notified_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}
