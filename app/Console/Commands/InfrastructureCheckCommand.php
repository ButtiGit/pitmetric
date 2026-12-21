<?php

namespace App\Console\Commands;

use App\Mail\InfrastructureAlertMail;
use App\Services\StudioInfrastructureAlerts;
use App\Services\StudioSiteDiagnostics;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Signature('pitmetric:infrastructure-check {--test-email : Send a test alert to the configured operator without changing incident state}')]
#[Description('Check infrastructure and publish confirmed incident and recovery alerts')]
final class InfrastructureCheckCommand extends Command
{
    public function handle(StudioSiteDiagnostics $diagnostics, StudioInfrastructureAlerts $alerts): int
    {
        try {
            if ($this->option('test-email')) {
                $recipient = $alerts->recipient();
                if ($recipient === null) {
                    $this->error('Configure an authorized infrastructure alert recipient and an SMTP or Resend mailer.');

                    return self::FAILURE;
                }
                Mail::to($recipient)->send(new InfrastructureAlertMail(['Test di ricezione degli avvisi PitMetric (nessun incidente).']));
                $this->info('Test submitted to the mail transport. Confirm receipt.');

                return self::SUCCESS;
            }

            if (! $alerts->ready()) {
                $this->error('Infrastructure alert tables are missing. Run the deployment migrations.');

                return self::FAILURE;
            }
            $now = now()->getTimestamp();
            $created = $alerts->record($diagnostics->infrastructure(), $now);
            $alerts->prune($now);
            $delivered = $alerts->deliver($now);
            $this->info("Infrastructure checked; {$created} confirmed transitions.");

            return $delivered ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            Log::warning('PitMetric infrastructure check failed.');
            $this->error('Infrastructure check failed. Verify the database and application logs.');

            return self::FAILURE;
        }
    }
}
