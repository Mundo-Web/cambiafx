<?php

namespace App\Http\Controllers;

use App\Http\Classes\dxResponse;
use App\Models\Aboutus;
use App\Models\Appointment;
use App\Models\Complaint;
use App\Models\dxDataGrid;
use App\Models\General;
use App\Models\Message;
use App\Models\Service;
use App\Models\Slider;
use App\Models\Social;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use SoDe\Extend\Crypto;
use SoDe\Extend\Response;
use SoDe\Extend\Text;

use Illuminate\Support\Str;


class PublicController extends Controller
{
    public $model = Model::class;
    public $softDeletion = true;
    public $reactView = 'Home';
    public $reactRootView = 'admin';
    public $imageFields = [];
    public $videoFields = []; // Nuevo: Campos para videos

    public $prefix4filter = null;
    public $throwMediaError = false;
    public $reactData = null;
    public $with4get = [];

    public function get(Request $request, string $id)
    {
        $response = Response::simpleTryCatch(function () use ($id) {
            $jpa  = $this->model::with($this->with4get)->find($id);
            if (!$jpa) throw new Exception('El pedido que buscas no existe');
            return $jpa;
        });
        return \response($response->toArray(), $response->status);
    }

    protected function isSafeIdentifier(string $value): bool
    {
        return (bool) preg_match('/^[a-zA-Z_][a-zA-Z0-9_.]*$/', $value);
    }

    protected function sanitizeMediaFilename(string $uuid): string
    {
        $safe = basename($uuid);
        if ($safe !== $uuid || str_contains($safe, '..') || !preg_match('/^[a-zA-Z0-9._-]+$/', $safe)) {
            throw new Exception('Nombre de archivo inválido');
        }
        return $safe;
    }

    public function media(Request $request, string $uuid)
    {

        try {
            $uuid = $this->sanitizeMediaFilename($uuid);
            $snake_case = Text::camelToSnakeCase(str_replace('App\\Models\\', '', $this->model));
            if ($snake_case === 'item_image' || $snake_case === 'item_color') {
                $snake_case = 'item';
            }

            if (Text::has($uuid, '.')) {
                $route = "images/{$snake_case}/{$uuid}";
            } else {
                $route = "images/{$snake_case}/{$uuid}.img";
            }
            $content = Storage::get($route);
            if (!$content) throw new Exception('Imagen no encontrado');

            $mimeType = Storage::mimeType($route) ?: null;
            if (!$mimeType || $mimeType === 'application/octet-stream') {
                $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
                if ($finfo) {
                    $detected = finfo_buffer($finfo, $content) ?: null;
                    if ($detected) {
                        $mimeType = $detected;
                    }
                    finfo_close($finfo);
                }
            }
            if (!$mimeType) {
                $mimeType = 'application/octet-stream';
            }
            $targetWidth = $request->query('w');

            if ($targetWidth && is_numeric($targetWidth)) {
                $targetWidth = max(16, min(2048, (int) $targetWidth));

                try {
                    $imageResource = @imagecreatefromstring($content);
                    if ($imageResource !== false) {
                        $originalWidth = imagesx($imageResource) ?: 0;
                        $originalHeight = imagesy($imageResource) ?: 0;

                        if ($originalWidth > 0 && $originalHeight > 0 && $originalWidth > $targetWidth) {
                            $ratio = $targetWidth / $originalWidth;
                            $calculatedHeight = (int) max(1, round($originalHeight * $ratio));

                            $resized = function_exists('imagescale')
                                ? imagescale($imageResource, $targetWidth, $calculatedHeight, IMG_BICUBIC)
                                : null;

                            if ($resized === false || $resized === null) {
                                $resized = imagecreatetruecolor($targetWidth, $calculatedHeight);
                                if ($resized !== false && $resized !== null) {
                                    imagealphablending($resized, false);
                                    imagesavealpha($resized, true);
                                    imagecopyresampled(
                                        $resized,
                                        $imageResource,
                                        0,
                                        0,
                                        0,
                                        0,
                                        $targetWidth,
                                        $calculatedHeight,
                                        $originalWidth,
                                        $originalHeight
                                    );
                                }
                            }

                            if ($resized !== false && $resized !== null) {
                                ob_start();

                                if (str_contains($mimeType, 'png') && function_exists('imagepng')) {
                                    imagealphablending($resized, false);
                                    imagesavealpha($resized, true);
                                    imagepng($resized, null, 6);
                                    $mimeType = 'image/png';
                                } elseif (str_contains($mimeType, 'gif') && function_exists('imagegif')) {
                                    imagegif($resized);
                                    $mimeType = 'image/gif';
                                } elseif (function_exists('imagewebp')) {
                                    imagealphablending($resized, true);
                                    imagesavealpha($resized, true);
                                    imagewebp($resized, null, 82);
                                    $mimeType = 'image/webp';
                                } else {
                                    imagejpeg($resized, null, 82);
                                    $mimeType = 'image/jpeg';
                                }

                                $content = ob_get_clean() ?: $content;
                                imagedestroy($resized);
                            }

                            imagedestroy($imageResource);
                        } elseif ($imageResource !== false) {
                            imagedestroy($imageResource);
                        }
                    }
                } catch (\Throwable $e) {
                    // Fallback silently to original content if resizing fails
                }
            }

            return response($content, 200, [
                'Content-Type' => $mimeType,
                'Cache-Control' => 'public, max-age=31536000, immutable'
            ]);
        } catch (\Throwable $th) {

            $content = Storage::get('utils/cover-404.svg');
            $status = 200;
            if ($this->throwMediaError) return null;
            return response($content, $status, [
                'Content-Type' => 'image/svg+xml'
            ]);
        }
    }

