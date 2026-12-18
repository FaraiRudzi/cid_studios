<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    protected string $view = 'filament.pages.auth.request-password-reset';

    protected function getCredentialsFromFormData(array $data): array
    {
        return [
            'email' => mb_strtolower(trim((string) $data['email'])),
        ];
    }

    protected function getFailureNotification(string $status): ?Notification
    {
        return $this->getGenericResetNotification();
    }

    protected function getSentNotification(string $status): ?Notification
    {
        return $this->getGenericResetNotification();
    }

    private function getGenericResetNotification(): Notification
    {
        return Notification::make()
            ->title('If an account exists for that email, reset instructions will be sent.')
            ->success();
    }
}
