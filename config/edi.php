<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default EDI Transport Driver
    |--------------------------------------------------------------------------
    | Supported: "aggregator_api", "sandbox"
    */
    'default_driver' => env('EDI_DRIVER', 'aggregator_api'),

    /*
    |--------------------------------------------------------------------------
    | Sandbox Fallback
    |--------------------------------------------------------------------------
    | When true, tenants without a live EdiConnection (or with sandbox_mode=true)
    | will simulate delivery locally so dev/testing works without paid credentials.
    | Set EDI_ALLOW_SANDBOX_FALLBACK=false in production to require live API keys.
    */
    'allow_sandbox_fallback' => env('EDI_ALLOW_SANDBOX_FALLBACK', true),

    /*
    |--------------------------------------------------------------------------
    | HTTP Client Defaults
    |--------------------------------------------------------------------------
    */
    'timeout_seconds' => (int) env('EDI_TIMEOUT_SECONDS', 20),

    /*
    |--------------------------------------------------------------------------
    | Supported API Aggregator Presets
    |--------------------------------------------------------------------------
    */
    'providers' => [
        'aggregator_api' => 'Generic REST EDI Aggregator',
        'inttra'         => 'INTTRA (E2open Ocean EDI)',
        'cargosmart'     => 'CargoSmart EDI API',
        'descartes'      => 'Descartes GLN / Cargo-IMP API',
        'orderful'       => 'Orderful EDI API',
        'cleo'           => 'Cleo Integration Cloud',
    ],
];
