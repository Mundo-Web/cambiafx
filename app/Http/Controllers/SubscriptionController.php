<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Notifications\SubscriptionNotification;
use App\Services\EmailNotificationService;
use Illuminate\Http\Request;
use SoDe\Extend\Text;

class SubscriptionController extends BasicController
{
    public $model = Subscription::class;

    public function beforeSave(Request $request)
    {
        if ($request->filled('website')) {
            throw new \Exception('Solicitud inválida.');
        }

        $validated = $request->validate([
            'email' => 'required|email:rfc|max:320',
        ]);

        $email = strtolower(trim($validated['email']));
        $provider = Text::getEmailProvider($email);
        $subscription = $this->model::select('id')->where('description', $email)->first();
        return [
            'id' => $subscription->id ?? null,
            'name' => $provider,
            'description' => $email
        ];
    }

    public function afterSave(Request $request, $jpa, ?bool $isNew)
    {
        if ($isNew) {
            $jpa->notify(new SubscriptionNotification($jpa));
        }
    }
}
