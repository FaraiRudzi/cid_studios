<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseAuthLogin;
use SensitiveParameter;

class Login extends BaseAuthLogin
{
    protected string $view = 'filament.pages.auth.login';

    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            'email' => mb_strtolower(trim((string) $data['email'])),
            'password' => $data['password'],
        ];
    }
}
