<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class EnrollmentApiController extends Controller
{
    /**
     * Enroll user to a course
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'course_id' => 'required|exists:courses,id',
            'payment_ref' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();

            $course = Course::findOrFail($request->course_id);
            $isNewUser = false;
            $password = null;

            // 1. Find or Create User
            $user = User::where('email', $request->email)->first();

            if (!$user) {
                // Create new user
                $isNewUser = true;
                $password = Str::random(10); // Generate random password
                
                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'password' => Hash::make($password),
                ]);

                // Assign student role
                $studentRole = Role::firstOrCreate(['name' => 'student']);
                $user->assignRole($studentRole);
            }

            // 2. Check Enrollment
            $enrollment = Enrollment::where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->first();

            if (!$enrollment) {
                $enrollment = Enrollment::create([
                    'user_id' => $user->id,
                    'course_id' => $course->id,
                    'enrolled_at' => now(),
                    'status' => 'active',
                    'progress' => 0,
                    // You might want to store payment ref if you add a column for it in enrollments
                ]);

                // Send Notification
                try {
                    $user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error('Failed to send enrollment notification (API): ' . $e->getMessage());
                }
            }

            DB::commit();

            // Response data
            $responseData = [
                'success' => true,
                'message' => 'Enrollment successful',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'enrolled' => true
            ];

            // If new user, return credentials so the remote system can inform the user
            if ($isNewUser) {
                $responseData['credentials'] = [
                    'email' => $user->email,
                    'password' => $password
                ];
                $responseData['message'] .= '. User created.';
            } else {
                $responseData['message'] .= '. User already exists.';
            }

            return response()->json($responseData);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Enrollment failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reset user password
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        try {
            $user = User::where('email', $request->email)->first();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found'
                ], 404);
            }

            // Generate new random password
            $newPassword = Str::random(10);
            
            // Update user password
            $user->update([
                'password' => Hash::make($newPassword)
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Password berhasil direset',
                'credentials' => [
                    'email' => $user->email,
                    'password' => $newPassword
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Reset password failed: ' . $e->getMessage()
            ], 500);
        }
    }
}
