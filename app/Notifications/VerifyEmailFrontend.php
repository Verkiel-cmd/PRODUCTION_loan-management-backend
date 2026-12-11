<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;

class VerifyEmailFrontend extends VerifyEmail

{
    protected function verificationUrl($notifiable)
    {
        $expires = now()
        ->addMinutes((int) config('links.verification_expire_minutes', 60))
        ->getTimestamp();

        $frontend = rtrim((string) config('links.frontend_url'), '/');

        $url = $frontend.'/verify-email?'.http_build_query([
                    'id'      => $notifiable->getKey(),
                    'hash'    => sha1($notifiable->getEmailForVerification()),
                    'expires' => $expires,
                ]);

                return $url.'&signature='.hash_hmac('sha256', $url, app('encrypter')->getKey());
            }
        }