    public function video(Request $request, string $uuid)
    {

        try {
            $snake_case = Text::camelToSnakeCase(str_replace('App\\Models\\', '', $this->model));
            if ($snake_case === 'item_image' || $snake_case === 'item_color') {
                $snake_case = 'item';
            }

            if (Text::has($uuid, '.')) {
                $route = "videos/{$snake_case}/{$uuid}";
            } else {
                $route = "videos/{$snake_case}/{$uuid}.mp4";
            }
            $content = Storage::get($route);
            if (!$content) throw new Exception('Imagen no encontrado');
            return response($content, 200, [
                'Content-Type' => 'application/octet-stream'
            ]);
        } catch (\Throwable $th) {

            $content = Storage::get('utils/cover-404.svg');
            $status = 200;
            if ($this->throwMediaError) return null;
            return response($content, $status, [
                'Content-Type' => 'image/svg+xml'
            ]);
        }
    }

    public function file(Request $request, string $uuid)
    {

        try {
            $snake_case = Text::camelToSnakeCase(str_replace('App\\Models\\', '', $this->model));
            if ($snake_case === 'item_image' || $snake_case === 'item_color') {
                $snake_case = 'item';
            }

            if (Text::has($uuid, '.')) {
                $route = "files/{$snake_case}/{$uuid}";
            } else {
                $route = "files/{$snake_case}/{$uuid}.mp4";
            }
            $content = Storage::get($route);
            if (!$content) throw new Exception('Imagen no encontrado');
            return response($content, 200, [
                'Content-Type' => 'application/octet-stream'
            ]);
        } catch (\Throwable $th) {

            $content = Storage::get('utils/cover-404.svg');
            $status = 200;
            if ($this->throwMediaError) return null;
            return response($content, $status, [
                'Content-Type' => 'image/svg+xml'
            ]);
        }
    }
    public function setPaginationInstance(string $model)
    {
        return $model::select();
    }

    public function setPaginationSummary(Request $request, Builder $builder)
    {
        return [];
    }

