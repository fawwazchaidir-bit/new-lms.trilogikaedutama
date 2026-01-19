<?php
// Test creating certificate via API

use Illuminate\Support\Facades\Http;
use App\Models\Certificate;
use App\Models\User;
use App\Models\Course;

echo "=== Testing Certificate API Creation ===\n\n";

// Get user and course data
$user = User::find(1); // Super Admin
$course = Course::find(10); // Testing API Enroll

echo "User: {$user->name} ({$user->email})\n";
echo "Course: {$course->title}\n\n";

// Call API to create certificate
$apiUrl = config('services.trilogika.api_url');
$apiKey = config('services.trilogika.api_key');

echo "API URL: {$apiUrl}/lms/certificates\n";
echo "API Key: " . (strlen($apiKey) > 0 ? 'Set' : 'NOT SET') . "\n\n";

try {
    $response = Http::withHeaders([
        'X-API-Key' => $apiKey,
        'Accept' => 'application/json',
    ])->post("{$apiUrl}/lms/certificates", [
        'nama' => $user->name,
        'email' => $user->email,
        'course_title' => $course->title,
    ]);
    
    echo "Response Status: {$response->status()}\n";
    echo "Response Body:\n";
    echo json_encode($response->json(), JSON_PRETTY_PRINT) . "\n\n";
    
    if ($response->successful() && $response->json('success')) {
        $data = $response->json('data');
        
        // Update local certificate with real UUID
        $cert = Certificate::where('course_id', 10)->first();
        if ($cert) {
            $cert->certificate_code = $data['no_sertifikat'];
            $cert->uuid = $data['uuid'];
            $cert->save();
            echo "Local certificate updated with real UUID!\n";
        }
    }
} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

echo "\n=== End Test ===\n";
