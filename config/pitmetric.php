<?php

$editorEmails = array_values(array_filter(array_map(
    static fn (string $email): string => strtolower(trim($email)),
    explode(',', (string) env('PITMETRIC_EDITOR_EMAILS', '')),
)));

return [
    'update_editor_emails' => $editorEmails,
    'backup_admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('PITMETRIC_BACKUP_ADMIN_EMAILS', '')),
    ))),
    'infrastructure_alert_email' => env('PITMETRIC_INFRA_ALERT_EMAIL', ''),
    'backup_exchange' => env('PITMETRIC_BACKUP_EXCHANGE', storage_path('backup-exchange')),
    'calendar_timezone' => env('PITMETRIC_CALENDAR_TIMEZONE', 'Europe/Rome'),
    'android_apk_url' => 'https://github.com/ButtiGit/pitmetric/releases/download/android-latest/PitMetric.apk',
];
