<?php

namespace App\Http\Services;

use Illuminate\Support\Facades\Http;

class ReCaptchaService extends BasicService
{
  static function verify($token)
  {
    if (!is_string($token) || trim($token) === '') {
      return false;
    }

    $secret = config('services.recaptcha.secret', env('RECAPTCHA_SECRET_KEY'));
    if (!$secret) {
      return false;
    }

    $url = 'https://www.google.com/recaptcha/api/siteverify';

    try {
      $response = Http::timeout(5)->asForm()->post($url, [
        'secret' => $secret,
        'response' => $token
      ]);
      $data = $response->json();
      return ($data['success'] ?? false) === true;
    } catch (\Throwable $th) {
      return false;
    }
  }
}