    public function setReactViewProperties(Request $request)
    {
        return [];
    }

    public function reactView(Request $request)
    {
        $properties = [];
        
        // Only fetch user permissions if authenticated
        if (Auth::check()) {
            $user = Auth::user();
            $user->getAllPermissions();
            $properties['session'] = $user;
        }

        // Use a database transaction to reuse the same connection for all queries
        DB::connection()->transaction(function() use (&$properties) {
            // Execute all queries within the same connection
            $properties['messagesCount'] = Message::where('status', true)->where('seen', false)->count();
            $properties['citasCount'] = Appointment::where('status', true)->where('seen', false)->count();
            $properties['reclamosCount'] = Complaint::where('estado', '=', 'pendiente')->count();
            $properties['linkWhatsApp'] = Social::where('description', '=', 'WhatsApp')->first();
            $properties['randomImage'] = Service::where('status', true)->where('visible', true)->inRandomOrder()->first();
        });
        
        $properties['global'] = [
                'PUBLIC_RSA_KEY' => Controller::$PUBLIC_RSA_KEY,
                'APP_NAME' => env('APP_NAME', 'Trasciende'),
                'APP_URL' => env('APP_URL'),
                'APP_DOMAIN' => env('APP_DOMAIN'),
                'APP_CORRELATIVE' => env('APP_CORRELATIVE'),
                'APP_PROTOCOL' => env('APP_PROTOCOL', 'https'),
                'GMAPS_API_KEY' => env('GMAPS_API_KEY')
        ];
        $reactViewProperties = $this->setReactViewProperties($request);
        if (\is_array($reactViewProperties)) {
            foreach ($this->setReactViewProperties($request) as $key => $value) {
                $properties[$key] = $value;
            }
        } else {
            return $reactViewProperties;
        }
        return Inertia::render($this->reactView, $properties)
            ->rootView($this->reactRootView)
            ->withViewData('data', $this->reactData ?? []);
    }

    public function paginate(Request $request): HttpResponse|ResponseFactory
    {
        $response = new dxResponse();
        try {

            $langId = app('current_lang_id');
            //$instance = $this->setPaginationInstance($this->model);
            // Obtener los with desde el request (si no se envían, será un array vacío)
            $withRelations = $request->has('with')
                ? array_values(array_filter(array_map('trim', explode(',', (string) $request->with)), fn($r) => $this->isSafeIdentifier($r)))
                : [];

            // Aplicar with dinámicamente
            $instance = $this->setPaginationInstance($this->model)->with($withRelations);

            $selector = null;
            if ($request->group != null) {
                [$grouping] = $request->group;
                $selector = (string) ($grouping['selector'] ?? '');
                if (!$this->isSafeIdentifier($selector)) {
                    throw new Exception('Campo de agrupación inválido');
                }
                if ($this->prefix4filter && !str_contains($selector, '.')) {
                    $selector = $this->prefix4filter . '.' . $selector;
                }
                $instance = $instance->select(["{$selector} AS key"])
                    ->groupBy($selector);
            }

            if (Auth::check()) {
                $table = $this->prefix4filter ? $this->prefix4filter : (new $this->model)->getTable();
                if (Schema::hasColumn($table, 'status')) {
                    $instance->whereNotNull($this->prefix4filter ? $this->prefix4filter . '.status' : 'status');
                    $instance->where($this->prefix4filter ? $this->prefix4filter . '.status' : 'status', true);
                }
            }
            $table = $this->prefix4filter ?: (new $this->model)->getTable();
            // Solo agregar filtro lang_id si la tabla tiene esa columna
            if (\Schema::hasColumn($table, 'lang_id')) {
                $instance->where($table . '.lang_id', $langId);
            }

            if ($request->filter) {
                $instance->where(function ($query) use ($request) {
                    dxDataGrid::filter($query, $request->filter ?? [], false, $this->prefix4filter);
                });
            }


            if ($request->group == null) {
                if ($request->sort != null) {
                    foreach ($request->sort as $sorting) {
                        $sortSelector = (string) ($sorting['selector'] ?? '');
                        if (!$this->isSafeIdentifier($sortSelector)) {
                            throw new Exception('Campo de ordenamiento inválido');
                        }
                        $instance->orderBy(
                            $sortSelector,
                            !empty($sorting['desc']) ? 'DESC' : 'ASC'
                        );
                    }
                } else { //MEJORAR IMPLMENTAR ASC O DESC DESDE EL REST, PARA MEJORARLO LA INTERACTIVIDAD CON OTRAS TABLAS
                    $instance->orderBy($this->prefix4filter ? $this->prefix4filter . '.id' : 'id', 'ASC');
                }
            }

            $totalCount = 0;
            if ($request->requireTotalCount) {
                $instance4count = clone $instance;
                $instance4count->getQuery()->groups = null;
                if ($request->group != null && $selector) {
                    // When grouping, count distinct groups
                    $totalCount = $instance4count->distinct()->count($selector);
                } else {
                    // When not grouping, use the original count logic
                    if ($this->prefix4filter) {
                        $totalCount = $instance4count->distinct()->count($this->prefix4filter . '.id');
                    } else {
                        $totalCount = $instance4count->distinct()->count('id');
                    }
                }
            }

            $jpas = $request->isLoadingAll
                ? $instance->get()
                : $instance
                ->skip($request->skip ?? 0)
                ->take($request->take ?? 10)
                ->get();

            $response->status = 200;
            $response->message = 'Operación correcta';
            $response->data = $jpas;
            $response->summary = $this->setPaginationSummary($request, $instance);
            $response->totalCount = $totalCount;
        } catch (\Throwable $th) {
            $response->status = 400;
            $response->message = 'No se pudo procesar la consulta.';
        } finally {
            return response(
                $response->toArray(),
                $response->status
            );
        }
    }

