<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\StatusReportController;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('supabase:keep-alive')]
#[Description('Ping Supabase PostgreSQL with a lightweight query to prevent free-tier auto-pause')]
class KeepAliveSupabase extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        try {
            $latencyMs = StatusReportController::pingSupabaseDatabase();
            $this->info("Supabase active (latency: {$latencyMs} ms).");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            Log::warning('Supabase keep-alive command failed.', [
                'error' => $exception->getMessage(),
            ]);
            $this->error("Supabase keep-alive failed: {$exception->getMessage()}");

            return self::FAILURE;
        }
    }
}
