<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$enrollments = DB::table('enrollments')
    ->select('user_id', DB::raw('count(*) as total'))
    ->groupBy('user_id')
    ->get();

foreach ($enrollments as $row) {
    $user = DB::table('users')->find($row->user_id);
    if ($user) {
        echo $user->name . ' (' . $user->email . ') - ' . $row->total . ' enrollments' . PHP_EOL;
    }
}

// Also show current logged in info
echo PHP_EOL . "=== Users with admin/instructor role ===" . PHP_EOL;
$admins = DB::table('users')
    ->join('model_has_roles', 'users.id', '=', 'model_has_roles.model_id')
    ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
    ->whereIn('roles.name', ['admin', 'instructor'])
    ->select('users.id', 'users.name', 'users.email', 'roles.name as role')
    ->get();
foreach ($admins as $a) {
    echo $a->name . ' (' . $a->email . ') - Role: ' . $a->role . PHP_EOL;
}
