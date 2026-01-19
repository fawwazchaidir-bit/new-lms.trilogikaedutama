<?php
// Fix certificate user/course

use App\Models\Certificate;

$cert = Certificate::first();
if ($cert) {
    $cert->user_id = 1;  // Super Admin
    $cert->course_id = 10; // Testing API Enroll
    $cert->save();
    echo "Certificate updated: user_id=1, course_id=10\n";
} else {
    echo "No certificate found\n";
}
