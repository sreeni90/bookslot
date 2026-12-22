<?php

namespace App\Http\Requests;

use App\Http\Middleware\RequireSecureTransport;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class InstallRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('owner_email');
        $url = $this->input('app_url');
        if (is_string($url)) {
            $url = rtrim($url, '/');
            $parts = parse_url($url);
            if (is_array($parts) && isset($parts['scheme'], $parts['host'])
                && array_diff(array_keys($parts), ['scheme', 'host', 'port']) === []) {
                $scheme = strtolower($parts['scheme']);
                $port = $parts['port'] ?? null;
                $url = $scheme.'://'.strtolower($parts['host'])
                    .($port && $port !== ($scheme === 'https' ? 443 : 80) ? ':'.$port : '');
            }
        }

        $this->merge([
            'owner_email' => is_string($email) ? User::normalizeEmail($email) : $email,
            'app_url' => $url,
        ]);
    }

    public function rules(): array
    {
        return [
            'app_name' => ['required', 'string', 'max:60', 'regex:/^[^"\\\\$\r\n]+$/'],
            'app_url' => ['required', 'url:http,https', 'max:255'],
            'db_driver' => ['required', Rule::in(['mysql', 'mariadb'])],
            'db_host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.:-]+$/D'],
            'db_port' => ['required', 'integer', 'between:1,65535'],
            'db_database' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_$-]+$/'],
            'db_username' => ['required', 'string', 'max:80'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:255'],
            'owner_password' => ['required', 'confirmed', 'max:1024', Password::min(12)->mixedCase()->numbers()],
            'workspace_name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone:all'],
            'mail_host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.:-]+$/D'],
            'mail_port' => ['nullable', 'required_with:mail_host', 'integer', 'between:1,65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_scheme' => ['nullable', Rule::in(['smtp', 'smtps'])],
            'mail_from_address' => ['nullable', 'required_with:mail_host', 'email', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $validator->errors()->has('app_url')) {
                $url = $this->string('app_url')->toString();
                $parts = parse_url($url);
                if (! isset($parts['scheme'], $parts['host'])
                    || array_diff(array_keys($parts), ['scheme', 'host', 'port']) !== []) {
                    $validator->errors()->add('app_url', 'Enter only the site origin, with no path, credentials, query or fragment.');
                } elseif ($parts['scheme'] !== 'https' && (! RequireSecureTransport::isLoopback($this)
                    || ! in_array($parts['host'], ['localhost', '127.0.0.1', '[::1]'], true))) {
                    $validator->errors()->add('app_url', 'Use the HTTPS address of this installation.');

                }
            }

            foreach (['db_username', 'db_password', 'mail_username', 'mail_password'] as $field) {
                $value = $this->input($field);
                if (is_string($value) && preg_match('/[\x00-\x1f\x7f]/', $value)) {
                    $validator->errors()->add($field, 'Control characters are not supported in this field.');
                }
            }
        }];
    }
}