    public function beforeSave(Request $request)
    {
        return $request->all();
    }

    public function save(Request $request): HttpResponse|ResponseFactory
    {


        $response = new Response();
        try {

            $body = $this->beforeSave($request);


            $snake_case = Text::camelToSnakeCase(str_replace('App\\Models\\', '', $this->model));
            // dump($snake_case);
            if ($snake_case === "item_image" || $snake_case === "item_color" || $snake_case === "item_zise") {
                $snake_case = 'item';
            }

            $allowedImageExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];
            $allowedImageMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];
            $maxImageBytes = 5 * 1024 * 1024; // 5MB
            foreach ($this->imageFields as $field) {

                if (!$request->hasFile($field)) continue;
                $full = $request->file($field);
                if (!$full->isValid()) {
                    throw new Exception('El archivo de imagen no es válido.');
                }
                $ext = strtolower($full->getClientOriginalExtension());
                $mime = strtolower((string) $full->getMimeType());
                if (!in_array($ext, $allowedImageExts, true) || !in_array($mime, $allowedImageMimes, true) || $full->getSize() > $maxImageBytes) {
                    throw new Exception('Formato de imagen no permitido. Solo JPG, PNG, WEBP, GIF o AVIF (máx. 5MB).');
                }
                $uuid = Crypto::randomUUID();
                $path = "images/{$snake_case}/{$uuid}.{$ext}";
                Storage::put($path, file_get_contents($full));
                $body[$field] = "{$uuid}.{$ext}";
            }

