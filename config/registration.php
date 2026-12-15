<?php

// Public self-registration at /register. The rules are applied by App\Services\RegistrationGate.
$enabled = env('REGISTRATION_ENABLED');

return [

    /*
    | REGISTRATION_ENABLED: whether people may sign up once a manager account exists.
    | Unset: open outside production (local development and tests keep working as before)
    | and closed in production. An unrecognised value counts as closed (fail safe).
    */
    'enabled' => $enabled === null
        ? env('APP_ENV', 'production') !== 'production'
        : (filter_var($enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false),

    /*
    | INITIAL_MANAGER_EMAIL: first-time setup. While no manager account exists, only this
    | email address may register, and it becomes the manager. Compared case-insensitively
    | after trimming. Ignored once a manager exists.
    */
    'initial_manager_email' => env('INITIAL_MANAGER_EMAIL'),

];
