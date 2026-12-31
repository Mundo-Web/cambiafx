<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\Facility;
use App\Models\General;
use App\Models\LandingHome;
use App\Models\Service;
use App\Models\Social;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use SoDe\Extend\Crypto;
use SoDe\Extend\Text;

class ComplaintController extends BasicController
{
    public $reactView = 'LibroDeReclamaciones';
    public $reactRootView = 'public';
    public $model = Complaint::class;


    public function setReactViewProperties(Request $request)
    {
        $landing = LandingHome::where('correlative', 'like', 'page_contact%')->get();
        $sedes = Facility::where('visible', true)->where('status', true)->get();
        $terms = General::where('correlative', '=', 'terms_conditions')->first();
        $services = Service::where('status', true)->where('visible', true)->get();
        $whatsapp = Social::where('status', true)->where('visible', true)->where('description', '=', 'WhatsApp')->first();
        return [
            'landing' => $landing,
            'sedes' => $sedes,
            'whatsapp' => $whatsapp,
            'servicios' => $services,
            'terms' => $terms,
        ];
    }

    public function store(Request $request)
    {
        if ($request->filled('website')) {
            return response()->json(['success' => false, 'message' => 'Solicitud inválida.'], 422);
        }

        if (!\App\Http\Services\TurnstileService::verify($request->input('cf_turnstile_response'), 'complaint', $request->ip())) {
            return response()->json(['success' => false, 'message' => 'No pudimos verificar que seas humano. Intenta nuevamente.'], 422);
        }

        $validated = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellido' => 'required|string|max:100',
            'tipoDocumento' => 'required|in:dni,ce,pasaporte,ruc',
            'numeroDocumento' => 'required|string|max:20',
            'telefono' => 'required|string|max:20',
            'email' => ['required', 'email:rfc', 'max:100', new \App\Rules\SafeEmail()],
            'direccion' => 'required|string|max:255',
            'departamento' => 'required|string|max:100',
            'provincia' => 'required|string|max:100',
            'distrito' => 'required|string|max:100',
            'sede' => 'nullable|string|max:100',
            'servicio' => 'required|string|max:100',
            'tipoReclamo' => 'required|in:queja,reclamo',
            'fechaIncidente' => 'required|date',
            'detalleReclamo' => 'required|string|min:10|max:5000',
            'pedido' => 'required|string|min:10|max:5000',
            'aceptaTerminos' => 'required|accepted',
            'archivos' => 'nullable|array|max:5',
            'archivos.*' => 'file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
        ]);

        try {
            // Crear el reclamo
            $complaint = Complaint::create([
                'nombre' => $validated['nombre'],
                'apellido' => $validated['apellido'],
                'tipo_documento' => $validated['tipoDocumento'],
                'numero_documento' => $validated['numeroDocumento'],
                'telefono' => $validated['telefono'],
                'email' => $validated['email'],
                'direccion' => $validated['direccion'],
                'departamento' => $validated['departamento'],
                'provincia' => $validated['provincia'],
                'distrito' => $validated['distrito'],
                'sede' => $validated['sede'],
                'servicio' => $validated['servicio'],
                'tipo_reclamo' => $validated['tipoReclamo'],
                'fecha_incidente' => $validated['fechaIncidente'],
                'hora_incidente' => $request->input('horaIncidente'),
                'detalle_reclamo' => $validated['detalleReclamo'],
                'pedido' => $validated['pedido'],
                'autoriza_notificacion' => $request->boolean('autorizaNotificacion'),
                'acepta_terminos' => true,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
            $snake_case = Text::camelToSnakeCase(str_replace('App\\Models\\', '', $this->model));
            // Manejo de archivos adjuntos (nueva forma consistente)
            if ($request->hasFile('archivos')) {
                $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
                $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
                foreach ($request->file('archivos') as $file) {
                    if ($file->isValid()) {
                        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
                        $mime = strtolower((string) $file->getMimeType());
                        if (!in_array($ext, $allowedExts, true) || !in_array($mime, $allowedMimes, true) || $file->getSize() > 5 * 1024 * 1024) {
                            continue;
                        }
                        $uuid = Crypto::randomUUID();
                        $path = "files/{$snake_case}/{$uuid}.{$ext}";
                        Storage::put($path, file_get_contents($file->getRealPath()));
                        $ruta_archivo = "{$uuid}.{$ext}";

                        ComplaintAttachment::create([
                            'complaint_id' => $complaint->id,
                            'nombre_archivo' => basename($file->getClientOriginalName()),
                            'ruta_archivo' => $ruta_archivo,
                            'mime_type' => $mime,
                            'tamanio' => $file->getSize(),
                        ]);
                    }
                }
            }

            // Enviar notificaciones usando NotificationHelper
            \App\Helpers\NotificationHelper::sendClaimNotification($complaint);

            return response()->json([
                'success' => true,
                'numero_reclamo' => $complaint->numero_reclamo,
                'message' => 'Reclamo registrado exitosamente'
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('COMPLAINT_STORE_ERROR', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Error al procesar el reclamo. Intenta nuevamente.'
            ], 500);
        }
    }
}
