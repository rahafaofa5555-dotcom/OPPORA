<?php

/*
 * OPPORA deployment settings. Every value comes from .env, so development,
 * tests, staging and production can differ without code changes.
 */
return [

    /*
     * Reverse proxies whose X-Forwarded-For and X-Forwarded-Proto headers are
     * trusted: a comma-separated list of IP addresses or CIDR ranges. Empty
     * means no proxy is trusted (development and tests). On alwaysdata, set
     * it to the address the HTTP proxy connects from, measured on the server.
     */
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    /*
     * Brute-force protection for the guest authentication forms.
     * The per-IP limits are generous because many testers may share
     * one university network address.
     */
    'rate_limits' => [
        'login_per_minute' => (int) env('LOGIN_ATTEMPTS_PER_MINUTE', 5),
        'login_ip_per_minute' => (int) env('LOGIN_IP_ATTEMPTS_PER_MINUTE', 60),
        'register_per_hour' => (int) env('REGISTRATIONS_PER_HOUR', 30),
    ],

    /*
     * oppora:backup writes one folder per run with a consistent SQLite
     * snapshot, the CV files and a manifest. Unchanged CVs are hard-linked
     * to the previous set, so they take no extra disk space.
     */
    'backups' => [
        'path' => env('OPPORA_BACKUP_PATH', storage_path('app/backups')),
        'keep' => (int) env('OPPORA_BACKUP_KEEP', 7),
        'min_keep' => (int) env('OPPORA_BACKUP_MIN_KEEP', 3),
        'max_mb' => (int) env('OPPORA_BACKUP_MAX_MB', 300),
    ],

];
