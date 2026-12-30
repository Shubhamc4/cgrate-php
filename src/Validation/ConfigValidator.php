<?php

declare(strict_types=1);

namespace CGrate\Php\Validation;

use CGrate\Php\Config\CGrateConfig;
use CGrate\Php\Exceptions\ValidationException;
use SensitiveParameter;

/**
 * Validator for CGrate configuration.
 *
 * Validates configuration values to ensure all required settings
 * are properly configured before initializing the API client.
 */
final class ConfigValidator
{
    /** @var string[] */
    private static array $requiredKeys = [
        'username',
        'password',
        'endpoint',
        'testEndpoint',
    ];

    /** @var string[] */
    private static array $allowedHosts = [
        '543.cgrate.co.zm',
        'test.543.cgrate.co.zm',
    ];

    /**
     * Validate CGrate configuration.
     *
     * @param  array<string, mixed>  $config  The configuration array to validate
     * @return array{username:string,password:string,endpoint:string,testEndpoint:string,testMode:bool,
     *        timeout:int|null,options:array<string,mixed>}
     *        The validated and normalized configuration
     *
     * @throws ValidationException If configuration is invalid
     */
    public static function validate(#[SensitiveParameter] array $config): array
    {
        $errors = self::typeErrors($config);

        if (! empty($errors)) {
            throw ValidationException::withErrors($errors);
        }

        $config = self::prepareForValidation($config);

        foreach (self::$requiredKeys as $key) {
            if (! isset($config[$key]) || empty($config[$key])) {
                $errors[$key] = "The '{$key}' configuration value is required";
            }
        }

        if (isset($config['endpoint']) && ! filter_var($config['endpoint'], FILTER_VALIDATE_URL)) {
            $errors['endpoint'] = 'The endpoint must be a valid URL';
        }

        if (isset($config['testEndpoint']) && ! filter_var($config['testEndpoint'], FILTER_VALIDATE_URL)) {
            $errors['testEndpoint'] = 'The test endpoint must be a valid URL';
        }

        $testMode = $config['testMode'] ?? false;

        if (! $testMode && isset($config['endpoint']) && parse_url($config['endpoint'], PHP_URL_SCHEME) !== 'https') {
            $errors['endpoint'] = 'The production endpoint must use HTTPS';
        }

        if (isset($config['endpoint']) && ! self::isAllowedHost($config['endpoint'])) {
            $errors['endpoint'] = 'The endpoint host is not an allowed CGrate domain';
        }

        if (isset($config['testEndpoint']) && ! self::isAllowedHost($config['testEndpoint'])) {
            $errors['testEndpoint'] = 'The test endpoint host is not an allowed CGrate domain';
        }

        if (! empty($errors)) {
            throw ValidationException::withErrors($errors);
        }

        return [
            'username' => $config['username'],
            'password' => $config['password'],
            'endpoint' => $config['endpoint'],
            'testEndpoint' => $config['testEndpoint'],
            'testMode' => $testMode,
            'timeout' => $config['timeout'] ?? null,
            // Without exceptions a failed call would look like an answer
            'options' => ['exceptions' => true] + ($config['options'] ?? []) + CGrateConfig::getDefaultOptions($testMode),
        ];
    }

    /**
     * Check the types of the given values, missing ones are checked later.
     *
     * @param  array<string, mixed>  $config  The raw configuration array
     * @return array<string, string> The errors
     */
    private static function typeErrors(#[SensitiveParameter] array $config): array
    {
        $errors = [];

        foreach (self::$requiredKeys as $key) {
            if (isset($config[$key]) && ! is_string($config[$key])) {
                $errors[$key] = "The '{$key}' configuration value must be a string";
            }
        }

        if (array_key_exists('testMode', $config) && ! is_bool($config['testMode'])) {
            $errors['testMode'] = 'The test mode must be true or false';
        }

        if (array_key_exists('options', $config) && ! is_array($config['options'])) {
            $errors['options'] = 'The options must be an array';
        }

        if (isset($config['timeout']) && (! is_int($config['timeout']) || $config['timeout'] < 1)) {
            $errors['timeout'] = 'The timeout must be a whole number of seconds, 1 or more';
        }

        return $errors;
    }

    /**
     * Trim and sanitize all string config values before validation.
     * Credentials are XML-escaped to prevent injection in SOAP headers.
     *
     * @param  array<string, mixed>  $config  The raw configuration array
     * @return array<string, mixed> The cleaned configuration array
     */
    private static function prepareForValidation(#[SensitiveParameter] array $config): array
    {
        foreach ($config as $key => $value) {
            if (is_string($value)) {
                $config[$key] = trim($value);
            }
        }

        if (isset($config['username'])) {
            $config['username'] = htmlspecialchars($config['username'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
        }

        if (isset($config['password'])) {
            $config['password'] = htmlspecialchars($config['password'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
        }

        return $config;
    }

    /**
     * Check if the host of the given URL is in the CGrate allowed hosts list.
     *
     * @param  string  $url  The URL to check
     * @return bool True if the host is allowed
     */
    private static function isAllowedHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        foreach (self::$allowedHosts as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
