<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Str;

class GenerateIntegrationToken extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'integration:generate-token {email=integration@trilogika.id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate API Token for Integration Service (Web Utama)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $email = $this->argument('email');
        
        $this->info("Generating token for user: {$email}");

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'System Integration Bot',
                'password' => bcrypt(Str::random(32)),
            ]
        );
        
        // Ensure user has no conflicting roles if needed, or assign a specific one.
        // For now, standard user with Sanctum token is enough as per our logic (it consumes public/protected APIs).

        $token = $user->createToken('IntegrationToken')->plainTextToken;

        $this->info("Token Generated Successfully:");
        $this->line($token);
        $this->info("Please save this token to the .env of the Main Web Project (LMS_API_TOKEN).");
    }
}
