<?php
// Debug script for certificate API

use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\Http;

echo "=== Certificate Debug ===\n\n";

// 1. Check certificates
echo "1. Certificates in DB:\n";
$certs = Certificate::all();
if ($certs->isEmpty()) {
    echo "   No certificates found!\n";
} else {
    foreach ($certs as $c) {
        echo "   - ID: {$c->id}, user_id: {$c->user_id}, course_id: {$c->course_id}, code: {$c->certificate_code}\n";
    }
}

echo "\n2. Enrollments in DB:\n";
$enrollments = Enrollment::with(['user', 'course'])->get();
foreach ($enrollments as $e) {
    echo "   - user_id: {$e->user_id} ({$e->user->name}), course_id: {$e->course_id} ({$e->course?->title})\n";
}

echo "\n3. API Config:\n";
echo "   URL: " . config('services.trilogika.api_url') . "\n";
echo "   Key: " . (config('services.trilogika.api_key') ? 'Set (' . strlen(config('services.trilogika.api_key')) . ' chars)' : 'NOT SET') . "\n";

echo "\n4. Test API Connection:\n";
try {
    $response = Http::timeout(5)->get(config('services.trilogika.api_url') . '/lms/certificates/validate/test');
    echo "   Status: " . $response->status() . "\n";
    echo "   Body: " . substr($response->body(), 0, 200) . "\n";
} catch (\Exception $e) {
    echo "   ERROR: " . $e->getMessage() . "\n";
}

echo "\n=== End Debug ===\n";
