<?php

declare(strict_types=1);

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 *
 * @return array<string, array{    // Import name as key, description of the imported file as value
 *     path: string,               // Logical, relative or absolute path to the file
 *     type?: 'js'|'css'|'json',   // Type of the file, defaults to 'js'
 *     entrypoint?: bool,          // Whether the file is an entrypoint, for 'js' only
 * }|array{
 *     version: string,            // Version of the remote package
 *     package_specifier?: string, // Remote "package-name/path" specifier, defaults to the import name
 *     type?: 'js'|'css'|'json',
 *     entrypoint?: bool,
 *     esm?: bool,                 // Whether jsDelivr's ESM build is used, defaults to true
 * }>
 */
return [
    '@formatjs/fast-memoize' => ['version' => '2.2.7'],
    '@formatjs/icu-messageformat-parser' => ['version' => '2.11.4'],
    '@formatjs/icu-skeleton-parser' => ['version' => '1.8.16'],
    '@hotwired/stimulus' => ['version' => '3.2.2'],
    '@hotwired/turbo' => ['version' => '8.0.23'],
    '@popperjs/core' => ['version' => '2.11.8'],
    '@sentry/browser' => ['version' => '11.30.0'],
    '@sentry/browser-utils' => ['version' => '11.30.0'],
    '@sentry/conventions/attributes' => ['version' => '0.39.0'],
    '@sentry/conventions/metrics' => ['version' => '0.39.0'],
    '@sentry/conventions/op' => ['version' => '0.39.0'],
    '@sentry/core' => ['version' => '11.30.0'],
    '@sentry/core/browser' => ['version' => '11.30.0'],
    '@sentry/feedback' => ['version' => '11.30.0'],
    '@sentry/replay' => ['version' => '11.30.0'],
    '@sentry/replay-canvas' => ['version' => '11.30.0'],
    '@symfony/stimulus-bundle' => ['path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js'],
    '@symfony/ux-translator' => ['path' => './vendor/symfony/ux-translator/assets/dist/translator_controller.js'],
    'bootstrap' => ['version' => '5.3.9'],
    'bootstrap-icons/font/bootstrap-icons.min.css' => ['version' => '1.13.2', 'type' => 'css'],
    'bootstrap/dist/css/bootstrap.min.css' => ['version' => '5.3.9', 'type' => 'css'],
    'intl-messageformat' => ['version' => '10.7.18'],
    'molshoop' => ['path' => './assets/molshoop.ts', 'entrypoint' => true],
    'quiz' => ['path' => './assets/quiz.ts', 'entrypoint' => true],
    'tslib' => ['version' => '2.9.1'],
    'web-vitals' => ['version' => '6.2.3'],
];
