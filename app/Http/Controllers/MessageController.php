<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\General;
use App\Models\AdminNotifiable;
use App\Http\Requests\StoreMessageRequest;
use App\Http\Requests\UpdateMessageRequest;
use App\Notifications\MessageContactNotification;
use App\Notifications\AdminContactNotification;
use App\Helpers\NotificationHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MessageController extends BasicController
{
    public $model = Message::class;

    public function beforeSave(Request $request): array
    {
        if ($request->filled('website')) {
            throw new \Exception('Solicitud inválida.');
        }

        if (!\App\Http\Services\TurnstileService::verify($request->input('cf_turnstile_response'), 'contact', $request->ip())) {
            throw new \Exception('No pudimos verificar que seas humano. Intenta nuevamente.');
        }

        $messages = [
            'name.required' => 'El nombre es obligatorio.',
            'name.string' => 'El nombre debe ser una cadena de texto.',
            'email.email' => 'El correo electrónico debe tener el formato user@domain.com.',
            'email.max' => 'El correo electrónico no debe exceder los 320 caracteres.',
            'phone.string' => 'El teléfono debe ser una cadena de texto.',
            'contact_type.string' => 'El tipo de contacto debe ser una cadena de texto.',
            'ruc.string' => 'El RUC debe ser una cadena de texto.',
            'description.required' => 'El mensaje es obligatorio.',
            'description.string' => 'El mensaje debe ser una cadena de texto.'
        ];

        // Validación estricta de los datos con límites de longitud
        $validatedData = $request->validate([
            'name' => 'required|string|max:150',
            'email' => ['nullable', 'email:rfc', 'max:320', new \App\Rules\SafeEmail()],
            'phone' => 'nullable|string|max:30',
            'contact_type' => 'nullable|string|max:50',
            'ruc' => 'nullable|string|max:20',
            'subject' => 'required|string|max:200',
            'description' => 'required|string|max:5000',
        ], $messages);

        Log::info('MessageController::beforeSave - Validación OK', [
            'contact_type' => $validatedData['contact_type'] ?? 'unknown',
            'ip' => $request->ip(),
        ]);

        return $validatedData;
    }

    public function afterSave(Request $request, object $jpa, ?bool $isNew)
    {
        try {
            Log::info('MessageController - Iniciando envío de notificaciones', [
                'message_id' => $jpa->id,
                'client_email' => $jpa->email,
                'contact_type' => $jpa->contact_type ?? 'unknown',
                'name' => $jpa->name
            ]);

            // Enviar notificación al cliente y al administrador usando el helper
            NotificationHelper::sendContactNotification($jpa);

            Log::info('MessageController - Notificaciones enviadas exitosamente');

        } catch (\Exception $e) {
            Log::error('MessageController - Error al enviar notificaciones de contacto', [
                'message_id' => $jpa->id ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }
}