            // Procesar videos (validación estricta)
            $allowedVideoExts = ['mp4', 'webm', 'ogg', 'mov'];
            $allowedVideoMimes = ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime'];
            $maxVideoBytes = 50 * 1024 * 1024; // 50MB
            foreach ($this->videoFields as $field) {
                if (!$request->hasFile($field)) continue;
                $full = $request->file($field);
                if (!$full->isValid()) {
                    throw new Exception('El archivo de video no es válido.');
                }
                $ext = strtolower($full->getClientOriginalExtension());
                $mime = strtolower((string) $full->getMimeType());
                if (!in_array($ext, $allowedVideoExts, true) || !in_array($mime, $allowedVideoMimes, true) || $full->getSize() > $maxVideoBytes) {
                    throw new Exception('Formato de video no permitido. Solo MP4, WEBM, OGG o MOV (máx. 50MB).');
                }
                $uuid = Crypto::randomUUID();
                $path = "videos/{$snake_case}/{$uuid}.{$ext}";
                Storage::put($path, file_get_contents($full));
                $body[$field] = "{$uuid}.{$ext}";
            }


            $jpa = $this->model::find(isset($body['id']) ? $body['id'] : null);

            if (!$jpa) {
                $body['slug'] = Crypto::randomUUID();
                $jpa = $this->model::create($body);
            } else {
                $jpa->update($body);
            }

            $table = (new $this->model)->getTable();
            if (Schema::hasColumn($table, 'slug')) {
                $slugSource = $jpa->name ?? $jpa->title ?? null;
                if ($slugSource) {
                    $slug = Str::slug($slugSource);
                    $slugExists = $this->model::where('slug', $slug)->where('id', '<>', $jpa->id)->exists();
                    if ($slugExists) {
                        $slug = $slug . '-' . Crypto::short();
                    }
                    $jpa->update(['slug' => $slug]);
                }
            }

            $data = $this->afterSave($request, $jpa);
            if ($data) {
                $response->data = $data;
            }
            //dump("esto es la data:", $data, "y el response", $response);
            $response->status = 200;
            $response->message = 'Operacion correcta';
        } catch (\Throwable $th) {
            // dump($th->getMessage());
            $response->status = 400;
            $response->message = $th->getMessage();
        } finally {
            return response(
                $response->toArray(),
                $response->status
            );
        }
    }

    public function afterSave(Request $request, object $jpa, ?bool $isNew = null)
    {
        return null;
    }

    public function status(Request $request)
    {
        $response = new Response();
        try {
            $this->model::where('id', $request->id)
                ->update([
                    'status' => $request->status ? 0 : 1
                ]);

            $response->status = 200;
            $response->message = 'Operacion correcta';
        } catch (\Throwable $th) {
            $response->status = 400;
            $response->message = $th->getMessage();
        } finally {
            return response(
                $response->toArray(),
                $response->status
            );
        }
    }

    public function boolean(Request $request)
    {
        $response = new Response();
        try {
            $allowedFields = property_exists($this, 'allowedBooleanFields')
                ? $this->allowedBooleanFields
                : ['status', 'visible', 'featured', 'active'];

            $field = (string) $request->field;
            if (!in_array($field, $allowedFields, true)) {
                throw new Exception('Campo no permitido.');
            }

            $boolVal = filter_var($request->value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($boolVal === null) {
                throw new Exception('Valor booleano inválido.');
            }

            $this->model::where('id', $request->id)
                ->update([$field => $boolVal ? 1 : 0]);

            $response->status = 200;
            $response->message = 'Operacion correcta';
        } catch (\Throwable $th) {
            $response->status = 400;
            $response->message = $th->getMessage();
        } finally {
            return response(
                $response->toArray(),
                $response->status
            );
        }
    }

    public function delete(Request $request, string $id)
    {
        $response = new Response();
        try {
            $deleted = $this->softDeletion
                ? $this->model::where('id', $id)
                ->update(['status' => false])
                : $this->model::where('id', $id)
                ->delete();

            if (!$deleted) throw new Exception('No se ha eliminado ningun registro');

            $response->status = 200;
            $response->message = 'Operacion correcta';
        } catch (\Throwable $th) {
            $response->status = 400;
            $response->message = $th->getMessage();
        } finally {
            return response(
                $response->toArray(),
                $response->status
            );
        }
    }
}
